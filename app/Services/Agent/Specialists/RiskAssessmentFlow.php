<?php

namespace App\Services\Agent\Specialists;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use App\Services\Agent\AgentContext;
use App\Services\Agent\AgentReply;
use App\Services\Agent\IntentDecision;

/**
 * Patrón Prompt chaining (extraer variables, predecir, consultar el reglamento, redactar).
 * MARCADOR: se implementa en la fase 5. Mientras tanto responde con honestidad y deja la
 * ejecución en `failed`, para no simular una predicción que no se hizo.
 */
class RiskAssessmentFlow implements Specialist
{
    public function handle(AgentContext $ctx, IntentDecision $decision): AgentReply
    {
        return new AgentReply(
            'La evaluación de riesgo todavía no está habilitada en esta versión del asistente.',
            AgentRoute::RiskAssessment,
            AgentRunStatus::Failed,
            'RiskAssessmentFlow aún no está implementado (fase 5).',
        );
    }
}
