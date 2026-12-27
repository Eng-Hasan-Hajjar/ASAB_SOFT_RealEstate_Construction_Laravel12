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
    // Shared V23 conversational engine over loopback nginx (web sessions only; identity from session).
    'v23_bridge' => [
        'enabled' => env('ASAB_V23_BRIDGE_ENABLED', false),
        'url' => env('ASAB_V23_BRIDGE_URL', 'http://127.0.0.1:18080/answer'),
        'timeout' => (float) env('ASAB_V23_BRIDGE_TIMEOUT', 48),
    ],
    // Messages kept per user for the history panel (older ones remain in the audit table).
    'history' => 20,
];
