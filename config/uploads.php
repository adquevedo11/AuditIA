<?php

use App\Core\Env;

return [
    'max_mb' => (int) Env::get('UPLOAD_MAX_MB', 10),
    // Directorio fuera de /public: los archivos nunca se sirven ni ejecutan directamente.
    'path' => BASE_PATH . '/storage/uploads',
    // Lista blanca: extensión => tipos MIME aceptados (detectados con finfo, no con el navegador)
    'allowed' => [
        'pdf' => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ],
    // Máximo de caracteres de texto extraído que se conserva por evidencia
    'max_extracted_chars' => 60000,
];
