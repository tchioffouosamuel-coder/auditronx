import { useSearchParams } from 'react-router-dom'
import AssiduitePage from './AssiduitePage'
import PonctualitePage from './PonctualitePage'
import RetardsPage from './RetardsPage'

/**
 * Assiduité du personnel — un seul écran, trois onglets, qui remplacent les
 * trois entrées de menu d'avant (Retards & bilans, Ponctualité, Assiduité).
 * Chaque onglet rend sa page telle quelle ; l'onglet actif est dans l'URL
 * (`?onglet=`), donc partageable et conservé au rafraîchissement.
 */
const ONGLETS = [
  ['retards', 'Retards & bilans'],
  ['ponctualite', 'Ponctualité'],
  ['assiduite', 'Assiduité'],
]

export default function AssiduitePersonnelPage() {
  const [params, setParams] = useSearchParams()
  const demande = params.get('onglet')
  const onglet = ONGLETS.some(([cle]) => cle === demande) ? demande : 'retards'

  function choisir(cle) {
    setParams(
      (p) => {
        const suivants = new URLSearchParams(p)
        suivants.set('onglet', cle)
        return suivants
      },
      { replace: true },
    )
  }

  return (
    <div>
      <h1 className="page-title mb-4">Bilans &amp; classements</h1>

      <div className="mb-4 inline-flex rounded-xl border border-ink-100 bg-white p-1 text-sm">
        {ONGLETS.map(([cle, libelle]) => (
          <button
            key={cle}
            type="button"
            onClick={() => choisir(cle)}
            className={`rounded-lg px-4 py-1.5 font-medium transition ${
              onglet === cle ? 'bg-brand-700 text-white' : 'text-ink-600 hover:bg-ink-50'
            }`}
          >
            {libelle}
          </button>
        ))}
      </div>

      {onglet === 'retards' && <RetardsPage />}
      {onglet === 'ponctualite' && <PonctualitePage />}
      {onglet === 'assiduite' && <AssiduitePage />}
    </div>
  )
}
