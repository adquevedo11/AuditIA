<?php

declare(strict_types=1);

use App\Core\Config;
use App\Services\Ocr\NullOcr;
use App\Services\Ocr\OcrProviderInterface;
use App\Services\Ocr\ProcessRunner;
use App\Services\Ocr\TesseractOcr;
use App\Services\TextExtractionService;
use function Tests\{assertSame, assertTrue, test};

/** Ejecutor falso: registra el comando y devuelve una salida predefinida. */
final class FakeRunner extends ProcessRunner
{
    public array $lastCommand = [];

    public function __construct(private array $result)
    {
    }

    public function run(array $command, int $timeoutSeconds): array
    {
        $this->lastCommand = $command;
        return $this->result;
    }
}

final class FakeOcr implements OcrProviderInterface
{
    public function __construct(private ?string $text)
    {
    }

    public function name(): string
    {
        return 'fake';
    }

    public function available(): bool
    {
        return true;
    }

    public function extract(string $path): ?string
    {
        return $this->text;
    }
}

test('ProcessRunner: ejecuta sin shell, captura la salida y el código de salida', function (): void {
    $r = (new ProcessRunner())->run([PHP_BINARY, '-r', 'echo "hola; echo inyectado"; exit(3);'], 10);
    assertSame('hola; echo inyectado', $r['stdout'], 'los metacaracteres no deben interpretarse');
    assertSame(3, $r['exit']);
    assertSame(false, $r['timed_out']);
});

test('ProcessRunner: termina el proceso al superar el tiempo límite', function (): void {
    $start = microtime(true);
    $r = (new ProcessRunner())->run([PHP_BINARY, '-r', 'sleep(10);'], 1);
    assertTrue($r['timed_out']);
    assertTrue(microtime(true) - $start < 5, 'debe cortarse cerca del límite');
});

test('TesseractOcr: comando en array con idiomas validados y manejo de errores', function (): void {
    $img = tempnam(sys_get_temp_dir(), 'ocr');
    file_put_contents($img, 'x');
    Config::set('ocr.tesseract_path', PHP_BINARY); // ejecutable existente para la prueba
    Config::set('ocr.languages', 'spa; rm -rf /');
    $ok = new FakeRunner(['exit' => 0, 'stdout' => "Texto reconocido\n", 'stderr' => '', 'timed_out' => false]);
    assertSame('Texto reconocido', (new TesseractOcr($ok))->extract($img));
    assertSame([PHP_BINARY, $img, 'stdout', '-l', 'spa'], $ok->lastCommand, 'un valor de idiomas inválido debe sustituirse por spa');
    $fail = new FakeRunner(['exit' => 1, 'stdout' => '', 'stderr' => 'error', 'timed_out' => false]);
    assertSame(null, (new TesseractOcr($fail))->extract($img));
    Config::set('ocr.tesseract_path', '');
    assertSame(false, (new TesseractOcr($ok))->available());
    @unlink($img);
});

test('Extracción: imágenes con OCR disponible → método ocr; sin OCR → sin texto (no se simula)', function (): void {
    $img = tempnam(sys_get_temp_dir(), 'img');
    file_put_contents($img, 'x');
    $with = (new TextExtractionService(new FakeOcr('Acta de revisión de accesos aprobada el 15/10/2026')))->extract($img, 'png');
    assertSame('extracted', $with['status']);
    assertSame('ocr', $with['method']);
    $without = (new TextExtractionService(new NullOcr()))->extract($img, 'jpg');
    assertSame('unsupported', $without['status']);
    assertSame(null, $without['text']);
    @unlink($img);
});
