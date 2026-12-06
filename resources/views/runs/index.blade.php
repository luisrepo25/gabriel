@extends('layouts.app')

@section('title', 'Registros del agente')

@section('content')
<div class="card">
    <h1>Registros del agente</h1>
    <table class="table">
        <thead>
            <tr><th>#</th><th>Mensaje</th><th>Ruta</th><th>Estado</th><th>Herramientas</th><th>Tokens</th><th>Fecha</th></tr>
        </thead>
        <tbody>
            @forelse ($runs as $run)
                <tr>
                    <td><a href="{{ route('runs.show', $run->id) }}">{{ $run->id }}</a></td>
                    <td>{{ \Illuminate\Support\Str::limit($run->message?->content, 50) }}</td>
                    <td>{{ $run->route?->value ?? '—' }}</td>
                    <td><span class="badge badge-{{ $run->status->value }}">{{ $run->status->value }}</span></td>
                    <td>{{ $run->tool_calls_count }}</td>
                    <td>{{ $run->total_tokens }}</td>
                    <td>{{ $run->started_at?->format('Y-m-d H:i:s') }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Todavía no hay ejecuciones.</td></tr>
            @endforelse
        </tbody>
    </table>
    {{ $runs->links() }}
</div>
@endsection
