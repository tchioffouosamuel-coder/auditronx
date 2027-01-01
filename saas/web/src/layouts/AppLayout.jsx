import { useEffect, useId, useMemo, useRef, useState } from "react";
import { NavLink, Outlet, useLocation, useNavigate } from "react-router-dom";
import { useAuth } from "../context/AuthContext";
import { useTenant } from "../context/TenantContext";
import { aAccesTotal } from "../lib/acces";
import CentreTaches from "../components/taches/CentreTaches";
import ProgressModale from "../components/taches/ProgressModale";
import Assistant from "../components/assistant/Assistant";

/**
 * Détails techniques (appareils, bornes, points QR, firmwares, WiFi des
 * bornes) : réservés à l'accréditation « Conception » qui porte
 * `acces_technique`. À l'inverse d'`aAccesTotal`, un compte sans accréditation
 * n'y a PAS droit par défaut — l'absence du drapeau ferme l'accès, pour que la
 * restriction tienne même si une accréditation est mal renseignée. L'API
 * (middleware `technique`) fait foi ; on masque les liens pour ne pas proposer
 * une page qui répondrait 403.
 */
function aAccesTechnique(user) {
  return user?.accreditation?.acces_technique === true;
}

/**
 * Rôles par portée (refonte spécialités). Une accréditation « structurée »
 * déclare des spécialités (rôle pédagogique : animateur / censeur) et/ou des
 * classes (rôle disciplinaire : surveillant général). On ne filtre finement que
 * ces rôles-là : une accréditation sans portée structurée (ancien périmètre
 * texte) garde le menu complet d'avant, pour ne rien casser.
 */
function aPorteeStructuree(user) {
  const a = user?.accreditation;
  return (a?.specialites?.length ?? 0) > 0 || (a?.classes?.length ?? 0) > 0;
}

/** Pédagogie (animateur / censeur) : EDT, notes, conseil, progression. */
function aPedagogie(user) {
  return aAccesTotal(user) || !aPorteeStructuree(user) || (user?.accreditation?.specialites?.length ?? 0) > 0;
}

/** Discipline (surveillant général) : appel, absences, signalements, alertes. */
function aDiscipline(user) {
  return aAccesTotal(user) || !aPorteeStructuree(user) || (user?.accreditation?.classes?.length ?? 0) > 0;
}

/** Suivi du PERSONNEL (validation, bilans) : Direction et anciens rôles non structurés. */
function aSuiviPersonnel(user) {
  return aAccesTotal(user) || !aPorteeStructuree(user);
}

/**
 * Chaque lien porte une icône Material Symbols : la police était déjà chargée
 * mais la navigation restait une liste de vingt libellés texte, où l'on relit
 * tout pour retrouver un écran. L'icône donne un point d'ancrage visuel stable
 * d'une session à l'autre.
 */
// Navigation organisée par service de l'administration scolaire (arrêté
// portant organisation de l'administration des établissements, Chapitre IX,
// Art. 32) : Censorat, Surveillance générale, Ateliers, Direction. Chaque
// section regroupe les écrans du service, et sa visibilité est homogène — une
// section n'apparaît qu'aux rôles qui peuvent en voir au moins un écran (cf.
// le filtrage dans SidebarContent). Les services sans écran applicatif
// (intendance, comptabilité-matières, documentation, orientation, santé,
// activités, sports) restent des accréditations mais n'ont pas d'entrée ici.
const NAV_SECTIONS = [
  {
    title: "Vue d’ensemble",
    links: [
      { to: "/", label: "Tableau de bord", icon: "space_dashboard", end: true },
    ],
  },
  {
    // Le répertoire des élèves, porte d'entrée commune à tous les services.
    title: "Scolarité",
    links: [
      { to: "/eleves", label: "Élèves", icon: "groups" },
      { to: "/effectifs", label: "Tableau des effectifs", icon: "table_chart" },
      { to: "/pyramide-ages", label: "Pyramide des âges", icon: "bar_chart" },
      { to: "/certificats-scolarite", label: "Certificat de scolarité", icon: "workspace_premium" },
      { to: "/transferts", label: "Transferts", icon: "move_up" },
      { to: "/profils-eleves", label: "Inclusion et profils", icon: "accessible" },
      { to: "/matricules-nationaux", label: "Matricules nationaux", icon: "badge" },
    ],
  },
  {
    // Photos des élèves et production des cartes d'identité scolaire. Même
    // convention de visibilité que la Scolarité : l'API garde l'écriture
    // (backoffice + scolarité).
    title: "Photos & carte scolaire",
    links: [
      { to: "/photos", label: "Photos des élèves", icon: "photo_camera" },
      { to: "/cartes-scolaires", label: "Cartes scolaires", icon: "badge" },
      { to: "/candidats-libres", label: "Candidats libres", icon: "person_add" },
    ],
  },
  {
    // Censorat (Art. 36) : règlements pédagogiques, emplois du temps, contrôle
    // des connaissances. On y rattache le personnel enseignant, que le censeur
    // encadre.
    title: "Censorat — Pédagogie",
    links: [
      { to: "/emplois", label: "Emplois du temps", icon: "calendar_month", visible: aPedagogie },
      { to: "/cahier-texte", label: "Cahier de texte", icon: "edit_note", visible: aPedagogie },
      { to: "/fiche-progression", label: "Fiche de progression", icon: "trending_up", visible: aPedagogie },
      { to: "/stats-pedagogie", label: "Statistiques pédagogiques", icon: "insights", visible: aPedagogie },
      { to: "/stats-resultats", label: "Statistiques des résultats", icon: "leaderboard", visible: aPedagogie },
      { to: "/stats-palmares", label: "Palmarès des élèves", icon: "emoji_events", visible: aPedagogie },
      { to: "/attributions", label: "Attribution des enseignements", icon: "assignment_ind", visible: aPedagogie },
      { to: "/notes", label: "Saisie des notes", icon: "grading", visible: aPedagogie },
      { to: "/conseil", label: "Conseil de classe", icon: "gavel", visible: aPedagogie },
      { to: "/personnel", label: "Personnel enseignant", icon: "badge", visible: aPedagogie },
    ],
  },
  {
    // Surveillance générale (Art. 37) : maintien de l'ordre et de la discipline.
    // L'assiduité des élèves (appel, absences) comme celle du personnel
    // (validation des présences, bilans) relèvent de ce service.
    title: "Surveillance générale — Vie scolaire",
    links: [
      { to: "/surveillance", label: "Tableau de bord vie scolaire", icon: "monitoring", visible: aDiscipline },
      { to: "/appel", label: "Appel du jour", icon: "fact_check", visible: aDiscipline },
      { to: "/absences", label: "Absences des élèves", icon: "person_off", visible: aDiscipline },
      { to: "/signalements", label: "Signalements", icon: "flag", visible: aDiscipline },
      { to: "/alertes", label: "Alertes d’absences", icon: "notifications", visible: aDiscipline },
      { to: "/validation", label: "Validation des présences", icon: "how_to_reg", visible: aSuiviPersonnel },
      { to: "/assiduite-personnel", label: "Assiduité du personnel", icon: "leaderboard", visible: aSuiviPersonnel },
    ],
  },
  {
    // Appareils de pointage et points d'accès (bornes, firmwares) : accès
    // technique « Conception ».
    title: "Appareils et points d’accès",
    links: [
      { to: "/appareils", label: "Appareils & points d’accès", icon: "qr_code_scanner", visible: aAccesTechnique },
      { to: "/moniteur-bornes", label: "Moniteur des bornes", icon: "sensors", visible: aAccesTechnique },
      { to: "/firmwares", label: "Mises à jour firmware", icon: "memory", visible: aAccesTechnique },
    ],
  },
  {
    // Direction (Art. 33-34) : la gouvernance de l'établissement — structure
    // pédagogique, référentiels et réglages. Accréditations, utilisateurs,
    // sanctions, jours fériés et journal d'audit sont des onglets de
    // Configuration. Réservé à l'accès total : un rôle à périmètre restreint
    // fait de la scolarité ou du suivi, pas du paramétrage de l'établissement.
    title: "Direction",
    links: [
      { to: "/structure", label: "Structure", icon: "account_tree", visible: aAccesTotal },
      { to: "/classes", label: "Classes", icon: "meeting_room", visible: aAccesTotal },
      { to: "/disciplines", label: "Disciplines", icon: "menu_book", visible: aAccesTotal },
      { to: "/referentiel", label: "Référentiel APC", icon: "school", visible: aAccesTotal },
      { to: "/configuration", label: "Configuration", icon: "settings", visible: aAccesTotal },
    ],
  },
];

const TOUS_LES_LIENS = NAV_SECTIONS.flatMap((section) => section.links);

/**
 * Libellé de l'écran courant, pour l'en-tête mobile. On prend la
 * correspondance la plus longue : sans ça « / » gagnerait sur « /personnel »,
 * et la barre afficherait « Tableau de bord » partout.
 */
function lienCourant(pathname) {
  const correspondances = TOUS_LES_LIENS.filter((lien) =>
    lien.end ? pathname === lien.to : pathname.startsWith(lien.to),
  );

  if (correspondances.length === 0) return null;

  return correspondances.reduce((a, b) => (b.to.length > a.to.length ? b : a));
}

const libelleCourant = (pathname) => lienCourant(pathname)?.label ?? null;

/**
 * Rubriques repliées du menu, mémorisées d'une session à l'autre. On retient
 * les repliées, pas les ouvertes : une rubrique ajoutée plus tard s'affiche.
 */
const CLE_REPLIEES = "nav:rubriques-repliees";

function lireRepliees() {
  try {
    const titres = JSON.parse(localStorage.getItem(CLE_REPLIEES) ?? "[]");
    return new Set(Array.isArray(titres) ? titres : []);
  } catch {
    return new Set();
  }
}

function Icone({ nom, className = "" }) {
  return (
    <span
      aria-hidden="true"
      className={`material-symbols-rounded text-[20px] ${className}`}
    >
      {nom}
    </span>
  );
}

function SidebarContent({ onNavigate, reduit = false, onToggleReduit }) {
  const { user, logout } = useAuth();
  const { code, branding, changerEtablissement } = useTenant();
  const [recherche, setRecherche] = useState("");
  const [copie, setCopie] = useState(false);
  const [repliees, setRepliees] = useState(lireRepliees);
  const idMenu = useId();
  const { pathname } = useLocation();
  const courant = lienCourant(pathname);
  const rubriqueCourante = NAV_SECTIONS.find((section) => section.links.includes(courant))?.title;

  useEffect(() => {
    try {
      localStorage.setItem(CLE_REPLIEES, JSON.stringify([...repliees]));
    } catch {
      // stockage indisponible : le pli reste le temps de la session
    }
  }, [repliees]);

  // Arriver sur un écran (recherche, lien d'une page) déplie sa rubrique, pour
  // qu'on voie où l'on est ; on peut ensuite la replier.
  useEffect(() => {
    setRepliees((avant) => {
      if (!avant.has(rubriqueCourante)) return avant;
      const suivant = new Set(avant);
      suivant.delete(rubriqueCourante);
      return suivant;
    });
  }, [pathname, rubriqueCourante]);

  function basculerRubrique(titre) {
    setRepliees((avant) => {
      const suivant = new Set(avant);
      if (!suivant.delete(titre)) suivant.add(titre);
      return suivant;
    });
  }

  // Sections visibles pour ce rôle (une section dont tous les liens sont
  // masqués disparaît, titre compris).
  const sections = useMemo(
    () =>
      NAV_SECTIONS.map((section) => ({
        ...section,
        liens: section.links.filter((link) => !link.visible || link.visible(user)),
      })).filter((section) => section.liens.length > 0),
    [user],
  );

  // Recherche : liens filtrés à plat, toutes sections confondues ; null tant
  // que le champ est vide (on garde alors les sections).
  const terme = recherche.trim().toLowerCase();
  const tousLiens = sections.flatMap((section) => section.liens);
  const resultats = terme ? tousLiens.filter((link) => link.label.toLowerCase().includes(terme)) : null;

  function copierCode() {
    if (!code) return;
    try {
      navigator.clipboard?.writeText(code);
      setCopie(true);
      setTimeout(() => setCopie(false), 1500);
    } catch {
      // presse-papier indisponible : on ne bloque pas
    }
  }

  // Un lien de navigation (icône + libellé), partagé par les sections, la
  // recherche et le rail réduit. En mode réduit, le libellé passe en infobulle.
  const rendreLien = (link, { montrerLibelle = true } = {}) => (
    <li key={link.to}>
      <NavLink
        to={link.to}
        end={link.end}
        onClick={() => {
          setRecherche("");
          onNavigate?.();
        }}
        title={montrerLibelle ? undefined : link.label}
        className={({ isActive }) =>
          `group relative flex items-center gap-3 rounded-lg py-2 text-sm transition ${
            montrerLibelle ? "pr-2.5 pl-3" : "justify-center px-0"
          } ${
            isActive
              ? "bg-brand-50 font-semibold text-brand-800"
              : "font-medium text-ink-600 hover:bg-ink-50 hover:text-ink-900"
          }`
        }
      >
        {({ isActive }) => (
          <>
            <span
              aria-hidden="true"
              className={`absolute top-1/2 left-0 h-5 w-[3px] -translate-y-1/2 rounded-r-full bg-brand-600 transition-opacity ${
                isActive ? "opacity-100" : "opacity-0"
              }`}
            />
            <Icone
              nom={link.icon}
              className={isActive ? "text-brand-700" : "text-ink-400 transition group-hover:text-ink-600"}
            />
            {montrerLibelle && <span className="min-w-0 flex-1 truncate">{link.label}</span>}
          </>
        )}
      </NavLink>
    </li>
  );

  return (
    <div className="flex h-full flex-col overflow-hidden bg-white text-ink-900">
      {/*
        Bloc établissement : logo, nom et code (copiable), toujours visibles —
        rien d'autre ne distingue la session d'un lycée de celle d'un autre.
      */}
      <div className={`flex items-center border-b border-ink-100 py-4 ${reduit ? "flex-col gap-2 px-2" : "gap-3 px-4"}`}>
        <img
          src={branding?.logo_url || "/logo.png?v=ax1"}
          alt=""
          className="h-10 w-10 shrink-0 rounded-xl border border-ink-100 bg-white object-contain p-1"
        />
        {!reduit && (
          <div className="min-w-0 flex-1">
            <button
              type="button"
              onClick={changerEtablissement}
              title="Changer d’établissement"
              className="group flex min-w-0 items-center gap-1 text-left"
            >
              <span className="truncate text-base font-bold text-ink-900">
                {branding?.nom_court || branding?.nom || "Auditron"}
              </span>
              <Icone nom="swap_horiz" className="text-[15px] text-ink-300 transition group-hover:text-brand-600" />
            </button>
            {code && (
              <button
                type="button"
                onClick={copierCode}
                title="Copier le code établissement"
                className="mt-0.5 inline-flex items-center gap-1 rounded text-xs font-medium text-ink-400 transition hover:text-brand-700"
              >
                <span className="truncate font-mono">{code}</span>
                <Icone nom={copie ? "check" : "content_copy"} className="text-[13px]" />
              </button>
            )}
          </div>
        )}
        {onToggleReduit && (
          <button
            type="button"
            onClick={onToggleReduit}
            title={reduit ? "Déployer le menu" : "Réduire le menu"}
            aria-label={reduit ? "Déployer le menu" : "Réduire le menu"}
            className="hidden shrink-0 rounded-lg p-1.5 text-ink-400 transition hover:bg-ink-50 hover:text-ink-700 md:block"
          >
            <Icone nom={reduit ? "chevron_right" : "chevron_left"} className="text-[20px]" />
          </button>
        )}
      </div>

      {!reduit && (
        <div className="px-3 pt-3">
          <div className="relative">
            <Icone
              nom="search"
              className="pointer-events-none absolute top-1/2 left-2.5 -translate-y-1/2 text-[18px] text-ink-300"
            />
            <input
              type="search"
              value={recherche}
              onChange={(e) => setRecherche(e.target.value)}
              placeholder="Rechercher un écran…"
              aria-label="Rechercher un écran"
              className="w-full rounded-lg border border-ink-100 bg-ink-50 py-2 pr-2.5 pl-8 text-sm text-ink-900 placeholder:text-ink-300 focus:border-brand-300 focus:bg-white focus:outline-none"
            />
          </div>
        </div>
      )}

      <nav
        aria-label="Navigation principale"
        className="sidebar-scroll flex-1 overflow-y-auto px-3 py-4"
      >
        {reduit ? (
          // Rail réduit : toutes les icônes à plat, libellé en infobulle.
          <ul className="space-y-0.5">{tousLiens.map((link) => rendreLien(link, { montrerLibelle: false }))}</ul>
        ) : resultats ? (
          resultats.length === 0 ? (
            <p className="px-2.5 py-3 text-sm text-ink-400">Aucun écran pour « {recherche.trim()} ».</p>
          ) : (
            <ul className="space-y-0.5">{resultats.map((link) => rendreLien(link))}</ul>
          )
        ) : (
          sections.map((section, i) => {
            const ouverte = !repliees.has(section.title);
            const idListe = `${idMenu}-${i}`;
            return (
              <div key={section.title} className={ouverte ? "mb-3" : "mb-1"}>
                <button
                  type="button"
                  onClick={() => basculerRubrique(section.title)}
                  aria-expanded={ouverte}
                  aria-controls={idListe}
                  className={`flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-[11px] font-bold uppercase tracking-wider transition hover:bg-ink-50 hover:text-ink-700 ${
                    !ouverte && section.title === rubriqueCourante ? "text-brand-700" : "text-ink-400"
                  }`}
                >
                  <span className="min-w-0 flex-1">{section.title}</span>
                  <Icone
                    nom="expand_more"
                    className={`shrink-0 text-[18px] transition-transform ${ouverte ? "" : "-rotate-90"}`}
                  />
                </button>
                <ul id={idListe} hidden={!ouverte} className="space-y-0.5">
                  {section.liens.map((link) => rendreLien(link))}
                </ul>
              </div>
            );
          })
        )}
      </nav>

      <div className={`border-t border-ink-100 py-3 ${reduit ? "px-2" : "px-3"}`}>
        {reduit ? (
          <div className="flex flex-col items-center gap-2">
            <div
              className="flex h-9 w-9 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-white"
              title={user?.name}
            >
              {user?.name?.[0]?.toUpperCase() ?? "?"}
            </div>
            <button
              onClick={logout}
              title="Déconnexion"
              aria-label="Déconnexion"
              className="rounded-lg p-2 text-ink-500 transition hover:bg-ink-50 hover:text-ink-900"
            >
              <Icone nom="logout" className="text-[18px]" />
            </button>
          </div>
        ) : (
          <div className="flex items-center gap-2.5 rounded-xl p-2 hover:bg-ink-50">
            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-white">
              {user?.name?.[0]?.toUpperCase() ?? "?"}
            </div>
            <div className="min-w-0 flex-1">
              <div className="truncate text-sm font-semibold text-ink-900">{user?.name}</div>
              <div className="truncate text-xs text-ink-400" title={user?.accreditation?.label}>
                {user?.accreditation?.label ?? "Aucune accréditation"}
              </div>
            </div>
            <button
              onClick={logout}
              title="Déconnexion"
              aria-label="Déconnexion"
              className="shrink-0 rounded-lg p-2 text-ink-400 transition hover:bg-white hover:text-brand-700"
            >
              <Icone nom="logout" className="text-[18px]" />
            </button>
          </div>
        )}
      </div>
    </div>
  );
}

/**
 * Recherche d'écrans dans la topbar : même filtrage que la sidebar (libellés
 * des liens visibles pour ce rôle), avec un menu déroulant de résultats et la
 * navigation au clavier (↑/↓/Entrée/Échap). Un raccourci vers n'importe quel
 * écran sans ouvrir le menu latéral.
 */
function RechercheEcrans({ user }) {
  const navigate = useNavigate();
  const [q, setQ] = useState("");
  const [ouvert, setOuvert] = useState(false);
  const [surbrillance, setSurbrillance] = useState(0);
  const conteneurRef = useRef(null);

  const liens = useMemo(
    () => NAV_SECTIONS.flatMap((section) => section.links).filter((link) => !link.visible || link.visible(user)),
    [user],
  );
  const terme = q.trim().toLowerCase();
  const resultats = terme ? liens.filter((link) => link.label.toLowerCase().includes(terme)).slice(0, 8) : [];

  useEffect(() => {
    function auClic(event) {
      if (conteneurRef.current && !conteneurRef.current.contains(event.target)) setOuvert(false);
    }
    document.addEventListener("mousedown", auClic);
    return () => document.removeEventListener("mousedown", auClic);
  }, []);

  function aller(link) {
    if (!link) return;
    navigate(link.to);
    setQ("");
    setOuvert(false);
  }

  function auClavier(event) {
    if (event.key === "ArrowDown") {
      event.preventDefault();
      setSurbrillance((i) => Math.min(i + 1, resultats.length - 1));
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      setSurbrillance((i) => Math.max(i - 1, 0));
    } else if (event.key === "Enter") {
      event.preventDefault();
      aller(resultats[surbrillance]);
    } else if (event.key === "Escape") {
      setQ("");
      setOuvert(false);
    }
  }

  return (
    <div ref={conteneurRef} className="relative min-w-0 flex-1 max-w-sm">
      <Icone
        nom="search"
        className="pointer-events-none absolute top-1/2 left-2.5 -translate-y-1/2 text-[18px] text-ink-300"
      />
      <input
        type="search"
        value={q}
        onChange={(e) => {
          setQ(e.target.value);
          setOuvert(true);
          setSurbrillance(0);
        }}
        onFocus={() => setOuvert(true)}
        onKeyDown={auClavier}
        placeholder="Rechercher un écran…"
        aria-label="Rechercher un écran"
        className="w-full rounded-lg border border-ink-100 bg-ink-50 py-2 pr-2.5 pl-8 text-sm text-ink-900 placeholder:text-ink-300 focus:border-brand-300 focus:bg-white focus:outline-none"
      />
      {ouvert && terme && (
        <ul className="absolute inset-x-0 top-full z-30 mt-1 max-h-80 overflow-y-auto rounded-xl border border-ink-100 bg-white py-1 shadow-lg">
          {resultats.length === 0 ? (
            <li className="px-3 py-2 text-sm text-ink-400">Aucun écran pour « {q.trim()} ».</li>
          ) : (
            resultats.map((link, i) => (
              <li key={link.to}>
                <button
                  type="button"
                  onMouseEnter={() => setSurbrillance(i)}
                  onClick={() => aller(link)}
                  className={`flex w-full items-center gap-2.5 px-3 py-2 text-left text-sm ${
                    i === surbrillance ? "bg-brand-50 text-brand-800" : "text-ink-700 hover:bg-ink-50"
                  }`}
                >
                  <Icone nom={link.icon} className="text-[18px] text-ink-400" />
                  <span className="truncate">{link.label}</span>
                </button>
              </li>
            ))
          )}
        </ul>
      )}
    </div>
  );
}

export default function AppLayout() {
  const [mobileOpen, setMobileOpen] = useState(false);
  // Sidebar réduite (desktop) : mémorisée d'une session à l'autre.
  const [reduit, setReduit] = useState(() => {
    try {
      return localStorage.getItem("nav:reduit") === "1";
    } catch {
      return false;
    }
  });

  function basculerReduit() {
    setReduit((actuel) => {
      const suivant = !actuel;
      try {
        localStorage.setItem("nav:reduit", suivant ? "1" : "0");
      } catch {
        // stockage indisponible : le pli reste le temps de la session
      }
      return suivant;
    });
  }

  const { user } = useAuth();
  const location = useLocation();
  const titreCourant = useMemo(
    () => libelleCourant(location.pathname),
    [location.pathname],
  );

  // Referme le tiroir mobile à chaque changement de route (navigation via NavLink
  // le fait déjà via onNavigate, mais aussi le retour navigateur/deep-link).
  useEffect(() => setMobileOpen(false), [location.pathname]);

  // Échap referme le tiroir, et on bloque le défilement de la page derrière
  // lui : sans ça, un glissement sur l'overlay fait défiler le contenu masqué.
  useEffect(() => {
    if (!mobileOpen) return;

    function onKeyDown(event) {
      if (event.key === "Escape") setMobileOpen(false);
    }

    const overflowInitial = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    document.addEventListener("keydown", onKeyDown);

    return () => {
      document.body.style.overflow = overflowInitial;
      document.removeEventListener("keydown", onKeyDown);
    };
  }, [mobileOpen]);

  return (
    <div className="min-h-screen md:flex">
      {/* Accès direct au contenu : la sidebar compte une vingtaine de liens à
          traverser avant d'atteindre la page au clavier. */}
      <a
        href="#contenu-principal"
        className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-xl focus:bg-brand-900 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white"
      >
        Aller au contenu
      </a>

      <header className="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-brand-200/70 bg-white/85 px-4 py-2.5 backdrop-blur-md md:hidden">
        <div className="flex min-w-0 items-center gap-2.5">
          <img
            src="/logo.png?v=ax1"
            alt=""
            className="h-8 w-8 shrink-0 rounded-lg object-cover"
          />
          <div className="min-w-0">
            <div className="truncate text-sm font-extrabold tracking-tight text-brand-900">
              Auditron
            </div>
            {/* Sur mobile la sidebar est masquée : sans ce rappel, rien
                n'indique sur quel écran on se trouve. */}
            {titreCourant && (
              <div className="truncate text-xs text-ink-500">
                {titreCourant}
              </div>
            )}
          </div>
        </div>
        <div className="flex shrink-0 items-center gap-0.5">
          <CentreTaches />
          <NavLink
            to="/configuration"
            title="Paramètres"
            aria-label="Paramètres"
            className="rounded-xl p-2 text-ink-600 transition hover:bg-brand-100 hover:text-brand-800"
          >
            <Icone nom="settings" className="text-[22px]" />
          </NavLink>
          <NavLink
            to="/profil"
            title="Mon profil"
            aria-label="Mon profil"
            className="rounded-xl p-1 transition hover:bg-brand-100"
          >
            <span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-white">
              {user?.name?.[0]?.toUpperCase() ?? "?"}
            </span>
          </NavLink>
          <button
            onClick={() => setMobileOpen(true)}
            aria-label="Ouvrir le menu"
            aria-expanded={mobileOpen}
            className="rounded-xl p-2 text-ink-700 transition hover:bg-brand-100"
          >
            <Icone nom="menu" className="text-[24px]" />
          </button>
        </div>
      </header>

      <aside
        className={`hidden shrink-0 border-r border-ink-100 transition-[width] duration-200 md:block ${
          reduit ? "w-[4.75rem]" : "w-72"
        }`}
      >
        <div className="sticky top-0 h-screen">
          <SidebarContent reduit={reduit} onToggleReduit={basculerReduit} />
        </div>
      </aside>

      {mobileOpen && (
        <div className="fixed inset-0 z-40 md:hidden">
          <div
            className="animate-fade-in absolute inset-0 bg-brand-950/40 backdrop-blur-sm"
            onClick={() => setMobileOpen(false)}
          />
          <div
            role="dialog"
            aria-modal="true"
            aria-label="Navigation principale"
            className="animate-drawer-in absolute inset-y-0 left-0 w-72 max-w-[85vw] shadow-2xl"
          >
            <button
              onClick={() => setMobileOpen(false)}
              aria-label="Fermer le menu"
              className="absolute top-3 right-3 z-20 rounded-xl p-2 text-brand-100 transition hover:bg-white/10 hover:text-white"
            >
              <Icone nom="close" className="text-[22px]" />
            </button>
            <SidebarContent onNavigate={() => setMobileOpen(false)} />
          </div>
        </div>
      )}

      <div className="flex min-w-0 flex-1 flex-col">
        {/* Topbar desktop : rappel de l'écran courant à gauche, accès rapides
            au profil et aux paramètres à droite. Masquée sur mobile, où le
            header dédié porte déjà ces accès. Collante car posée hors du
            `main` (qui est `overflow-hidden` et briserait le `sticky`). */}
        <div className="sticky top-0 z-20 hidden items-center gap-3 border-b border-ink-100 bg-white/85 px-6 py-3 backdrop-blur-md md:flex lg:px-8">
          <h1 className="hidden shrink-0 max-w-[14rem] truncate text-base font-bold text-ink-900 lg:block">
            {titreCourant ?? "Auditron"}
          </h1>
          <RechercheEcrans user={user} />
          <div className="ml-auto flex shrink-0 items-center gap-1.5">
            <CentreTaches />
            <NavLink
              to="/configuration"
              title="Paramètres"
              aria-label="Paramètres"
              className={({ isActive }) =>
                `rounded-xl p-2 transition hover:bg-brand-50 hover:text-brand-700 ${
                  isActive ? "bg-brand-50 text-brand-700" : "text-ink-500"
                }`
              }
            >
              <Icone nom="settings" className="text-[22px]" />
            </NavLink>
            <NavLink
              to="/profil"
              title="Mon profil"
              className={({ isActive }) =>
                `flex items-center gap-2 rounded-xl py-1 pr-3 pl-1 transition hover:bg-brand-50 ${
                  isActive ? "bg-brand-50" : ""
                }`
              }
            >
              <span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-white">
                {user?.name?.[0]?.toUpperCase() ?? "?"}
              </span>
              <span className="hidden max-w-[12rem] truncate text-sm font-semibold text-ink-800 lg:inline">
                {user?.name ?? "Mon profil"}
              </span>
            </NavLink>
          </div>
        </div>

        <main
          id="contenu-principal"
          className="relative min-w-0 flex-1 overflow-hidden p-4 sm:p-6 lg:p-8"
        >
          <div className="mx-auto max-w-7xl">
            <Outlet />
          </div>
        </main>
      </div>

      {/* Modale de progression de la tâche active (exports…), au-dessus de tout. */}
      <ProgressModale />
      <Assistant />
    </div>
  );
}
