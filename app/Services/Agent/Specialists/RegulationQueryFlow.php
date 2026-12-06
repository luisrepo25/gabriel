<?php

namespace App\Services\Agent\Specialists;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentReply;
use App\Services\Agent\IntentDecision;

/**
 * Consulta documental: LLM formula la consulta, búsqueda de texto completo y LLM redacta citando.
 * MARCADOR: se implementa en la fase 5 (ver RiskAssessmentFlow).
 */
class RegulationQueryFlow implements Specialist
{
    public function handle(AgentContext $ctx, IntentDecision $decision): AgentReply
    {
        return new AgentReply(
            'La consulta del reglamento todavía no está habilitada en esta versión del asistente.',
            AgentRoute::RegulationQuery,
            AgentRunStatus::Failed,
            'RegulationQueryFlow aún no está implementado (fase 5).',
        );
    }
}
