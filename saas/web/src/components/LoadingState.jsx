/**
 * Indicateur de chargement — le loader animé de la charte Auditron, centré au
 * milieu de la zone d'affichage. L'animation vit dans le SVG lui-même (tracé
 * puis remplissage, en boucle).
 */
export default function LoadingState({ label = "Chargement en cours" }) {
  return (
    <div
      className="flex min-h-[55vh] flex-col items-center justify-center gap-4"
      role="status"
      aria-live="polite"
    >
      <img
        src="/auditron-loader.svg"
        alt=""
        aria-hidden="true"
        className="h-28 w-auto"
      />
      <strong className="text-ink-700">{label}</strong>
    </div>
  );
}
