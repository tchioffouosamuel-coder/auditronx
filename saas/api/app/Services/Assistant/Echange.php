<?php

namespace App\Services\Assistant;

/**
 * Le dialogue avec un modèle le temps d'UNE demande.
 *
 * Chaque implémentation garde les messages au format natif de son fournisseur
 * (blocs de réflexion, signatures…) : ils doivent lui être renvoyés tels quels
 * entre deux appels d'outils. Rien de natif ne survit à la demande ; seul le
 * texte est conservé, ce qui permet de changer de modèle en cours de
 * conversation.
 */
interface Echange
{
    /** @throws FournisseurIndisponible */
    public function envoyer(): ReponseModele;

    /** @param array<int, array{id: string, contenu: string, erreur: bool}> $resultats */
    public function ajouterResultats(array $resultats): void;
}
