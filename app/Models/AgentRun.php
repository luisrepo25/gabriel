<?php

namespace App\Models;

use App\Enums\AgentRoute;
use App\Enums\AgentRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'conversation_id', 'message_id', 'response_message_id', 'route', 'status',
    'llm_provider', 'llm_model', 'tool_calls_count', 'total_tokens', 'error_message',
    'started_at', 'finished_at',
])]
class AgentRun extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'route' => AgentRoute::class,
            'status' => AgentRunStatus::class,
            'tool_calls_count' => 'integer',
            'total_tokens' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function responseMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'response_message_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(AgentStep::class)->orderBy('step_no');
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(Prediction::class);
    }
}
