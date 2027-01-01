<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Conversation avec l'assistant IA : privée, visible de son seul auteur. */
class AssistantConversation extends Model
{
    protected $fillable = ['user_id', 'titre'];

    protected $casts = ['user_id' => 'integer'];

    public function messages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class, 'conversation_id')->orderBy('id');
    }
}
