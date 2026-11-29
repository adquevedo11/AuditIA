<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Response;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Catalog;
use App\Models\EvidenceStatus;
use App\Repositories\AuditRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\UserRepository;
use App\Security\AccessPolicy;
use App\Security\Auth;
use App\Security\UploadValidator;
use App\Validators\Validator;

/** Casos de uso del módulo de evidencias y gestión documental segura. */
final class EvidenceService
{
    public const LABELS = [
        'audit_id' => 'Auditoría', 'code' => 'Código', 'name' => 'Nombre', 'description' => 'Descripción',
        'evidence_type' => 'Tipo', 'source_origin' => 'Origen', 'obtained_at' => 'Fecha de obtención',
        'responsible_id' => 'Responsable', 'external_url' => 'Enlace', 'text_content' => 'Contenido textual',
        'classification' => 'Clasificación', 'observations' => 'Observaciones', 'file' => 'Archivo',
    ];

    public function __construct(
        private EvidenceRepository $evidence,
        private AuditRepository $audits,
        private UserRepository $users,
        private UploadValidator $uploads,
        private FileStorageService $storage,
        private TextExtractionService $extractor,
        private AccessPolicy $policy,
        private Auth $auth,
        private AuditLogService $log,
        private Database $db
    ) {
    }

    private function rules(): array
    {
        return [
            'code' => 'required|string|max:40|regex:/^[A-Za-z0-9][A-Za-z0-9._\-]*$/',
            'name' => 'required|string|min:3|max:200',
            'description' => 'nullable|string|max:5000',
            'evidence_type' => 'required|in:' . implode(',', Catalog::keys(Catalog::EVIDENCE_TYPES)),
            'source_origin' => 'nullable|string|max:200',
            'obtained_at' => 'nullable|date',
            'responsible_id' => 'nullable|integer|min:1',
            'external_url' => 'nullable|url|max:500',
            'text_content' => 'nullable|string|max:50000',
            'classification' => 'required|in:' . implode(',', Catalog::keys(Catalog::CLASSIFICATIONS)),
            'observations' => 'nullable|string|max:5000',
        ];
    }

    public function getAccessible(int $id): array
    {
        $item = $this->evidence->findWithDetails($id);
        if (!$item) {
            throw new NotFoundException();
        }
        $this->policy->authorizeAudit((int) $item['audit_id']);
        return $item;
    }

    /** @param array<string,mixed>|null $file entrada de $_FILES */
    public function create(array $input, ?array $file, bool $isUpload = true): int
    {
        $auditId = (int) ($input['audit_id'] ?? 0);
        $audit = $this->audits->findActive($auditId);
        if (!$audit) {
            throw new ValidationException(['audit_id' => 'Seleccione una auditoría válida.']);
        }
        $this->policy->authorizeAuditWritable($audit);
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        $this->assertRules($auditId, $data, $file);

        // Validación del archivo antes de tocar la BD
        $fileMeta = $file ? $this->uploads->validate($file) : null;

        return $this->db->transaction(function () use ($data, $auditId, $fileMeta, $isUpload): int {
            $record = $this->payload($data) + [
                'audit_id' => $auditId,
                'status' => 'registered',
                'created_by' => (int) $this->auth->id(),
                'extraction_status' => 'not_applicable',
            ];
            if ($fileMeta) {
                $stored = $this->storage->store($fileMeta['tmp'], $fileMeta['extension'], $isUpload);
                $extraction = $this->extractor->extract($this->storage->path($stored['storage_name']), $fileMeta['extension']);
                $record += [
                    'storage_name' => $stored['storage_name'],
                    'original_name' => $fileMeta['original'],
                    'mime_type' => $fileMeta['mime'],
                    'file_size' => $fileMeta['size'],
                    'file_hash' => $stored['hash'],
                    'extracted_text' => $extraction['text'],
                ];
                $record['extraction_status'] = $extraction['status'];
                $record['extraction_method'] = $extraction['method'];
            } elseif (!empty($data['text_content'])) {
                $record['extraction_status'] = 'extracted';
                $record['extraction_method'] = 'manual';
            }
            if ($record['extraction_status'] === 'extracted') {
                $record['status'] = 'pending_analysis';
            }
            $id = $this->evidence->insert($record);
            $this->log->log('evidence.created', 'evidence', $id, $auditId, [
                'code' => $data['code'],
                'archivo' => $fileMeta ? ['nombre_original' => $fileMeta['original'], 'mime' => $fileMeta['mime'], 'bytes' => $fileMeta['size'], 'sha256' => $record['file_hash']] : null,
                'extraccion' => $record['extraction_status'],
                'metodo' => $record['extraction_method'] ?? 'none',
            ]);
            return $id;
        });
    }

    public function update(int $id, array $input): void
    {
        $item = $this->getAccessible($id);
        $this->policy->authorizeAuditWritable(['id' => $item['audit_id'], 'status' => $item['audit_status']]);
        if (in_array($item['status'], ['validated', 'archived'], true)) {
            throw new BusinessRuleException('Una evidencia validada o archivada no puede modificarse.');
        }
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        $this->assertRules((int) $item['audit_id'], $data, null, $id, (bool) $item['storage_name']);
        $payload = $this->payload($data);
        $this->evidence->update($id, $payload);
        $changed = array_keys(array_filter($payload, static fn ($v, $k) => (string) ($item[$k] ?? '') !== (string) $v, ARRAY_FILTER_USE_BOTH));
        $this->log->log('evidence.updated', 'evidence', $id, (int) $item['audit_id'], ['campos' => $changed]);
    }

    public function changeStatus(int $id, string $newStatus, ?string $comment): void
    {
        $item = $this->getAccessible($id);
        $this->policy->authorizeAuditWritable(['id' => $item['audit_id'], 'status' => $item['audit_status']]);
        $from = (string) $item['status'];
        if (!EvidenceStatus::exists($newStatus) || !EvidenceStatus::canTransition($from, $newStatus)) {
            throw new BusinessRuleException('Transición no permitida: «' . EvidenceStatus::label($from) . '» → «' . EvidenceStatus::label($newStatus) . '».');
        }
        if (EvidenceStatus::requiresValidationPermission($newStatus) && !$this->auth->can('evidence.validate')) {
            throw new ForbiddenException('Solo un usuario con permiso de validación puede validar o rechazar evidencias.');
        }
        if ($newStatus === 'rejected' && trim((string) $comment) === '') {
            throw new ValidationException(['comment' => 'Indique el motivo del rechazo.']);
        }
        $this->evidence->update($id, ['status' => $newStatus]);
        $this->log->log('evidence.status_changed', 'evidence', $id, (int) $item['audit_id'], [
            'estado_anterior' => $from, 'estado_nuevo' => $newStatus, 'comentario' => $comment,
        ]);
    }

    /** Descarga autorizada con verificación de integridad y registro. */
    public function download(int $id): Response
    {
        $item = $this->getAccessible($id);
        if (!$item['storage_name']) {
            throw new NotFoundException('La evidencia no tiene archivo asociado.');
        }
        $restricted = in_array($item['classification'], ['restricted'], true);
        if ($restricted && !$this->auth->isAdmin() && (int) $item['responsible_id'] !== $this->auth->id() && (int) $item['created_by'] !== $this->auth->id()) {
            $this->log->log('evidence.download_denied', 'evidence', $id, (int) $item['audit_id'], ['motivo' => 'clasificacion_restringida'], 'denied');
            throw new ForbiddenException('La evidencia está clasificada como restringida. Solo su responsable puede descargarla.');
        }
        $path = $this->storage->path($item['storage_name']);
        $intact = $this->storage->verifyIntegrity($item['storage_name'], $item['file_hash']);
        $this->log->log('evidence.downloaded', 'evidence', $id, (int) $item['audit_id'], ['integridad_ok' => $intact], $intact ? 'success' : 'failure');
        if (!$intact) {
            throw new BusinessRuleException('El archivo no supera la verificación de integridad (SHA-256). Se registró el incidente.');
        }
        return Response::download($path, (string) $item['original_name'], (string) $item['mime_type']);
    }

    /** Eliminación lógica controlada: el archivo se conserva según la política de retención. */
    public function delete(int $id, ?string $reason): void
    {
        $item = $this->getAccessible($id);
        $this->policy->authorizeAuditWritable(['id' => $item['audit_id'], 'status' => $item['audit_status']]);
        if ($item['status'] === 'validated') {
            throw new BusinessRuleException('No se puede eliminar una evidencia validada. Archívela en su lugar.');
        }
        if (trim((string) $reason) === '') {
            throw new ValidationException(['reason' => 'Indique el motivo de la eliminación.']);
        }
        $this->evidence->update($id, ['deleted_at' => date('Y-m-d H:i:s')]);
        $this->log->log('evidence.deleted', 'evidence', $id, (int) $item['audit_id'], ['code' => $item['code'], 'motivo' => $reason, 'tipo' => 'eliminacion_logica']);
    }

    private function assertRules(int $auditId, array $data, ?array $file, ?int $exceptId = null, bool $hasStoredFile = false): void
    {
        if ($this->evidence->codeExists($auditId, $data['code'], $exceptId)) {
            throw new ValidationException(['code' => 'Ya existe una evidencia con ese código en la auditoría.']);
        }
        if ($data['responsible_id'] && !$this->users->isActive((int) $data['responsible_id'])) {
            throw new ValidationException(['responsible_id' => 'El responsable no es un usuario activo.']);
        }
        if ($data['evidence_type'] === 'link' && empty($data['external_url'])) {
            throw new ValidationException(['external_url' => 'Las evidencias de tipo enlace requieren una URL.']);
        }
        if (in_array($data['evidence_type'], ['text', 'interview'], true) && empty($data['text_content']) && !$file && !$hasStoredFile) {
            throw new ValidationException(['text_content' => 'Registre el contenido textual o adjunte un archivo.']);
        }
        if (!$file && !$hasStoredFile && empty($data['external_url']) && empty($data['text_content'])) {
            throw new ValidationException(['file' => 'Adjunte un archivo, un enlace o un contenido textual.']);
        }
    }

    private function payload(array $d): array
    {
        return [
            'code' => strtoupper($d['code']), 'name' => $d['name'], 'description' => $d['description'],
            'evidence_type' => $d['evidence_type'], 'source_origin' => $d['source_origin'], 'obtained_at' => $d['obtained_at'],
            'responsible_id' => $d['responsible_id'] ?: null, 'external_url' => $d['external_url'],
            'text_content' => $d['text_content'], 'classification' => $d['classification'], 'observations' => $d['observations'],
        ];
    }
}
