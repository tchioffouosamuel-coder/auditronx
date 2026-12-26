import { useEffect, useMemo, useState } from "react";
import { NavLink, Outlet, useLocation } from "react-router-dom";
import { useAuth } from "../context/AuthContext";
import { useTenant } from "../context/TenantContext";

/**
 * Le journal d'audit sert à contrôler les rôles restreints : l'API le réserve
 * aux accréditations à accès total qui ne sont pas elles-mêmes bridées
 * (surveillance générale). On masque le lien dans les mêmes conditions, pour
 * ne pas proposer une page qui répondrait 403.
 */
function aAccesTotal(user) {
  const accreditation = user?.accreditation;

  if (!accreditation) return true;

  return accreditation.groupe === "*" && !accreditation.exclut_administration;
}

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
      { to: "/attributions", label: "Attribution des modules", icon: "assignment_ind", visible: aPedagogie },
      { to: "/notes", label: "Saisie des notes", icon: "grading", visible: aPedagogie },
      { to: "/notes-classiques", label: "Notes (système classique)", icon: "grade", visible: aPedagogie },
      { to: "/conseil", label: "Conseil de classe", icon: "gavel", visible: aPedagogie },
      { to: "/conseil-classique", label: "Conseil (système classique)", icon: "gavel", visible: aPedagogie },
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
    // pédagogique, référentiels, personnels & accès, réglages et journal
    // d'audit. Réservé à l'accès total : un rôle à périmètre restreint fait de
    // la scolarité ou du suivi, pas du paramétrage de l'établissement.
    title: "Direction",
    links: [
      { to: "/structure", label: "Structure", icon: "account_tree", visible: aAccesTotal },
      { to: "/classes", label: "Classes", icon: "meeting_room", visible: aAccesTotal },
      { to: "/disciplines", label: "Disciplines", icon: "menu_book", visible: aAccesTotal },
      { to: "/referentiel", label: "Référentiel APC", icon: "school", visible: aAccesTotal },
      { to: "/accreditations", label: "Accréditations", icon: "key", visible: aAccesTotal },
      { to: "/utilisateurs", label: "Utilisateurs", icon: "manage_accounts", visible: aAccesTotal },
      { to: "/sanctions", label: "Sanctions par absences", icon: "report", visible: aAccesTotal },
      { to: "/feries", label: "Jours fériés", icon: "event_busy", visible: aAccesTotal },
      { to: "/journal-audit", label: "Journal d’audit", icon: "history", visible: aAccesTotal },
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
function libelleCourant(pathname) {
  const correspondances = TOUS_LES_LIENS.filter((lien) =>
    lien.end ? pathname === lien.to : pathname.startsWith(lien.to),
  );

  if (correspondances.length === 0) return null;

  return correspondances.reduce((a, b) => (b.to.length > a.to.length ? b : a))
    .label;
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
  const location = useLocation();
  const [recherche, setRecherche] = useState("");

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

  // Section contenant la route courante : c'est elle qu'on déplie.
  const sectionActive = useMemo(() => {
    const trouvee = sections.find((section) =>
      section.liens.some((link) =>
        link.end ? location.pathname === link.to : location.pathname.startsWith(link.to),
      ),
    );
    return trouvee?.title ?? sections[0]?.title ?? null;
  }, [sections, location.pathname]);

  // Accordéon : une seule section ouverte à la fois. Celle de la page courante
  // s'ouvre d'elle-même à chaque navigation ; l'utilisateur peut en ouvrir une
  // autre à la main entre-temps.
  const [ouverte, setOuverte] = useState(sectionActive);
  useEffect(() => setOuverte(sectionActive), [sectionActive]);

  // Recherche : liens filtrés à plat, toutes sections confondues ; null tant
  // que le champ est vide (on garde alors l'accordéon).
  const terme = recherche.trim().toLowerCase();
  const tousLiens = sections.flatMap((section) => section.liens);
  const resultats = terme ? tousLiens.filter((link) => link.label.toLowerCase().includes(terme)) : null;

  // Un lien de navigation (icône + libellé), partagé par l'accordéon, la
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
          `group relative flex items-center gap-2.5 rounded-xl py-2 text-sm font-medium transition ${
            montrerLibelle ? "pr-2.5 pl-3" : "justify-center px-0"
          } ${
            isActive
              ? "bg-white/15 text-white shadow-sm"
              : "text-brand-100 hover:bg-white/10 hover:text-white"
          }`
        }
      >
        {({ isActive }) => (
          <>
            <span
              aria-hidden="true"
              className={`absolute top-1/2 left-0 h-5 w-[3px] -translate-y-1/2 rounded-r-full bg-gold-500 transition-opacity ${
                isActive ? "opacity-100" : "opacity-0"
              }`}
            />
            <Icone
              nom={link.icon}
              className={isActive ? "text-gold-300" : "text-brand-300 transition group-hover:text-brand-100"}
            />
            {montrerLibelle && <span className="min-w-0 flex-1 truncate">{link.label}</span>}
          </>
        )}
      </NavLink>
    </li>
  );

  return (
    <div className="relative flex h-full flex-col overflow-hidden bg-gradient-to-b from-brand-950 via-brand-900 to-brand-800 text-brand-50">
      {/* Décor : halos diffus façon "circuit" repris de l'identité visuelle. */}
      <div className="pointer-events-none absolute -top-16 -right-20 h-56 w-56 rounded-full bg-brand-400/20 blur-3xl" />
      <div className="pointer-events-none absolute top-1/3 -left-16 h-48 w-48 rounded-full bg-gold-500/10 blur-3xl" />
      <div className="pointer-events-none absolute -bottom-20 -right-10 h-64 w-64 rounded-full bg-brand-500/15 blur-3xl" />

      {/*
        Un seul portail pour tous les abonnés : l'établissement courant est
        affiché en permanence. Sans ça, rien ne distinguerait visuellement la
        session d'un lycée de celle d'un autre — et une saisie faite dans le
        mauvais établissement ne se voit qu'après coup.
      */}
      <div className={`relative z-10 flex items-center border-b border-white/10 py-4 ${reduit ? "flex-col gap-2 px-2" : "gap-3 px-5"}`}>
        <img
          src={branding?.logo_url || "/logo-inverse.png"}
          alt=""
          className="h-10 w-10 shrink-0 rounded-xl bg-white/10 object-contain p-1 drop-shadow"
        />
        {!reduit && (
          <div className="min-w-0 flex-1">
            <div className="truncate text-base font-bold text-white">
              {branding?.nom_court || branding?.nom || "Auditron"}
            </div>
            <button
              type="button"
              onClick={changerEtablissement}
              title="Changer d’établissement"
              className="group inline-flex items-center gap-1 rounded text-xs text-brand-200 transition hover:text-white"
            >
              <span className="truncate">{code || "Backoffice"}</span>
              <Icone
                nom="swap_horiz"
                className="text-[14px] opacity-60 transition group-hover:opacity-100"
              />
            </button>
          </div>
        )}
        {onToggleReduit && (
          <button
            type="button"
            onClick={onToggleReduit}
            title={reduit ? "Déployer le menu" : "Réduire le menu"}
            aria-label={reduit ? "Déployer le menu" : "Réduire le menu"}
            className="hidden shrink-0 rounded-lg p-1.5 text-brand-200 transition hover:bg-white/10 hover:text-white md:block"
          >
            <Icone nom={reduit ? "chevron_right" : "chevron_left"} className="text-[20px]" />
          </button>
        )}
      </div>

      {!reduit && (
        <div className="relative z-10 px-3 pt-3">
          <div className="relative">
            <Icone
              nom="search"
              className="pointer-events-none absolute top-1/2 left-2.5 -translate-y-1/2 text-[18px] text-brand-300"
            />
            <input
              type="search"
              value={recherche}
              onChange={(e) => setRecherche(e.target.value)}
              placeholder="Rechercher un écran…"
              aria-label="Rechercher un écran"
              className="w-full rounded-xl border border-white/10 bg-white/5 py-2 pr-2.5 pl-8 text-sm text-white placeholder:text-brand-300 focus:border-white/30 focus:bg-white/10 focus:outline-none"
            />
          </div>
        </div>
      )}

      <nav
        aria-label="Navigation principale"
        className="sidebar-scroll relative z-10 flex-1 overflow-y-auto px-3 py-4"
      >
        {reduit ? (
          // Rail réduit : toutes les icônes à plat, libellé en infobulle.
          <ul className="space-y-0.5">{tousLiens.map((link) => rendreLien(link, { montrerLibelle: false }))}</ul>
        ) : resultats ? (
          // Résultats de recherche : liens à plat, toutes sections confondues.
          resultats.length === 0 ? (
            <p className="px-2.5 py-3 text-sm text-brand-300">Aucun écran pour « {recherche.trim()} ».</p>
          ) : (
            <ul className="space-y-0.5">{resultats.map((link) => rendreLien(link))}</ul>
          )
        ) : (
          sections.map((section) => {
            const estOuverte = ouverte === section.title;

            return (
              <div key={section.title} className="mb-1.5">
                <button
                  type="button"
                  onClick={() => setOuverte((actuelle) => (actuelle === section.title ? null : section.title))}
                  aria-expanded={estOuverte}
                  className="flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-[11px] font-bold uppercase tracking-wider text-brand-300/90 transition hover:bg-white/5 hover:text-white"
                >
                  <span className="truncate">{section.title}</span>
                  <Icone
                    nom="expand_more"
                    className={`text-[16px] transition-transform ${estOuverte ? "" : "-rotate-90"}`}
                  />
                </button>
                <ul className={`mt-0.5 space-y-0.5 ${estOuverte ? "" : "hidden"}`}>
                  {section.liens.map((link) => rendreLien(link))}
                </ul>
              </div>
            );
          })
        )}
      </nav>

      <div className={`relative z-10 border-t border-white/10 py-3 ${reduit ? "px-2" : "px-4"}`}>
        {reduit ? (
          <div className="flex flex-col items-center gap-2">
            <div
              className="flex h-9 w-9 items-center justify-center rounded-full bg-gold-500/90 text-sm font-bold text-brand-950"
              title={user?.name}
            >
              {user?.name?.[0]?.toUpperCase() ?? "?"}
            </div>
            <button
              onClick={logout}
              title="Déconnexion"
              aria-label="Déconnexion"
              className="rounded-xl border border-white/15 p-2 text-brand-100 transition hover:border-white/30 hover:bg-white/10 hover:text-white"
            >
              <Icone nom="logout" className="text-[18px]" />
            </button>
          </div>
        ) : (
          <>
            <div className="mb-2 flex items-center gap-2.5">
              <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gold-500/90 text-sm font-bold text-brand-950">
                {user?.name?.[0]?.toUpperCase() ?? "?"}
              </div>
              <div className="min-w-0">
                <div className="truncate text-sm font-semibold text-white">
                  {user?.name}
                </div>
                <div className="truncate text-xs text-brand-200" title={user?.email}>
                  {user?.email}
                </div>
              </div>
            </div>
            <div className="mb-3 inline-flex max-w-full items-center gap-1 rounded-full bg-gold-500/20 px-2 py-0.5 text-xs font-medium text-gold-300">
              <Icone nom="verified_user" className="text-[14px]" />
              <span className="truncate">
                {user?.accreditation?.label ?? "Aucune accréditation"}
              </span>
            </div>
            <button
              onClick={logout}
              className="flex w-full items-center justify-center gap-1.5 rounded-xl border border-white/15 py-2 text-sm font-semibold text-brand-100 transition hover:border-white/30 hover:bg-white/10 hover:text-white"
            >
              <Icone nom="logout" className="text-[18px]" />
              Déconnexion
            </button>
          </>
        )}
      </div>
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
            src="/logo.png"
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
        <button
          onClick={() => setMobileOpen(true)}
          aria-label="Ouvrir le menu"
          aria-expanded={mobileOpen}
          className="shrink-0 rounded-xl p-2 text-ink-700 transition hover:bg-brand-100"
        >
          <Icone nom="menu" className="text-[24px]" />
        </button>
      </header>

      <aside
        className={`hidden shrink-0 border-r border-brand-900/20 transition-[width] duration-200 md:block ${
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

      <main
        id="contenu-principal"
        className="relative min-w-0 flex-1 overflow-hidden p-4 sm:p-6 lg:p-8"
      >
        <img
          src="/logo.png"
          alt=""
          aria-hidden="true"
          className="pointer-events-none absolute top-1/2 left-1/2 h-[32rem] w-[32rem] -translate-x-1/2 -translate-y-1/2 opacity-[0.04] select-none"
        />
        <div className="relative z-10 mx-auto max-w-7xl">
          <Outlet />
        </div>
      </main>
    </div>
  );
}
