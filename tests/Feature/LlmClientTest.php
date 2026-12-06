<?php

namespace Tests\Feature;

use App\Exceptions\LlmConfigurationException;
use App\Exceptions\LlmInvalidOutputException;
use App\Exceptions\LlmRequestException;
use App\Services\Llm\LlmClient;
use App\Services\Llm\Prompts;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LlmClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'llm.provider' => 'groq',
            'llm.base_url' => 'https://llm.test/v1',
            'llm.model' => 'modelo-de-prueba',
            'llm.api_key' => 'clave-secreta-123',
            'llm.timeout' => 5,
            'llm.retry_delay_ms' => 0,
        ]);
    }

    private function completion(string $content, int $in = 10, int $out = 5): array
    {
        return [
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
            'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out],
        ];
    }

    public function test_text_returns_content_and_token_counts(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('Hola, soy el asistente.', 20, 7))]);

        $result = app(LlmClient::class)->text('sistema', 'usuario');

        $this->assertSame('Hola, soy el asistente.', $result->content);
        $this->assertNull($result->data);
        $this->assertSame(20, $result->tokensIn);
        $this->assertSame(7, $result->tokensOut);
        $this->assertSame(1, $result->attempts);
    }

    public function test_request_uses_configured_url_model_and_bearer_token(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('ok'))]);

        app(LlmClient::class)->text('sistema', 'usuario');

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://llm.test/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer clave-secreta-123')
                && $request['model'] === 'modelo-de-prueba'
                && $request['messages'][0] === ['role' => 'system', 'content' => 'sistema']
                && $request['messages'][1] === ['role' => 'user', 'content' => 'usuario'];
        });
    }

    public function test_json_parses_and_validates_the_output(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('{"intent":"risk_assessment","confidence":0.9,"reason":"da sus notas"}'))]);

        $result = app(LlmClient::class)->json(Prompts::routerSystem(), 'Saqué 12 y 13, ¿apruebo?', Prompts::routerSchema());

        $this->assertSame('risk_assessment', $result->data['intent']);
        Http::assertSent(fn (Request $r) => ($r['response_format']['type'] ?? null) === 'json_object'
            && str_contains($r['messages'][0]['content'], 'JSON'));
    }

    public function test_json_inside_a_markdown_fence_is_accepted(): void
    {
        $fenced = "Claro:\n```json\n{\"query\": \"recuperación or materia\"}\n```";
        Http::fake(['llm.test/*' => Http::response($this->completion($fenced))]);

        $result = app(LlmClient::class)->json('s', 'u', Prompts::querySchema());

        $this->assertSame('recuperación or materia', $result->data['query']);
    }

    public function test_invalid_json_is_retried_once_and_tokens_are_summed(): void
    {
        Http::fake(['llm.test/*' => Http::sequence()
            ->push($this->completion('no es json', 10, 3))
            ->push($this->completion('{"query": "asistencia or faltas"}', 12, 4)),
        ]);

        $result = app(LlmClient::class)->json('s', 'u', Prompts::querySchema());

        $this->assertSame('asistencia or faltas', $result->data['query']);
        $this->assertSame(22, $result->tokensIn);
        $this->assertSame(7, $result->tokensOut);
        Http::assertSentCount(2);
        // El reintento le explica al modelo qué falló.
        Http::assertSent(fn (Request $r) => str_contains($r['messages'][1]['content'], 'no fue válida'));
    }

    public function test_schema_violation_counts_as_invalid_and_is_retried(): void
    {
        Http::fake(['llm.test/*' => Http::sequence()
            ->push($this->completion('{"intent":"cocinar","confidence":0.9,"reason":"x"}'))
            ->push($this->completion('{"intent":"out_of_scope","confidence":0.95,"reason":"no es académico"}')),
        ]);

        $result = app(LlmClient::class)->json('s', 'u', Prompts::routerSchema());

        $this->assertSame('out_of_scope', $result->data['intent']);
        Http::assertSentCount(2);
    }

    public function test_json_fails_after_the_single_retry(): void
    {
        Http::fake(['llm.test/*' => Http::response($this->completion('{"intent":"cocinar"}', 10, 2))]);

        try {
            app(LlmClient::class)->json('s', 'u', Prompts::routerSchema());
            $this->fail('Debió lanzar LlmInvalidOutputException');
        } catch (LlmInvalidOutputException $e) {
            $this->assertSame(20, $e->tokensIn);
            $this->assertSame(4, $e->tokensOut);
        }

        Http::assertSentCount(2);
    }

    public function test_server_error_is_retried_once(): void
    {
        Http::fake(['llm.test/*' => Http::sequence()
            ->push(['error' => ['message' => 'sobrecargado']], 503)
            ->push($this->completion('listo')),
        ]);

        $result = app(LlmClient::class)->text('s', 'u');

        $this->assertSame('listo', $result->content);
        $this->assertSame(2, $result->attempts);
    }

    public function test_rate_limit_is_retried(): void
    {
        Http::fake(['llm.test/*' => Http::sequence()->push([], 429)->push($this->completion('listo'))]);

        $this->assertSame('listo', app(LlmClient::class)->text('s', 'u')->content);
    }

    public function test_connection_failure_is_retried_then_reported(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $this->expectException(LlmRequestException::class);
        $this->expectExceptionMessage('timeout o red');

        try {
            app(LlmClient::class)->text('s', 'u');
        } finally {
            $this->assertSame(2, $calls);
        }
    }

    public function test_client_errors_are_not_retried_and_do_not_leak_the_key(): void
    {
        Http::fake(['llm.test/*' => Http::response(['error' => ['message' => 'Invalid API Key']], 401)]);

        try {
            app(LlmClient::class)->text('s', 'u');
            $this->fail('Debió lanzar LlmRequestException');
        } catch (LlmRequestException $e) {
            $this->assertStringContainsString('401', $e->getMessage());
            $this->assertStringNotContainsString('clave-secreta-123', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_empty_content_is_an_error(): void
    {
        Http::fake(['llm.test/*' => Http::response(['choices' => [['message' => ['content' => '']]]])]);

        $this->expectException(LlmRequestException::class);
        app(LlmClient::class)->text('s', 'u');
    }

    public function test_missing_configuration_fails_before_any_request(): void
    {
        Http::fake();
        config(['llm.api_key' => null, 'llm.model' => '']);

        try {
            app(LlmClient::class)->text('s', 'u');
            $this->fail('Debió lanzar LlmConfigurationException');
        } catch (LlmConfigurationException $e) {
            $this->assertStringContainsString('LLM_API_KEY', $e->getMessage());
            $this->assertStringContainsString('LLM_MODEL', $e->getMessage());
        }

        Http::assertNothingSent();
    }
}
