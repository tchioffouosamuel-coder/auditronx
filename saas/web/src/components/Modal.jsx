import { useEffect, useRef } from "react";
import { jouerClicInterdit } from "../lib/sons";

/*
  Largeur maximale, paramétrable : les formulaires restent étroits (défaut
  « lg »), mais une boîte qui montre un tableau large (bulletin par élève) a
  besoin de place — sinon son contenu défile horizontalement, pénible à lire.
*/
const LARGEURS = {
  lg: "max-w-lg",
  xl: "max-w-xl",
  "2xl": "max-w-2xl",
  "3xl": "max-w-3xl",
  "4xl": "max-w-4xl",
  "5xl": "max-w-5xl",
  "6xl": "max-w-6xl",
};

export default function Modal({ title, onClose, children, size = "lg" }) {
  const panneau = useRef(null);
  const largeur = LARGEURS[size] ?? LARGEURS.lg;

  /*
    `onClose` est toujours passé en fonction fléchée par les appelants, donc
    recréé à chaque rendu. Le garder dans les dépendances d'un effet qui
    déplace le focus rejouait cet effet à CHAQUE frappe : le curseur quittait
    le champ de saisie à chaque caractère et il fallait recliquer dedans. On
    le lit donc à travers une référence, et on sépare les deux effets.
  */
  const fermer = useRef(onClose);

  // Mise à jour après chaque rendu (pas pendant : une référence ne se touche
  // pas en cours de rendu), sans tableau de dépendances.
  useEffect(() => {
    fermer.current = onClose;
  });

  // Une seule fois, à l'ouverture : sans ça le focus resterait sur le bouton
  // qui a ouvert la boîte, derrière l'overlay.
  useEffect(() => {
    panneau.current?.focus();
  }, []);

  /*
    Défilement de la page bloqué derrière la boîte, pour ne pas perdre sa place
    dans la liste en revenant. La fermeture ne se fait QUE par le bouton « ✕ »
    (ou les boutons « Annuler » des formulaires) : ni Échap, ni clic à
    l'extérieur — on ne perd plus une saisie sur un geste involontaire.
  */
  useEffect(() => {
    const overflowInitial = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    return () => {
      document.body.style.overflow = overflowInitial;
    };
  }, []);

  return (
    <div
      className="animate-fade-in fixed inset-0 z-50 flex items-end justify-center bg-brand-950/40 p-0 backdrop-blur-sm sm:items-center sm:p-4"
      /* Clic à l'extérieur du panneau : la boîte reste ouverte, mais on émet un
         son d'action refusée (comme un « ding » Windows) pour signaler que seul
         le bouton de fermeture ferme la fenêtre. */
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) jouerClicInterdit();
      }}
    >
      <div
        ref={panneau}
        role="dialog"
        aria-modal="true"
        aria-label={typeof title === "string" ? title : undefined}
        tabIndex={-1}
        className={`flex max-h-[90vh] w-full ${largeur} flex-col rounded-t-2xl bg-white shadow-float outline-none sm:rounded-2xl`}
      >
        <div className="flex shrink-0 items-center justify-between gap-3 border-b border-ink-100 px-6 py-4">
          <h2 className="text-base font-bold text-ink-900">{title}</h2>
          <button
            onClick={onClose}
            aria-label="Fermer"
            className="-mr-2 shrink-0 rounded-xl p-1.5 text-ink-400 transition hover:bg-ink-50 hover:text-ink-700"
          >
            <span aria-hidden="true" className="material-symbols-rounded text-[20px]">
              close
            </span>
          </button>
        </div>
        <div className="overflow-y-auto px-6 py-4">{children}</div>
      </div>
    </div>
  );
}
