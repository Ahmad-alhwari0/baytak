<?php

return [
    'url' => env('OLLAMA_URL', 'http://127.0.0.1:11434'),
    'model' => env('OLLAMA_MODEL', 'qwen3.5:4b'),
    'timeout' => (int) env('OLLAMA_TIMEOUT', 45),
    'max_context_bytes' => 20000,
    'max_saved_searches' => 10,
    'minimum_match_score' => 75,
    'email_alerts' => env('BAYTAK_EMAIL_ALERTS', true),
];
