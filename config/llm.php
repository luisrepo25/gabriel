<?php

return [

    /*
    | Cliente LLM hecho a mano (App\Services\Llm\LlmClient).
    | Habla el formato /chat/completions compatible con OpenAI (Groq lo ofrece).
    | La clave vive solo en .env y nunca se registra en agent_steps.
    */

    'provider' => env('LLM_PROVIDER'),
    'model' => env('LLM_MODEL'),
    'api_key' => env('LLM_API_KEY'),
    'base_url' => env('LLM_BASE_URL'),

    // Segundos máximos por llamada HTTP.
    'timeout' => (int) env('LLM_TIMEOUT', 30),

    // Espera antes del reintento (ms).
    'retry_delay_ms' => (int) env('LLM_RETRY_DELAY_MS', 500),

    'temperature' => (float) env('LLM_TEMPERATURE', 0.2),

];
