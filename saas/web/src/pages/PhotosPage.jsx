import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import ElevePhotoButton from '../components/ElevePhotoButton'
import ImportPhotosLot from '../components/ImportPhotosLot'
import TableScroll from '../components/TableScroll'
import { useTaches } from '../context/TachesContext'
import fetchAllPages from '../lib/fetchAllPages'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import { genererCartesPdf, carteDepuisEleve } from '../lib/exports/cartes'

/**
 * Photos des élèves (§photos & carte scolaire). Vue d'entrée : une classe à
 * choisir ; une fois ouverte, le trombinoscope de la classe où chaque vignette
 * (ElevePhotoButton) prend / remplace / retire la photo. L'import groupé
 * (ImportPhotosLot) rapproche un lot de fichiers des élèves par leur nom, et un
 * raccourci génère les cartes de la classe.
 */
export default function PhotosPage() {
  const { classeId } = useParams()
  const navigate = useNavigate()
  const { lancerTache } = useTaches()
  const [classes, setClasses] = useState([])
  const [recherche, setRecherche] = useState('')
  const [eleves, setEleves] = useState(null)
  const [chargement, setChargement] = useState(false)
  const [refreshKey, setRefreshKey] = useState(0)

  useEffect(() => {
    fetchAllPages('/classes').then(setClasses).catch(() => setClasses([]))
  }, [])

  useEffect(() => {
    if (!classeId) {
      setEleves(null)
      return
    }
    setChargement(true)
    fetchAllPages(`/eleves?classe_id=${encodeURIComponent(classeId)}`)
      .then(setEleves)
      .catch(() => setEleves([]))
      .finally(() => setChargement(false))
  }, [classeId, refreshKey])

  const classe = classes.find((c) => String(c.id) === String(classeId))

  const classesFiltrees = useMemo(() => {
    const q = recherche.trim().toLowerCase()
    if (!q) return classes
    return classes.filter((c) => `${c.code} ${c.nom} ${c.niveau ?? ''}`.toLowerCase().includes(q))
  }, [classes, recherche])

  const avecPhoto = (eleves ?? []).filter((e) => e.photo_url).length

  async function genererCartes() {
    if (!eleves || eleves.length === 0) return
    await lancerTache({
      titre: 'Cartes scolaires',
      sousTitre: classe?.nom || classe?.code || '',
      executer: async (maj) => {
        const blob = await genererCartesPdf(eleves.map(carteDepuisEleve), {}, maj)
        telechargerBlob(blob, `cartes-${nomFichierSafe(classe?.code || 'classe')}.pdf`)
      },
    })
  }

  // ---- Vue d'entrée : choix de la classe -------------------------------
  if (!classeId) {
    return (
      <div>
        <h1 className="page-title mb-1">Photos des élèves</h1>
        <p className="page-subtitle mb-4">Choisissez une classe pour gérer ses photos.</p>

        <div className="relative mb-4 w-full sm:w-80">
          <span aria-hidden="true" className="material-symbols-rounded absolute top-1/2 left-3 -translate-y-1/2 text-[18px] text-ink-300">search</span>
          <input
            type="search"
            value={recherche}
            onChange={(e) => setRecherche(e.target.value)}
            placeholder="Rechercher une classe…"
            aria-label="Rechercher une classe"
            className="field w-full py-2 pl-9"
          />
        </div>

        {classesFiltrees.length === 0 ? (
          <p className="py-8 text-center text-sm text-ink-500">Aucune classe.</p>
        ) : (
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            {classesFiltrees.map((c) => (
              <button
                key={c.id}
                type="button"
                onClick={() => navigate(`/photos/classe/${c.id}`)}
                className="card-interactive flex flex-col items-start gap-1 p-4 text-left"
              >
                <span className="material-symbols-rounded text-brand-600">groups</span>
                <span className="font-bold text-ink-900">{c.code}</span>
                <span className="text-sm text-ink-500">{c.nom}{c.niveau ? ` · ${c.niveau}` : ''}</span>
              </button>
            ))}
          </div>
        )}
      </div>
    )
  }

  // ---- Trombinoscope d'une classe --------------------------------------
  return (
    <div>
      <button type="button" onClick={() => navigate('/photos')} className="btn-ghost mb-3 text-sm text-ink-500">
        <span aria-hidden="true" className="material-symbols-rounded text-[18px]">arrow_back</span>
        Toutes les classes
      </button>

      <h1 className="page-title mb-1">Photos — {classe ? (classe.nom || classe.code) : '…'}</h1>
      <p className="page-subtitle mb-4">
        {(eleves ?? []).length} élève(s) · <strong className="text-ink-900">{avecPhoto}</strong> avec photo
      </p>

      <div className="card mb-4 space-y-3 p-4">
        <ImportPhotosLot
          sujets={eleves ?? []}
          classe={classe}
          uploadUrlFor={(s) => `/eleves/${s.id}/photo`}
          onTermine={() => setRefreshKey((k) => k + 1)}
          disabled={chargement || !classe}
        />
        <div>
          <button type="button" className="btn-primary" onClick={genererCartes} disabled={!eleves || eleves.length === 0}>
            <span aria-hidden="true" className="material-symbols-rounded text-[18px]">badge</span>
            Générer les cartes de cette classe
          </button>
        </div>
      </div>

      {chargement ? (
        <p className="py-10 text-center text-sm text-ink-400">Chargement des élèves…</p>
      ) : (eleves ?? []).length === 0 ? (
        <p className="py-10 text-center text-sm text-ink-500">Aucun élève dans cette classe.</p>
      ) : (
        <TableScroll className="card p-4">
          <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6">
            {eleves.map((e) => (
              <li key={e.id} className="flex flex-col items-center gap-2 text-center">
                <ElevePhotoButton eleve={e} />
                <span className="text-xs leading-tight text-ink-700">{e.nom_complet}</span>
              </li>
            ))}
          </ul>
        </TableScroll>
      )}
    </div>
  )
}
