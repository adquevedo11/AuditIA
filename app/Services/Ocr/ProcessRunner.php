<?php

declare(strict_types=1);

namespace App\Services\Ocr;

use RuntimeException;

/**
 * Ejecución controlada de procesos externos:
 *  - Comando como array (proc_open sin shell): sin interpretación de
 *    metacaracteres, por lo que no hay inyección de comandos.
 *  - Tiempo límite: el proceso se termina si lo supera.
 *  - La salida se redirige a archivos temporales (en Windows las tuberías no
 *    admiten lectura no bloqueante y el tiempo límite no podría aplicarse).
 */
class ProcessRunner
{
    private const MAX_OUTPUT = 2 * 1024 * 1024;

    /**
     * @param string[] $command ejecutable y argumentos
     * @return array{exit:int,stdout:string,stderr:string,timed_out:bool}
     */
    public function run(array $command, int $timeoutSeconds): array
    {
        if (!$command) {
            throw new RuntimeException('Comando vacío.');
        }
        $out = tempnam(sys_get_temp_dir(), 'proc_out');
        $err = tempnam(sys_get_temp_dir(), 'proc_err');
        $pipes = [];
        $proc = proc_open($command, [0 => ['file', 'php://stdin', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($proc)) {
            @unlink($out);
            @unlink($err);
            throw new RuntimeException('No fue posible iniciar el proceso externo.');
        }
        $deadline = microtime(true) + $timeoutSeconds;
        $timedOut = false;
        $exit = -1;
        while (true) {
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $exit = (int) $status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline || (int) @filesize($out) > self::MAX_OUTPUT) {
                $timedOut = true;
                $this->kill($proc, (int) $status['pid']);
                break;
            }
            usleep(25000);
            clearstatcache(true, $out);
        }
        proc_close($proc);
        $stdout = (string) @file_get_contents($out, false, null, 0, self::MAX_OUTPUT);
        $stderr = (string) @file_get_contents($err, false, null, 0, 4000);
        @unlink($out);
        @unlink($err);
        return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr, 'timed_out' => $timedOut];
    }

    /** @param resource $proc */
    private function kill($proc, int $pid): void
    {
        if (DIRECTORY_SEPARATOR === '\\' && $pid > 0) {
            // En Windows proc_terminate no siempre finaliza el árbol de procesos
            @exec('taskkill /F /T /PID ' . $pid . ' 2>NUL');
        }
        @proc_terminate($proc, 9);
    }
}
