<?php

declare(strict_types=1);

namespace App\Core;

/** Respuesta HTTP. Las cabeceras de seguridad se añaden en un middleware global. */
class Response
{
    /** @var array<string,string> */
    protected array $headers = [];

    /** @var callable|null */
    protected $streamer = null;

    public function __construct(protected string $content = '', protected int $status = 200, array $headers = [])
    {
        $this->headers = $headers + ['Content-Type' => 'text/html; charset=UTF-8'];
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self('', $status, ['Location' => $url]);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
        return new self($body, $status, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    /** Descarga de archivo transmitida en bloques (no carga todo en memoria). */
    public static function download(string $path, string $downloadName, string $mime): self
    {
        $safeName = preg_replace('/[^\w.\- ]+/u', '_', $downloadName) ?: 'archivo';
        $response = new self('', 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) filesize($path),
            'Content-Disposition' => 'attachment; filename="' . addcslashes($safeName, '"\\') . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName),
            'Cache-Control' => 'private, no-store',
        ]);
        $response->streamer = static function () use ($path): void {
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                return;
            }
            while (!feof($handle)) {
                echo fread($handle, 8192);
            }
            fclose($handle);
        };
        return $response;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            header_remove('X-Powered-By'); // no revelar la versión de PHP
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . str_replace(["\r", "\n"], '', $value));
            }
        }
        if ($this->streamer !== null) {
            ($this->streamer)();
            return;
        }
        echo $this->content;
    }
}
