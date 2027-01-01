import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import ElevePhotoButton from '../components/ElevePhotoButton'
import ImportPhotosLot from '../components/ImportPhotosLot'
import { useTaches } from '../context/TachesContext'
import api from '../lib/api'
import { notify } from '../lib/swal'
import fetchAllPages from '../lib/fetchAllPages'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import { matchKey } from '../lib/photosImport'
import { genererCartesPdf, carteDepuisEleve } from '../lib/exports/cartes'
import { genererPhotosEtiquetees, genererPlanche4x4 } from '../lib/exports/photosExamen'
import { zipper } from '../lib/exports/generateurs'
import { codeEtablissement } from '../lib/tenant'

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
  const [rechercheEleve, setRechercheEleve] = useState('')
  // Édition inline « classe d'examen » + code d'examen de la classe ouverte.
  const [examEst, setExamEst] = useState(false)
  const [examCode, setExamCode] = useState('')
  const [examBusy, setExamBusy] = useState(false)

  useEffect(() => {
    fetchAllPages('/classes').then(setClasses).catch(() => setClasses([]))
  }, [])

  useEffect(() => setRechercheEleve(''), [classeId])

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

  useEffect(() => {
    setExamEst(!!classe?.est_classe_examen)
    setExamCode(classe?.code_examen ?? '')
  }, [classe?.id, classe?.est_classe_examen, classe?.code_examen])

  async function enregistrerExamen(e) {
    e.preventDefault()
    setExamBusy(true)
    try {
      const { data } = await api.put(`/classes/${classeId}`, {
        est_classe_examen: examEst ? 1 : 0,
        code_examen: examCode,
      })
      setClasses((cs) => cs.map((c) => (String(c.id) === String(classeId)
        ? { ...c, est_classe_examen: data.est_classe_examen, code_examen: data.code_examen }
        : c)))
      notify('Réglage d’examen enregistré pour cette classe.', { icon: 'success' })
    } catch (error) {
      notify(error.response?.data?.message ?? "L'enregistrement a échoué.", { title: 'Échec', icon: 'error' })
    } finally {
      setExamBusy(false)
    }
  }

  const classesFiltrees = useMemo(() => {
    const q = recherche.trim().toLowerCase()
    if (!q) return classes
    return classes.filter((c) => `${c.code} ${c.nom} ${c.niveau ?? ''}`.toLowerCase().includes(q))
  }, [classes, recherche])

  // Chaque mot doit se retrouver, dans n'importe quel ordre, sans accents.
  const elevesFiltres = useMemo(() => {
    const mots = rechercheEleve.split(/\s+/).map(matchKey).filter(Boolean)
    return (eleves ?? []).filter((e) => {
      const texte = matchKey(`${e.nom_complet} ${e.matricule_national ?? ''}`)
      return mots.every((mot) => texte.includes(mot))
    })
  }, [eleves, rechercheEleve])

  const avecPhoto = (eleves ?? []).filter((e) => e.photo_url).length

  const aDesPhotos = (eleves ?? []).some((e) => e.photo_url)
  const base = () => nomFichierSafe(classe?.code || 'classe')
  const ctxExamen = () => ({ classe, codeEtablissement: codeEtablissement() })

  async function genererCartes() {
    if (!eleves || eleves.length === 0) return
    await lancerTache({
      titre: 'Cartes scolaires',
      sousTitre: classe?.nom || classe?.code || '',
      executer: async (maj) => {
        const blob = await genererCartesPdf(eleves.map(carteDepuisEleve), {}, maj)
        telechargerBlob(blob, `cartes-${base()}.pdf`)
      },
    })
  }

  async function genererEtiquetees() {
    await lancerTache({
      titre: 'Photos étiquetées',
      sousTitre: classe?.nom || classe?.code || '',
      executer: async (maj) => {
        const blob = await genererPhotosEtiquetees(eleves, ctxExamen(), maj)
        telechargerBlob(blob, `photos-etiquetees-${base()}.zip`)
      },
    })
  }

  async function genererPlanche() {
    await lancerTache({
      titre: 'Planche 4×4',
      sousTitre: classe?.nom || classe?.code || '',
      executer: async (maj) => {
        const blob = await genererPlanche4x4(eleves, ctxExamen(), maj)
        telechargerBlob(blob, `planche-4x4-${base()}.pdf`)
      },
    })
  }

  async function genererArchive() {
    await lancerTache({
      titre: 'Archive complète',
      sousTitre: classe?.nom || classe?.code || '',
      executer: async (maj) => {
        const cartes = await genererCartesPdf(eleves.map(carteDepuisEleve), {}, (f) => maj(f * 0.3, 'Cartes…'))
        const photos = await genererPhotosEtiquetees(eleves, ctxExamen(), (f) => maj(0.3 + f * 0.4, 'Photos étiquetées…'))
        const planche = await genererPlanche4x4(eleves, ctxExamen(), (f) => maj(0.7 + f * 0.25, 'Planche 4×4…'))
        const zip = await zipper([
          { nom: `cartes-${base()}.pdf`, blob: cartes },
          { nom: `photos-etiquetees-${base()}.zip`, blob: photos },
          { nom: `planche-4x4-${base()}.pdf`, blob: planche },
        ], (f) => maj(0.95 + f * 0.05, 'Archive…'))
        telechargerBlob(zip, `photos-examen-${base()}.zip`)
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
        <div className="flex flex-wrap gap-2">
          <button type="button" className="btn-primary" onClick={genererCartes} disabled={!eleves || eleves.length === 0}>
            <span aria-hidden="true" className="material-symbols-rounded text-[18px]">badge</span>
            Cartes scolaires (PDF)
          </button>
          <button type="button" className="btn-secondary" onClick={genererEtiquetees} disabled={!aDesPhotos}>
            <span aria-hidden="true" className="material-symbols-rounded text-[18px]">photo_library</span>
            Photos étiquetées (ZIP)
          </button>
          <button type="button" className="btn-secondary" onClick={genererPlanche} disabled={!aDesPhotos}>
            <span aria-hidden="true" className="material-symbols-rounded text-[18px]">grid_view</span>
            Planche 4×4 (PDF)
          </button>
          <button type="button" className="btn-secondary" onClick={genererArchive} disabled={!aDesPhotos}>
            <span aria-hidden="true" className="material-symbols-rounded text-[18px]">folder_zip</span>
            Archive complète (ZIP)
          </button>
        </div>
        {classe && (
          <form onSubmit={enregistrerExamen} className="flex flex-wrap items-end gap-3 border-t border-ink-100 pt-3">
            <label className="flex items-center gap-2 text-sm text-ink-700">
              <input type="checkbox" checked={examEst} onChange={(e) => setExamEst(e.target.checked)} />
              Classe d’examen
            </label>
            <label className="text-sm">
              <span className="mb-1 block text-xs font-medium text-ink-500">Code d’examen (imprimé sur les photos)</span>
              <input
                type="text"
                value={examCode}
                onChange={(e) => setExamCode(e.target.value)}
                disabled={!examEst}
                maxLength={50}
                placeholder="ex. BAC-D"
                className="field w-48 py-2 disabled:opacity-50"
              />
            </label>
            <button type="submit" className="btn-secondary" disabled={examBusy}>
              {examBusy ? 'Enregistrement…' : 'Enregistrer'}
            </button>
          </form>
        )}
      </div>

      {chargement ? (
        <p className="py-10 text-center text-sm text-ink-400">Chargement des élèves…</p>
      ) : (eleves ?? []).length === 0 ? (
        <p className="py-10 text-center text-sm text-ink-500">Aucun élève dans cette classe.</p>
      ) : (
        <>
          <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div className="relative w-full sm:w-96">
              <span aria-hidden="true" className="material-symbols-rounded absolute top-1/2 left-3 -translate-y-1/2 text-[18px] text-ink-300">search</span>
              <input
                type="search"
                value={rechercheEleve}
                onChange={(e) => setRechercheEleve(e.target.value)}
                placeholder="Rechercher un élève (nom ou matricule)…"
                aria-label="Rechercher un élève"
                className="field w-full pl-9"
              />
            </div>
            <span className="text-xs text-ink-400">
              {elevesFiltres.length} résultat{elevesFiltres.length > 1 ? 's' : ''}
            </span>
          </div>
          {elevesFiltres.length === 0 ? (
            <p className="py-10 text-center text-sm text-ink-500">Aucun élève ne correspond à cette recherche.</p>
          ) : (
            <ul className="card grid grid-cols-[repeat(auto-fill,minmax(8rem,1fr))] gap-x-4 gap-y-6 p-4 sm:grid-cols-[repeat(auto-fill,minmax(10rem,1fr))]">
              {elevesFiltres.map((e) => (
                <li key={e.id} className="flex flex-col items-center gap-2 text-center">
                  <ElevePhotoButton
                    grande
                    eleve={e}
                    onChange={(photo_url) =>
                      setEleves((liste) => liste.map((x) => (x.id === e.id ? { ...x, photo_url } : x)))
                    }
                  />
                  <span className="text-sm leading-tight font-medium text-ink-700">{e.nom_complet}</span>
                </li>
              ))}
            </ul>
          )}
        </>
      )}
    </div>
  )
}
