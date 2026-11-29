<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\OrganizationRepository;
use App\Security\Auth;
use App\Validators\Validator;

/** Casos de uso del catálogo de organizaciones auditadas. */
final class OrganizationService
{
    public const LABELS = [
        'name' => 'Nombre', 'identifier' => 'Identificador (NIT/CIF)', 'sector' => 'Sector', 'country' => 'País',
        'city' => 'Ciudad', 'contact_name' => 'Persona de contacto', 'contact_email' => 'Correo de contacto',
        'description' => 'Descripción', 'status' => 'Estado',
    ];

    public function __construct(private OrganizationRepository $orgs, private Auth $auth, private AuditLogService $log)
    {
    }

    private function rules(): array
    {
        return [
            'name' => 'required|string|min:2|max:200',
            'identifier' => 'nullable|string|max:60|regex:/^[A-Za-z0-9.\-]+$/',
            'sector' => 'nullable|string|max:120',
            'country' => 'nullable|string|max:80',
            'city' => 'nullable|string|max:120',
            'contact_name' => 'nullable|string|max:150',
            'contact_email' => 'nullable|email|max:190',
            'description' => 'nullable|string|max:3000',
            'status' => 'required|in:active,inactive',
        ];
    }

    public function get(int $id): array
    {
        $org = $this->orgs->find($id);
        if (!$org) {
            throw new NotFoundException();
        }
        return $org;
    }

    public function create(array $input): int
    {
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        $this->assertUnique($data);
        $id = $this->orgs->insert($data + ['created_by' => $this->auth->id()]);
        $this->log->log('organization.created', 'organization', $id, null, ['nombre' => $data['name']]);
        return $id;
    }

    public function update(int $id, array $input): void
    {
        $current = $this->get($id);
        $data = Validator::validate($input, $this->rules(), self::LABELS);
        $this->assertUnique($data, $id);
        if ($data['status'] === 'inactive' && $current['status'] === 'active') {
            $active = (int) $this->orgsActiveAudits($id);
            if ($active > 0) {
                throw new BusinessRuleException("No se puede desactivar: la organización tiene {$active} auditoría(s) en curso.");
            }
        }
        $this->orgs->update($id, $data);
        $this->log->log('organization.updated', 'organization', $id, null, [
            'nombre' => $data['name'],
            'renombrada' => $current['name'] !== $data['name'] ? ['de' => $current['name'], 'a' => $data['name']] : null,
            'estado' => $current['status'] !== $data['status'] ? ['de' => $current['status'], 'a' => $data['status']] : null,
        ]);
    }

    /**
     * Resuelve la organización de una auditoría: por ID (formulario) o, por
     * compatibilidad, por nombre exacto de una organización existente.
     * @return array{id:int,name:string}
     */
    public function resolveForAudit(mixed $organizationId, mixed $name): array
    {
        $org = null;
        if ($organizationId !== null && $organizationId !== '' && ctype_digit((string) $organizationId)) {
            $org = $this->orgs->findActive((int) $organizationId);
        } elseif (is_string($name) && trim($name) !== '') {
            $org = $this->orgs->findByName(trim($name));
            $org = $org && $org['status'] === 'active' ? $org : null;
        }
        if (!$org) {
            throw new ValidationException(['organization_id' => 'Seleccione una organización activa del catálogo.']);
        }
        return ['id' => (int) $org['id'], 'name' => (string) $org['name']];
    }

    private function orgsActiveAudits(int $id): int
    {
        return count(array_filter($this->orgs->audits($id, null), static fn ($a) => in_array($a['status'], ['planning', 'in_progress', 'in_review'], true)));
    }

    private function assertUnique(array $data, ?int $exceptId = null): void
    {
        if ($this->orgs->nameExists($data['name'], $exceptId)) {
            throw new ValidationException(['name' => 'Ya existe una organización con ese nombre.']);
        }
        if ($data['identifier'] && $this->orgs->identifierExists($data['identifier'], $exceptId)) {
            throw new ValidationException(['identifier' => 'Ya existe una organización con ese identificador.']);
        }
    }
}
