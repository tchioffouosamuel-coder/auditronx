import api from '../api'

/** Garde-fou identique à fetchAllPages : plafonne les allers-retours. */
const MAX_PAGES = 200

/**
 * Récupère toutes les pages d'une ressource paginée en signalant l'avancement
 * (fraction 0→1) au fur et à mesure. `maj(fraction, etape)` est optionnel.
 */
async function pagesAvecProgres(url, params, maj, base = 0, portion = 1) {
  const all = []
  let page = 1
  let lastPage = 1

  do {
    const { data } = await api.get(url, { params: { ...params, page } })
    if (Array.isArray(data)) {
      all.push(...data)
      break
    }
    all.push(...(data.data ?? []))
    lastPage = Number(data.last_page ?? 1)
    maj?.(base + (portion * page) / lastPage)
    page += 1
  } while (page <= lastPage && page <= MAX_PAGES)

  return all
}

/**
 * Liste des classes : les tuiles d'effectifs déjà chargées, filtrées comme à
 * l'écran. Synchrone — rien à aller chercher.
 */
export function collecterClasses({ classes, maj }) {
  maj?.(1, 'Préparation…')
  return { groupes: [{ titre: 'Liste des classes', lignes: classes }] }
}

/** Libellé d'un groupe-classe : le code, et le nom s'il diffère. */
function titreClasse(classe) {
  if (classe.nom && classe.nom !== classe.code) return `${classe.code} — ${classe.nom}`
  return classe.code || classe.nom || 'Classe'
}

/**
 * Élèves regroupés par classe : un groupe par classe (dans l'ordre fourni),
 * chacun rempli d'un appel à /eleves filtré sur la classe. L'avancement suit
 * le nombre de classes traitées.
 */
export async function collecterElevesParClasse({ classes, annee, maj }) {
  const groupes = []
  const total = classes.length || 1

  for (let i = 0; i < classes.length; i++) {
    const classe = classes[i]
    maj?.(i / total, `Classe ${classe.code} (${i + 1}/${classes.length})`)
    const lignes = await pagesAvecProgres(
      '/eleves',
      { classe_id: classe.id, ...(annee ? { annee } : {}) },
      undefined,
    )
    // `code`/`nom` servent au titre bilingue et à la référence du code-barres.
    groupes.push({ titre: titreClasse(classe), code: classe.code, nom: classe.nom, lignes })
  }

  maj?.(1, 'Mise en forme…')
  return { groupes }
}

/**
 * Tous les élèves dans un seul groupe. On pagine /eleves en signalant
 * l'avancement page par page.
 */
export async function collecterTousEleves({ annee, maj }) {
  maj?.(0, 'Récupération des élèves…')
  const lignes = await pagesAvecProgres(
    '/eleves',
    { ...(annee ? { annee } : {}) },
    (f) => maj?.(f * 0.95, 'Récupération des élèves…'),
  )
  maj?.(1, 'Mise en forme…')
  return { groupes: [{ titre: 'Tous les élèves', lignes }] }
}
