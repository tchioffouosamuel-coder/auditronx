<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Trace qu'un appel a été pris sur une séance (un créneau d'emploi du temps à
 * une date), indépendamment de son contenu : une classe tout-présente ne crée
 * aucune ligne dans `appels_eleves`, mais l'appel a bien été fait. Sert à
 * signaler visuellement les séances déjà traitées.
 */
class AppelPris extends Model
{
    protected $table = 'appels_pris';

    protected $fillable = [
        'emploi_du_temps_id',
        'date',
    ];
}
