<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\RelationRepository;
use App\Services\RelationService;

final class RelationController extends Controller
{
    public function __construct(private RelationService $service)
    {
    }

    public function store(Request $request): Response
    {
        $table = (string) $request->input('relation');
        $left = $request->input('left_id');
        $right = $request->input('right_id');
        if (!isset(RelationRepository::TABLES[$table]) || !ctype_digit((string) $left) || !ctype_digit((string) $right)) {
            throw new ValidationException(['relation' => 'Seleccione los elementos a relacionar.']);
        }
        $this->service->create($table, (int) $left, (int) $right, [
            'relation_type' => (string) $request->input('relation_type'),
            'rationale' => $request->input('rationale') ? mb_substr((string) $request->input('rationale'), 0, 2000) : null,
        ]);
        $this->success('Relación registrada (origen: manual).');
        return $this->back($request);
    }

    public function status(Request $request, string $slug, int $id): Response
    {
        $this->service->changeStatus($slug, $id, (string) $request->input('status'), $request->input('comment'));
        $this->success('Estado de la relación actualizado.');
        return $this->back($request);
    }

    public function destroy(Request $request, string $slug, int $id): Response
    {
        $this->service->delete($slug, $id);
        $this->success('Relación eliminada y registrada en la trazabilidad.');
        return $this->back($request);
    }
}
