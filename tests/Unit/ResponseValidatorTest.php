<?php

declare(strict_types=1);

use App\AI\Context\AnalysisContext;
use App\AI\ResponseValidator;
use App\AI\Retrieval\RetrievedFragment;
use App\Exceptions\AIException;
use function Tests\{app, assertContains, assertSame, assertThrows, assertTrue, test};

function rvContext(): AnalysisContext
{
    $ctx = new AnalysisContext();
    $ctx->targetType = 'risk';
    $ctx->targetId = 10;
    $ctx->risks = [10 => ['id' => 10, 'code' => 'R-010', 'name' => 'Riesgo'], 11 => ['id' => 11, 'code' => 'R-011', 'name' => 'Otro']];
    $ctx->evidence = [20 => ['id' => 20, 'code' => 'EV-020', 'name' => 'Ev']];
    $ctx->criteria = [30 => ['id' => 30, 'code' => 'A.1', 'name' => 'Crit'], 31 => ['id' => 31, 'code' => 'A.2', 'name' => 'Crit2']];
    $ctx->existingPairs = ['risk_criteria:10:31' => 'accepted'];
    $ctx->references = [new RetrievedFragment('REF-1', null, 1, 30, 'ISO · A.1', '2022', 'texto', 3.2, ['a', 'b'])];
    return $ctx;
}

function rvData(array $over = []): array
{
    return $over + [
        'summary' => 'Resumen <b>con html</b>', 'observations' => [['text' => 'Obs', 'severity' => 'critical']],
        'inconsistencies' => [], 'relevant_elements' => [], 'missing_information' => [], 'suggested_relationships' => [],
        'recommendations' => [], 'questions' => [], 'limitations' => [], 'source_references' => [], 'draft_sections' => [],
    ];
}

test('Rechaza respuesta sin resumen', function (): void {
    $v = app(ResponseValidator::class);
    assertThrows(AIException::class, fn () => $v->validate(['summary' => ''], rvContext()));
    assertThrows(AIException::class, fn () => $v->validate([], rvContext()));
});

test('Fuerza revisión humana, confianza nula y sanea HTML/severidad', function (): void {
    $out = app(ResponseValidator::class)->validate(rvData(['requires_human_review' => false, 'confidence_indicator' => 0.99]), rvContext());
    assertSame(true, $out['requires_human_review']);
    assertSame(null, $out['confidence_indicator']);
    assertSame('Resumen con html', $out['summary']);
    assertSame('info', $out['observations'][0]['severity']);
});

test('Descarta referencias no recuperadas (anti-alucinación)', function (): void {
    $out = app(ResponseValidator::class)->validate(rvData(['source_references' => ['REF-1', 'REF-99', 'ISO 27001 A.9.9']]), rvContext());
    assertSame(['REF-1'], $out['source_references']);
    assertSame(2, $out['validation']['references']);
    assertContains('referencia', implode(' ', $out['limitations']));
});

test('Descarta relaciones con IDs ajenos, duplicadas, existentes o que no involucran al objetivo', function (): void {
    $rels = [
        ['relation' => 'risk_criteria', 'left_id' => 10, 'right_id' => 30, 'relation_type' => 'applicable_control', 'rationale' => 'ok'],
        ['relation' => 'risk_criteria', 'left_id' => 10, 'right_id' => 30, 'relation_type' => 'related', 'rationale' => 'duplicada'],
        ['relation' => 'risk_criteria', 'left_id' => 10, 'right_id' => 31, 'relation_type' => 'related', 'rationale' => 'ya existe'],
        ['relation' => 'risk_criteria', 'left_id' => 10, 'right_id' => 999, 'relation_type' => 'related', 'rationale' => 'id ajeno'],
        ['relation' => 'risk_evidence', 'left_id' => 11, 'right_id' => 20, 'relation_type' => 'supports', 'rationale' => 'no involucra objetivo'],
        ['relation' => 'users', 'left_id' => 1, 'right_id' => 1, 'relation_type' => 'x', 'rationale' => 'tabla no permitida'],
        ['relation' => 'risk_evidence', 'left_id' => 10, 'right_id' => 20, 'relation_type' => 'inventado', 'rationale' => 'tipo inválido → por defecto'],
    ];
    $out = app(ResponseValidator::class)->validate(rvData(['suggested_relationships' => $rels]), rvContext());
    assertSame(2, count($out['suggested_relationships']));
    assertSame(5, $out['validation']['relationships']);
    assertSame('supports', $out['suggested_relationships'][1]['relation_type']);
});

test('Limita el número de elementos y la longitud del texto', function (): void {
    $out = app(ResponseValidator::class)->validate(rvData(['questions' => array_fill(0, 50, str_repeat('x', 5000))]), rvContext());
    assertSame(20, count($out['questions']));
    assertTrue(mb_strlen($out['questions'][0]) <= 1500);
});
