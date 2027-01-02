<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantMessage extends Model
{
    public const UTILISATEUR = 'utilisateur';

    public const ASSISTANT = 'assistant';

    protected $fillable = ['conversation_id', 'role', 'contenu', 'outils', 'documents', 'actions', 'modele'];

    protected $casts = ['outils' => 'array', 'documents' => 'array', 'actions' => 'array'];
}
