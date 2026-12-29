<?php

namespace App\Models\Central;

/**
 * Un établissement du registre national (cartescolaire.cm) : son code et son
 * nom. Table centrale, partagée par tous les établissements — c'est la liste
 * où l'on choisit « un autre établissement » pour y chercher un matricule
 * national (cf. MatriculeNational::rechercher).
 */
class NationalSchool extends ModeleCentral
{
    protected $table = 'national_schools';

    protected $fillable = ['code', 'name'];
}
