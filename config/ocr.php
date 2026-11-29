<?php

use App\Core\Env;

return [
    // none | tesseract
    'provider' => Env::get('OCR_PROVIDER', 'none'),
    // Ruta absoluta al ejecutable de Tesseract (p. ej. C:\Program Files\Tesseract-OCR\tesseract.exe)
    'tesseract_path' => (string) Env::get('OCR_TESSERACT_PATH', ''),
    // Idiomas instalados en Tesseract (formato tesseract: spa+eng)
    'languages' => Env::get('OCR_LANGUAGES', 'spa+eng'),
    'timeout' => (int) Env::get('OCR_TIMEOUT_SECONDS', 30),
];
