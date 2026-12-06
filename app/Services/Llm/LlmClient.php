<?php

namespace App\Services\Llm;

use App\Exceptions\LlmConfigurationException;
use App\Exceptions\LlmInvalidOutputException;
use App\Exceptions\LlmRequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cliente LLM hecho a mano con el cliente Http de Laravel (sin SDK).
 *
 *  - text():  respuesta en texto libre.
 *  - json():  respuesta en JSON validada con el Validator de Laravel.
 *
 * Reintentos: una vez ante fallo de transporte (timeout, 429, 5xx) y una vez ante
 * JSON inválido. Los tokens se suman entre intentos. La clave de API nunca se registra
 * ni aparece en los mensajes de error.
 */
class LlmClient
{
    private const MAX_TRANSPORT_ATTEMPTS = 2;

    private const MAX_JSON_ATTEMPTS = 2;

    public function text(string $system, string $user, ?float $temperature = null): LlmResult
    {
        $start = hrtime(true);
        $reply = $this->chat($system, $user, false, $temperature ?? (float) config('llm.temperature'));

        return new LlmResult($reply['content'], null, $reply['in'], $reply['out'], $this->elapsedMs($start), $reply['attempts']);
    }

    /**
     * @param  array<string, mixed>  $schemaHint  reglas del Validator de Laravel para el objeto JSON esperado
     *
     * @throws LlmInvalidOutputException si tras el reintento el JSON sigue siendo inválido
     */
    public function json(string $system, string $user, array $schemaHint): LlmResult
    {
        $start = hrtime(true);
        $tokensIn = $tokensOut = $attempts = 0;
        $lastError = '';

        for ($try = 1; $try <= self::MAX_JSON_ATTEMPTS; $try++) {
            $prompt = $try === 1
                ? $user
                : $user."\n\nTu respuesta anterior no fue válida ({$lastError}). Responde de nuevo SOLO con el objeto JSON pedido.";

            try {
                $reply = $this->chat($system."\n\nResponde únicamente con un objeto JSON válido, sin texto adicional.", $prompt, true, 0.0);
            } catch (LlmRequestException $e) {
                // Conserva los tokens de intentos anteriores al propagar el fallo de transporte.
                throw new LlmRequestException($e->getMessage(), $tokensIn + $e->tokensIn, $tokensOut + $e->tokensOut, $e->getPrevious());
            }

            $tokensIn += $reply['in'];
            $tokensOut += $reply['out'];
            $attempts += $reply['attempts'];

            try {
                $data = $this->decode($reply['content']);
                Validator::make($data, $schemaHint)->validate();

                return new LlmResult($reply['content'], $data, $tokensIn, $tokensOut, $this->elapsedMs($start), $attempts);
            } catch (ValidationException $e) {
                $lastError = 'JSON fuera de formato: '.implode(' ', $e->validator->errors()->all());
            } catch (\JsonException $e) {
                $lastError = 'no es JSON válido';
            }
        }

        throw new LlmInvalidOutputException("El LLM no devolvió un JSON válido tras reintentar ({$lastError}).", $tokensIn, $tokensOut);
    }

    /**
     * Una llamada a /chat/completions con reintento de transporte.
     *
     * @return array{content: string, in: int, out: int, attempts: int}
     */
    private function chat(string $system, string $user, bool $jsonMode, float $temperature): array
    {
        $this->assertConfigured();

        $payload = [
            'model' => config('llm.model'),
            'temperature' => $temperature,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
        ];
        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $failure = 'sin respuesta';
        for ($attempt = 1; $attempt <= self::MAX_TRANSPORT_ATTEMPTS; $attempt++) {
            try {
                $response = Http::baseUrl(rtrim((string) config('llm.base_url'), '/'))
                    ->withToken((string) config('llm.api_key'))
                    ->acceptJson()
                    ->timeout((int) config('llm.timeout'))
                    ->post('/chat/completions', $payload);
            } catch (ConnectionException $e) {
                $failure = 'no se pudo conectar con el proveedor LLM (timeout o red)';
                $this->pauseBeforeRetry($attempt);

                continue;
            }

            if ($response->successful()) {
                return $this->parse($response, $attempt);
            }

            $failure = "el proveedor LLM respondió HTTP {$response->status()}";
            // 4xx (salvo 429) no se arregla reintentando: clave inválida, modelo inexistente, etc.
            if ($response->status() !== 429 && $response->status() < 500) {
                throw new LlmRequestException($failure.': '.$this->errorDetail($response));
            }
            $this->pauseBeforeRetry($attempt);
        }

        throw new LlmRequestException(ucfirst($failure).' tras reintentar.');
    }

    /** @return array{content: string, in: int, out: int, attempts: int} */
    private function parse(Response $response, int $attempts): array
    {
        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new LlmRequestException('El proveedor LLM respondió sin contenido.');
        }

        return [
            'content' => trim($content),
            'in' => (int) $response->json('usage.prompt_tokens', 0),
            'out' => (int) $response->json('usage.completion_tokens', 0),
            'attempts' => $attempts,
        ];
    }

    /**
     * Extrae el objeto JSON aunque venga dentro de un bloque ```json ... ```.
     *
     * @throws \JsonException
     */
    private function decode(string $content): array
    {
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        if ($start === false || $end === false || $end < $start) {
            throw new \JsonException('Sin objeto JSON');
        }

        $data = json_decode(substr($content, $start, $end - $start + 1), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($data)) {
            throw new \JsonException('El JSON no es un objeto');
        }

        return $data;
    }

    private function assertConfigured(): void
    {
        $missing = array_filter([
            'LLM_BASE_URL' => config('llm.base_url'),
            'LLM_MODEL' => config('llm.model'),
            'LLM_API_KEY' => config('llm.api_key'),
        ], fn ($value) => blank($value));

        if ($missing !== []) {
            throw new LlmConfigurationException('Falta configurar el LLM en .env: '.implode(', ', array_keys($missing)).'.');
        }
    }

    private function errorDetail(Response $response): string
    {
        $message = $response->json('error.message') ?? $response->body();

        return mb_substr((string) $message, 0, 200);
    }

    private function pauseBeforeRetry(int $attempt): void
    {
        $delay = (int) config('llm.retry_delay_ms');
        if ($attempt < self::MAX_TRANSPORT_ATTEMPTS && $delay > 0) {
            usleep($delay * 1000);
        }
    }

    private function elapsedMs(int $start): int
    {
        return (int) round((hrtime(true) - $start) / 1_000_000);
    }
}
