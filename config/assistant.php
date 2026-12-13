<?php

return [
    /*
    | V13-AI local assistant. The default mode needs NO API key and NO internet: deterministic Arabic
    | understanding + scoped read-only queries. The optional local model only classifies the question text.
    */
    'llm' => [
        'enabled' => env('ASSISTANT_LOCAL_LLM', false),
        'endpoint' => env('ASSISTANT_LLM_URL', 'http://127.0.0.1:11434/api/generate'),
        'model' => env('ASSISTANT_LLM_MODEL', ''),
        'timeout' => (float) env('ASSISTANT_LLM_TIMEOUT', 3),
        'allow_remote' => env('ASSISTANT_LLM_ALLOW_REMOTE', false),
    ],
    // Messages kept per user for the history panel (older ones remain in the audit table).
    'history' => 20,
];
