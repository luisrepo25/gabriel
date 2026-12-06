<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PredictRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Rangos del dataset UCI (ver CLAUDE.md §2). */
    public function rules(): array
    {
        return [
            'study_time' => ['required', 'integer', 'between:1,4'],
            'failures' => ['required', 'integer', 'between:0,4'],
            'absences' => ['required', 'integer', 'between:0,93'],
            'grade_1' => ['required', 'numeric', 'between:0,20'],
            'grade_2' => ['required', 'numeric', 'between:0,20'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'agent_run_id' => ['nullable', 'integer', 'exists:agent_runs,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'study_time' => 'tiempo de estudio',
            'failures' => 'materias reprobadas',
            'absences' => 'inasistencias',
            'grade_1' => 'nota del primer parcial',
            'grade_2' => 'nota del segundo parcial',
        ];
    }

    /** Solo las cinco variables del modelo, con su tipo numérico. */
    public function features(): array
    {
        $data = $this->validated();

        return [
            'study_time' => (int) $data['study_time'],
            'failures' => (int) $data['failures'],
            'absences' => (int) $data['absences'],
            'grade_1' => (float) $data['grade_1'],
            'grade_2' => (float) $data['grade_2'],
        ];
    }
}
