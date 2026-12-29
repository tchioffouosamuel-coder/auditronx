/**
 * Accès total à l'établissement (gouvernance : comptes, sanctions, journal
 * d'audit…). L'API réserve ces écrans aux accréditations à accès total qui ne
 * sont pas elles-mêmes bridées (surveillance générale). On masque les entrées
 * dans les mêmes conditions, pour ne pas proposer une page qui répondrait 403.
 */
export function aAccesTotal(user) {
  const accreditation = user?.accreditation;

  if (!accreditation) return true;

  // Portée structurée (spécialités/classes) : elle prime sur le groupe hérité
  // « * ». Un « Censeur STT » n'est PAS un accès total, même si son groupe vaut
  // encore « * » en base — sinon il verrait les menus d'administration
  // (Configuration, Classes, Disciplines…) et toutes les données, alors que
  // l'API le restreint désormais à sa spécialité (voir Accreditation::estAccesTotal).
  if (
    (accreditation.specialites?.length ?? 0) > 0 ||
    (accreditation.classes?.length ?? 0) > 0
  ) {
    return false;
  }

  return accreditation.groupe === "*" && !accreditation.exclut_administration;
}
