<?php

use App\Core\Env;

return [
    // 'demo' = motor de simulación determinista; 'anthropic' = proveedor real.
    'provider' => Env::get('AI_PROVIDER', 'demo'),
    'api_key' => (string) Env::get('AI_API_KEY', ''),
    'model' => Env::get('AI_MODEL', 'claude-opus-5-5'),
    'effort' => Env::get('AI_EFFORT', 'medium'),
    'endpoint' => 'https://api.anthropic.com/v1/messages',
    'api_version' => '2026-10-21',
    'timeout' => (int) Env::get('AI_TIMEOUT_SECONDS', 60),
    'max_retries' => (int) Env::get('AI_MAX_RETRIES', 2),
    'max_output_tokens' => (int) Env::get('AI_MAX_OUTPUT_TOKENS', 4096),
    'rate_limit_per_10min' => (int) Env::get('AI_RATE_LIMIT_PER_10MIN', 20),
    'redact_pii' => Env::get('AI_REDACT_PII', true) !== false,
    'send_evidence_content' => Env::get('AI_SEND_EVIDENCE_CONTENT', false) === true,
    // Estrategia de recuperación contextual: hybrid | lexical | vector
    'rag_strategy' => Env::get('RAG_STRATEGY', 'hybrid'),
    // Límites de construcción de contexto (minimización de datos)
    'context' => [
        'max_evidence_chars' => 12000,
        'max_references' => 6,
        'max_related_items' => 25,
    ],
    // Límite de tamaño de la respuesta aceptada del proveedor
    'max_response_bytes' => 200000,
];
