<?php

declare(strict_types=1);

use App\Exceptions\ValidationException;
use App\Validators\Validator;
use function Tests\{assertSame, assertThrows, assertTrue, test};

test('required rechaza vacío y acepta valor', function (): void {
    $e = assertThrows(ValidationException::class, fn () => Validator::validate(['name' => '  '], ['name' => 'required|string']));
    assertTrue(isset($e->errors()['name']));
    assertSame(['name' => 'ok'], Validator::validate(['name' => ' ok '], ['name' => 'required|string']));
});

test('nullable devuelve null y array vacío para array', function (): void {
    $out = Validator::validate([], ['a' => 'nullable|string', 'b' => 'nullable|array']);
    assertSame(null, $out['a']);
    assertSame([], $out['b']);
});

test('array acepta escalares y rechaza anidados', function (): void {
    assertSame(['1', '2'], Validator::validate(['ids' => ['1', '2']], ['ids' => 'nullable|array|max:5'])['ids']);
    assertThrows(ValidationException::class, fn () => Validator::validate(['ids' => [['x']]], ['ids' => 'array']));
    assertThrows(ValidationException::class, fn () => Validator::validate(['ids' => ['1', '2', '3']], ['ids' => 'array|max:2']));
});

test('string no acepta arrays (manipulación de parámetros)', function (): void {
    assertThrows(ValidationException::class, fn () => Validator::validate(['name' => ['a', 'b']], ['name' => 'required|string|max:10']));
});

test('in valida lista blanca estricta', function (): void {
    assertSame('a', Validator::validate(['t' => 'a'], ['t' => 'required|in:a,b'])['t']);
    assertThrows(ValidationException::class, fn () => Validator::validate(['t' => 'c'], ['t' => 'required|in:a,b']));
    assertThrows(ValidationException::class, fn () => Validator::validate(['t' => "a' OR '1'='1"], ['t' => 'required|in:a,b']));
});

test('date exige formato real AAAA-MM-DD', function (): void {
    assertSame('2026-02-28', Validator::validate(['d' => '2026-02-28'], ['d' => 'date'])['d']);
    assertThrows(ValidationException::class, fn () => Validator::validate(['d' => '2026-02-30'], ['d' => 'date']));
    assertThrows(ValidationException::class, fn () => Validator::validate(['d' => '28/02/2026'], ['d' => 'date']));
});

test('after_or_equal compara con otro campo', function (): void {
    $rules = ['start' => 'required|date', 'end' => 'required|date|after_or_equal:start'];
    Validator::validate(['start' => '2026-01-01', 'end' => '2026-01-01'], $rules);
    $e = assertThrows(ValidationException::class, fn () => Validator::validate(['start' => '2026-02-01', 'end' => '2026-01-01'], $rules));
    assertTrue(isset($e->errors()['end']));
});

test('regex y max de longitud', function (): void {
    $rules = ['code' => 'required|string|max:10|regex:/^[A-Z0-9\-]+$/'];
    assertSame('AUD-1', Validator::validate(['code' => 'AUD-1'], $rules)['code']);
    assertThrows(ValidationException::class, fn () => Validator::validate(['code' => 'AUD 1;--'], $rules));
    assertThrows(ValidationException::class, fn () => Validator::validate(['code' => 'ABCDEFGHIJK'], $rules));
});

test('integer, min y max numéricos con cast', function (): void {
    assertSame(5, Validator::validate(['p' => '5'], ['p' => 'required|integer|min:1|max:5'])['p']);
    assertThrows(ValidationException::class, fn () => Validator::validate(['p' => '6'], ['p' => 'integer|min:1|max:5']));
    assertThrows(ValidationException::class, fn () => Validator::validate(['p' => '1.5'], ['p' => 'integer']));
});

test('email y url (solo http/https)', function (): void {
    Validator::validate(['e' => 'a@b.test', 'u' => 'https://x.test/a'], ['e' => 'email', 'u' => 'url']);
    assertThrows(ValidationException::class, fn () => Validator::validate(['u' => 'javascript:alert(1)'], ['u' => 'url']));
    assertThrows(ValidationException::class, fn () => Validator::validate(['e' => 'no-es-correo'], ['e' => 'email']));
});

test('elimina caracteres de control', function (): void {
    assertSame("ab\nc", Validator::validate(['t' => "a\x00b\nc\x07"], ['t' => 'string'])['t']);
});

test('solo devuelve campos declarados (lista blanca)', function (): void {
    $out = Validator::validate(['name' => 'x', 'is_admin' => '1'], ['name' => 'required|string']);
    assertSame(['name'], array_keys($out));
});
