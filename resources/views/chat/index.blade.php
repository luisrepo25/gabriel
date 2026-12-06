@extends('layouts.app')

@section('title', 'Chat')

@section('content')
<div class="chat-layout">
    <aside class="card chat-side">
        <h2>Conversaciones</h2>
        <a class="btn-link" href="{{ route('chat.index') }}">+ Nueva conversación</a>
        <ul class="conv-list">
            @forelse ($conversations as $c)
                <li @class(['active' => $conversation && $conversation->id === $c->id])>
                    <a href="{{ route('chat.show', $c) }}">{{ $c->title ?: 'Sin título' }}</a>
                    @if ($c->status->value === 'awaiting_info')
                        <small class="badge badge-warn">esperando datos</small>
                    @endif
                </li>
            @empty
                <li class="muted">Aún no tienes conversaciones.</li>
            @endforelse
        </ul>
    </aside>

    <section class="card chat-main">
        @if ($conversation)
            <h2>{{ $conversation->title ?: 'Conversación' }}</h2>
            <div class="messages">
                @foreach ($conversation->messages as $m)
                    <div class="msg msg-{{ $m->role->value }}">
                        <div class="msg-role">{{ $m->role->value === 'user' ? 'Tú' : 'Asistente' }}</div>
                        <div class="msg-body">{!! nl2br(e($m->content)) !!}</div>
                        @if ($m->role->value === 'assistant' && $m->producedByRun)
                            <a class="msg-log" href="{{ route('runs.show', $m->producedByRun->id) }}">ver registro</a>
                        @endif
                    </div>
                @endforeach
            </div>
            <form method="POST" action="{{ route('chat.send', $conversation) }}">
                @csrf
                <label for="message">Tu mensaje</label>
                <textarea id="message" name="message" rows="3" maxlength="{{ config('agent.max_message_length') }}" required>{{ old('message') }}</textarea>
                @error('message') <p class="error">{{ $message }}</p> @enderror
                <button type="submit">Enviar</button>
            </form>
        @else
            <h2>Nueva conversación</h2>
            <p class="muted">Cuéntame tu situación (horas de estudio, reprobadas, faltas y notas de los dos parciales) o pregunta por el reglamento.</p>
            <form method="POST" action="{{ route('chat.store') }}">
                @csrf
                <label for="message">Tu mensaje</label>
                <textarea id="message" name="message" rows="3" maxlength="{{ config('agent.max_message_length') }}" required>{{ old('message') }}</textarea>
                @error('message') <p class="error">{{ $message }}</p> @enderror
                <button type="submit">Enviar</button>
            </form>
        @endif
    </section>
</div>
@endsection
