import { useEffect, useRef, useState } from "react";

// Demi-hauteur du bouton + marge : les flèches ne débordent pas du tableau.
const MARGE = 24;
// Hauteur des barres collantes en haut de page, qui recouvrent le tableau.
const BARRE_HAUTE = 64;

/** Zone verticale réellement visible : fenêtre, réduite par une éventuelle modale. */
function zoneVisible(element) {
  let haut = BARRE_HAUTE;
  let bas = window.innerHeight;
  for (let p = element.parentElement; p && p !== document.body; p = p.parentElement) {
    const { overflowY, position } = getComputedStyle(p);
    if (overflowY === "auto" || overflowY === "scroll") {
      const r = p.getBoundingClientRect();
      haut = Math.max(haut, r.top);
      bas = Math.min(bas, r.bottom);
    }
    // Au-delà d'une modale, la page derrière ne contraint plus rien.
    if (position === "fixed") break;
  }
  return { haut, bas };
}

/**
 * Conteneur de tableau défilant en X. Dès que le contenu déborde, une flèche
 * ronde apparaît du côté où il reste des colonnes à voir. Elle reste ancrée au
 * milieu de la partie VISIBLE du tableau : sur un tableau plus haut que
 * l'écran, plus besoin de descendre jusqu'à la barre de défilement.
 *
 * Toute `<table>` doit être enveloppée dans ce composant. `className`
 * s'applique au cadre extérieur (card, marges, `hidden lg:block`…).
 *
 * La position est calculée en JS et non en `sticky` : `main` et plusieurs
 * cartes sont en `overflow-hidden`, ce qui neutralise le `sticky`.
 */
export default function TableScroll({ className = "", children }) {
  const cadre = useRef(null);
  const zone = useRef(null);
  const [gauche, setGauche] = useState(false);
  const [droite, setDroite] = useState(false);

  useEffect(() => {
    const el = zone.current;
    const exterieur = cadre.current;
    let image = 0;

    function mesurer() {
      image = 0;
      const reste = el.scrollWidth - el.clientWidth;
      // 1px de tolérance : `scrollLeft` est fractionnaire sur écran zoomé.
      setGauche(reste > 1 && el.scrollLeft > 1);
      setDroite(reste > 1 && el.scrollLeft < reste - 1);
      if (reste <= 1) return;

      const r = exterieur.getBoundingClientRect();
      const { haut, bas } = zoneVisible(exterieur);
      const milieu = (Math.max(r.top, haut) + Math.min(r.bottom, bas)) / 2 - r.top;
      const y =
        r.height < 2 * MARGE
          ? r.height / 2
          : Math.min(Math.max(milieu, MARGE), r.height - MARGE);
      exterieur.style.setProperty("--fleche-y", `${y}px`);
    }

    function planifier() {
      if (!image) image = requestAnimationFrame(mesurer);
    }

    const observateur = new ResizeObserver(planifier);
    observateur.observe(el);
    // La table change de largeur (données, colonnes) sans que le cadre bouge.
    for (const enfant of el.children) observateur.observe(enfant);
    // Un contenu inséré plus haut dans la page décale le tableau.
    observateur.observe(document.body);

    // En capture : `scroll` ne remonte pas, or une modale a son propre défilement.
    window.addEventListener("scroll", planifier, { capture: true, passive: true });
    window.addEventListener("resize", planifier);
    planifier();

    return () => {
      cancelAnimationFrame(image);
      observateur.disconnect();
      window.removeEventListener("scroll", planifier, { capture: true });
      window.removeEventListener("resize", planifier);
    };
  }, []);

  function defiler(sens) {
    const el = zone.current;
    const reduit = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    el.scrollBy({
      left: sens * el.clientWidth * 0.75,
      behavior: reduit ? "auto" : "smooth",
    });
  }

  return (
    <div ref={cadre} className={`relative ${className}`}>
      <div ref={zone} className="overflow-x-auto rounded-[inherit]">
        {children}
      </div>
      {gauche && <Fleche cote="gauche" onClick={() => defiler(-1)} />}
      {droite && <Fleche cote="droite" onClick={() => defiler(1)} />}
    </div>
  );
}

function Fleche({ cote, onClick }) {
  const aGauche = cote === "gauche";
  return (
    <button
      type="button"
      onClick={onClick}
      aria-label={`Faire défiler le tableau vers la ${cote}`}
      style={{ top: "var(--fleche-y, 50%)" }}
      /* z-[11] : au-dessus des colonnes figées (z-10), sous les barres (z-20). */
      className={`absolute z-[11] flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-brand-200 bg-white/90 text-brand-700 shadow-lg transition-colors hover:bg-brand-700 hover:text-white print:hidden ${
        aGauche ? "left-1.5" : "right-1.5"
      }`}
    >
      {/* SVG plutôt que la police d'icônes : tant qu'elle charge, son texte de
          repli (« chevron_right ») déborderait sur le tableau. */}
      <svg
        aria-hidden="true"
        viewBox="0 0 24 24"
        className="h-6 w-6"
        fill="none"
        stroke="currentColor"
        strokeWidth="2.5"
        strokeLinecap="round"
        strokeLinejoin="round"
      >
        <path d={aGauche ? "M15 6l-6 6 6 6" : "M9 6l6 6-6 6"} />
      </svg>
    </button>
  );
}
