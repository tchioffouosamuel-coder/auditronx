import { useEffect, useMemo, useState } from 'react'
import SelectField from '../components/SelectField'
import { useTaches } from '../context/TachesContext'
import fetchAllPages from '../lib/fetchAllPages'
import { collecterElevesParClasse } from '../lib/exports/collecte'
import { genererCartesPdf, carteDepuisEleve, carteDepuisCandidat } from '../lib/exports/cartes'
import { zipper } from '../lib/exports/generateurs'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import { notify } from '../lib/swal'

/**
 * Cartes scolaires (§photos & carte scolaire). Production des cartes d'identité
 * scolaire côté navigateur, à partir des mêmes données que les listes : une
 * classe (un PDF), tout l'établissement (un PDF par classe, en ZIP) ou les
 * candidats libres. La génération passe par le centre de tâches (cartes.js).
 */
export default function CartesScolairesPage() {
  const { lancerTache } = useTaches()
  const [classes, setClasses] = useState([])
  const [mode, setMode] = useState('classe')
  const [classeId, setClasseId] = useState('')

  useEffect(() => {
    fetchAllPages('/classes').then(setClasses).catch(() => setClasses([]))
  }, [])

  const classeChoisie = useMemo(
    () => classes.find((c) => String(c.id) === String(classeId)),
    [classes, classeId],
  )

  function alerterSansPhoto(cartes) {
    const sans = cartes.filter((c) => !c.photo_url).length
    if (sans > 0) {
      notify(`${sans} fiche(s) sans photo : leur carte sortira avec un cadre « Sans photo ».`, {
        title: 'Cartes générées', icon: 'info',
      })
    }
  }

  async function generer() {
    if (mode === 'classe' && !classeId) {
      notify('Choisissez une classe.', { title: 'Sélection requise', icon: 'warning' })
      return
    }

    await lancerTache({
      titre: 'Cartes scolaires',
      sousTitre:
        mode === 'classe' ? classeChoisie?.nom || classeChoisie?.code || ''
          : mode === 'global' ? 'Tout l’établissement' : 'Candidats libres',
      executer: async (maj) => {
        if (mode === 'classe') {
          const eleves = await fetchAllPages(`/eleves?classe_id=${encodeURIComponent(classeId)}`)
          if (eleves.length === 0) throw new Error('Cette classe ne compte aucun élève.')
          const cartes = eleves.map(carteDepuisEleve)
          const blob = await genererCartesPdf(cartes, {}, maj)
          telechargerBlob(blob, `cartes-${nomFichierSafe(classeChoisie?.code || 'classe')}.pdf`)
          alerterSansPhoto(cartes)
          return
        }

        if (mode === 'candidats') {
          const candidats = await fetchAllPages('/candidats-libres')
          if (candidats.length === 0) throw new Error('Aucun candidat libre.')
          const cartes = candidats.map(carteDepuisCandidat)
          const blob = await genererCartesPdf(cartes, {}, (f) => maj(f))
          telechargerBlob(blob, 'cartes-candidats-libres.pdf')
          alerterSansPhoto(cartes)
          return
        }

        // Global : un PDF par classe non vide, réunis en ZIP.
        const { groupes } = await collecterElevesParClasse({ classes, maj: (f) => maj(f * 0.3, 'Collecte…') })
        const nonVides = groupes.filter((g) => g.lignes.length > 0)
        if (nonVides.length === 0) throw new Error('Aucun élève à imprimer.')

        const entries = []
        for (let i = 0; i < nonVides.length; i++) {
          const g = nonVides[i]
          const base = 0.3 + (0.6 * i) / nonVides.length
          const blob = await genererCartesPdf(
            g.lignes.map(carteDepuisEleve),
            {},
            (f, etape) => maj(base + (0.6 / nonVides.length) * f, etape ? `${g.code} — ${etape}` : undefined),
          )
          entries.push({ nom: `cartes-${nomFichierSafe(g.code || g.titre)}.pdf`, blob })
        }
        const zip = await zipper(entries, (f) => maj(0.9 + 0.1 * f, 'Compression…'))
        telechargerBlob(zip, 'cartes-scolaires-etablissement.zip')
      },
    })
  }

  return (
    <div>
      <h1 className="page-title mb-1">Cartes scolaires</h1>
      <p className="page-subtitle mb-4">
        Cartes d’identité scolaire (photo, identité, QR code et code-barres), générées en PDF.
      </p>

      <div className="card max-w-xl space-y-4 p-5">
        <div>
          <label className="field-label">Portée</label>
          <div className="mt-1 flex flex-wrap gap-2">
            {[
              ['classe', 'Une classe'],
              ['global', 'Tout l’établissement'],
              ['candidats', 'Candidats libres'],
            ].map(([cle, label]) => (
              <button
                key={cle}
                type="button"
                onClick={() => setMode(cle)}
                className={mode === cle ? 'btn-primary' : 'btn-secondary'}
              >
                {label}
              </button>
            ))}
          </div>
        </div>

        {mode === 'classe' && (
          <div>
            <label className="field-label">Classe</label>
            <SelectField
              className="mt-1 w-full"
              value={classeId}
              onChange={(e) => setClasseId(e.target.value)}
              placeholder="Choisir une classe…"
            >
              <option value="">Choisir une classe…</option>
              {classes.map((c) => (
                <option key={c.id} value={String(c.id)}>
                  {c.nom ? `${c.code} — ${c.nom}` : c.code}
                </option>
              ))}
            </SelectField>
          </div>
        )}

        {mode === 'global' && (
          <p className="text-sm text-ink-500">
            Un fichier PDF de cartes par classe, réunis dans une archive ZIP.
          </p>
        )}

        <button type="button" className="btn-primary" onClick={generer}>
          <span aria-hidden="true" className="material-symbols-rounded text-[18px]">badge</span>
          Générer les cartes
        </button>
      </div>
    </div>
  )
}
