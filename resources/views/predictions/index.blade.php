@extends('layouts.app')

@section('title', 'Predicción de riesgo')

@section('content')
    <div class="card">
        <h1>¿Aprobaré o reprobaré?</h1>
        <p class="muted">Ingresa tus datos y el modelo estimará si apruebas (nota final de 10 o más sobre 20).</p>

        @error('model') <div class="alert alert-error">{{ $message }}</div> @enderror

        <form method="POST" action="{{ route('predictions.store') }}">
            @csrf
            <label for="study_time">Tiempo de estudio semanal</label>
            <select id="study_time" name="study_time" required>
                @foreach ([1 => 'Menos de 2 horas', 2 => 'Entre 2 y 5 horas', 3 => 'Entre 5 y 10 horas', 4 => 'Más de 10 horas'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('study_time') == $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('study_time') <p class="error">{{ $message }}</p> @enderror

            <label for="failures">Materias reprobadas antes (0 a 4)</label>
            <input id="failures" type="number" name="failures" min="0" max="4" value="{{ old('failures', 0) }}" required>
            @error('failures') <p class="error">{{ $message }}</p> @enderror

            <label for="absences">Inasistencias (0 a 93)</label>
            <input id="absences" type="number" name="absences" min="0" max="93" value="{{ old('absences', 0) }}" required>
            @error('absences') <p class="error">{{ $message }}</p> @enderror

            <label for="grade_1">Nota del primer parcial (0 a 20)</label>
            <input id="grade_1" type="number" name="grade_1" min="0" max="20" step="0.5" value="{{ old('grade_1') }}" required>
            @error('grade_1') <p class="error">{{ $message }}</p> @enderror

            <label for="grade_2">Nota del segundo parcial (0 a 20)</label>
            <input id="grade_2" type="number" name="grade_2" min="0" max="20" step="0.5" value="{{ old('grade_2') }}" required>
            @error('grade_2') <p class="error">{{ $message }}</p> @enderror

            <button type="submit">Predecir</button>
        </form>
    </div>

    @if ($prediction)
        @php $passes = $prediction->predicted_label->value === 'pass'; @endphp
        <div class="card result {{ $passes ? 'result-pass' : 'result-fail' }}">
            <h2>{{ $passes ? 'Aprobarías' : 'Estás en riesgo de reprobar' }}</h2>
            <p>Probabilidad de esta clasificación: <strong>{{ number_format($prediction->probability * 100, 1) }} %</strong></p>
            <p class="muted">Modelo {{ $prediction->mlModel->name }} v{{ $prediction->mlModel->version }}</p>
        </div>
    @endif
@endsection
