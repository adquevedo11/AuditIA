<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Catalog;
use App\Repositories\CriterionRepository;
use App\Repositories\SourceRepository;
use App\Security\Auth;
use App\Validators\Validator;

/** Catálogo de criterios, requisitos y controles. */
final class CriterionService
{
    public const LABELS = [
        'source_id' => 'Fuente', 'code' => 'Código', 'name' => 'Nombre', 'description' => 'Descripción',
        'criterion_type' => 'Tipo', 'version' => 'Versión', 'reference' => 'Referencia documental',
        'section' => 'Página o sección', 'category' => 'Categoría', 'status' => 'Estado', 'notes' => 'Notas',
        'authorized_fragment' => 'Fragmento autorizado',
    ];

    public function __construct(
        private CriterionRepository $criteria,
        private SourceRepository $sources,
        private KnowledgeService $knowledge,
        private Auth $auth,
        private AuditLogService $log
    ) {
    }

    private function rules(): array
    {
        return [
            'source_id' => 'nullable|integer|min:1',
            'code' => 'required|string|max:60',
            'name' => 'required|string|min:3|max:255',
            'description' => 'nullable|string|max:5000',
            'criterion_type' => 'required|in:' . implode(',', Catalog::keys(Catalog::CRITERION_TYPES)),
            'version' => 'nullable|string|max:40',
            'reference' => 'nullable|string|max:255',
            'section' => 'nullable|string|max:120',
            'category' => 'nullable|string|max:120',
            'status' => 'required|in:active,draft,obsolete',
            'notes' => 'nullable|string|max:5000',
            'authorized_fragment' => 'nullable|string|max:4000',
        ];
    }

    public function get(int $id): array
    {
        $c = $this->criteria->findWithSource($id);
        if (!$c) {
            throw new NotFoundException();
        }
        return $c;
    }

    public function create(array $input): int
    {
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        $this->assertRules($data);
        $id = $this->criteria->insert($this->payload($data) + ['created_by' => $this->auth->id()]);
        if (!empty($data['authorized_fragment']) && $data['source_id']) {
            $this->knowledge->addFragment((int) $data['source_id'], $data['authorized_fragment'], $id, $data['section']);
        }
        $this->log->log('criterion.created', 'criterion', $id, null, ['code' => $data['code']]);
        return $id;
    }

    public function update(int $id, array $input): void
    {
        $current = $this->get($id);
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        $this->assertRules($data, $id);
        $this->criteria->update($id, $this->payload($data));
        if (!empty($data['authorized_fragment']) && $data['source_id']) {
            $this->knowledge->addFragment((int) $data['source_id'], $data['authorized_fragment'], $id, $data['section']);
        }
        $this->log->log('criterion.updated', 'criterion', $id, null, [
            'code' => $data['code'],
            'estado' => $current['status'] !== $data['status'] ? ['de' => $current['status'], 'a' => $data['status']] : null,
        ]);
    }

    private function assertRules(array $data, ?int $exceptId = null): void
    {
        if ($data['source_id'] && !$this->sources->find((int) $data['source_id'])) {
            throw new ValidationException(['source_id' => 'La fuente seleccionada no existe.']);
        }
        if ($this->criteria->codeExists($data['source_id'] ? (int) $data['source_id'] : null, $data['code'], $exceptId)) {
            throw new ValidationException(['code' => 'Ya existe un criterio con ese código para la fuente seleccionada.']);
        }
    }

    private function payload(array $d): array
    {
        return [
            'source_id' => $d['source_id'] ?: null, 'code' => $d['code'], 'name' => $d['name'],
            'description' => $d['description'], 'criterion_type' => $d['criterion_type'], 'version' => $d['version'],
            'reference' => $d['reference'], 'section' => $d['section'], 'category' => $d['category'],
            'status' => $d['status'], 'notes' => $d['notes'],
        ];
    }
}
