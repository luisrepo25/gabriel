<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AgentRun;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

/**
 * Registro de ejecuciones del agente (vista para la defensa). Admin y tutor ven todas;
 * el estudiante solo las de sus conversaciones.
 */
class AgentRunController extends Controller
{
    public function index(): View
    {
        $runs = $this->visibleRuns()
            ->with(['message', 'conversation'])
            ->latest('id')
            ->paginate(25);

        return view('runs.index', ['runs' => $runs]);
    }

    public function show(int $run): View
    {
        $run = $this->visibleRuns()
            ->with(['steps.prediction', 'message', 'responseMessage', 'conversation'])
            ->findOrFail($run);

        return view('runs.show', ['run' => $run]);
    }

    /** @return Builder<AgentRun> */
    private function visibleRuns(): Builder
    {
        $user = auth()->user();
        $query = AgentRun::query();

        if ($user->role === UserRole::Student) {
            $query->whereHas('conversation', fn (Builder $q) => $q->where('user_id', $user->id));
        }

        return $query;
    }
}
