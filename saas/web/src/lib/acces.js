/**
 * Accès total à l'établissement (gouvernance : comptes, sanctions, journal
 * d'audit…). L'API réserve ces écrans aux accréditations à accès total qui ne
 * sont pas elles-mêmes bridées (surveillance générale). On masque les entrées
 * dans les mêmes conditions, pour ne pas proposer une page qui répondrait 403.
 */
export function aAccesTotal(user) {
  const accreditation = user?.accreditation;

  if (!accreditation) return true;

  return accreditation.groupe === "*" && !accreditation.exclut_administration;
}
