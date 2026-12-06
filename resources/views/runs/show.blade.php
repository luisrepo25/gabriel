@extends('layouts.app')

@section('title', 'Ejecución #'.$run->id)

@section('content')
<p><a href="{{ route('runs.index') }}">&larr; Registros</a>
    @if ($run->conversation) · <a href="{{ route('chat.show', $run->conversation_id) }}">ver conversación</a> @endif</p>

<div class="card">
    <h1>Ejecución #{{ $run->id }}</h1>
    <dl class="meta">
        <dt>Ruta</dt><dd>{{ $run->route?->value ?? '—' }}</dd>
        <dt>Estado</dt><dd><span class="badge badge-{{ $run->status->value }}">{{ $run->status->value }}</span></dd>
        <dt>Herramientas usadas</dt><dd>{{ $run->tool_calls_count }} (tope {{ config('agent.max_tool_calls') }})</dd>
        <dt>Modelo</dt><dd>{{ $run->llm_provider }} / {{ $run->llm_model }}</dd>
        <dt>Tokens</dt><dd>{{ $run->total_tokens }}</dd>
        <dt>Duración</dt><dd>{{ $run->started_at && $run->finished_at ? $run->started_at->diffInMilliseconds($run->finished_at).' ms' : '—' }}</dd>
    </dl>
    @if ($run->error_message)
        <div class="alert alert-error"><strong>Error:</strong> {{ $run->error_message }}</div>
    @endif
    <h3>Mensaje del usuario</h3>
    <blockquote>{!! nl2br(e($run->message?->content)) !!}</blockquote>
    <h3>Respuesta</h3>
    <blockquote>{!! nl2br(e($run->responseMessage?->content ?? '—')) !!}</blockquote>
</div>

<div class="card" style="margin-top:1rem">
    <h2>Pasos</h2>
    @foreach ($run->steps as $step)
        <details class="step step-{{ $step->status->value }}" @if ($step->status->value === 'error') open @endif>
            <summary>
                <strong>{{ $step->step_no }}. {{ $step->name }}</strong>
                <span class="badge">{{ $step->pattern->value }}</span>
                <span class="badge">{{ $step->type->value }}</span>
                <span class="badge badge-{{ $step->status->value }}">{{ $step->status->value }}</span>
                @if ($step->duration_ms !== null) <small>{{ $step->duration_ms }} ms</small> @endif
                @if ($step->tokens_in || $step->tokens_out) <small>{{ $step->tokens_in }}→{{ $step->tokens_out }} tokens</small> @endif
            </summary>
            @if ($step->error_message) <p class="error">{{ $step->error_message }}</p> @endif
            @if ($step->prediction)
                <p>Predicción #{{ $step->prediction->id }}: <strong>{{ $step->prediction->predicted_label?->value }}</strong> ({{ round((float) $step->prediction->probability * 100, 1) }} %)</p>
            @endif
            <div class="io">
                <div><h4>Entrada</h4><pre>{{ json_encode($step->input, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>
                <div><h4>Salida</h4><pre>{{ json_encode($step->output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>
            </div>
        </details>
    @endforeach
</div>
@endsection
