import { useCallback, useEffect, useRef, useState } from 'react'
import api from '../../lib/api'
import { downloadFile } from '../../lib/download'
import { confirmAction } from '../../lib/swal'
import TexteAssistant from './TexteAssistant'

const CLE_MODELE = 'assistant:modele'
const EXEMPLES = [
  'Quels sont les effectifs par classe ?',
  'Qui est absent ou en retard aujourd’hui dans le personnel ?',
  'Montre-moi les 10 meilleurs élèves du premier trimestre.',
]

function lireModele() {
  try {
    return localStorage.getItem(CLE_MODELE)
  } catch {
    return null
  }
}

function Icone({ nom, className = '' }) {
  return <span aria-hidden="true" className={`material-symbols-rounded ${className}`}>{nom}</span>
}

function BoutonDocument({ doc }) {
  const [etat, setEtat] = useState('pret')

  async function telecharger() {
    setEtat('encours')
    try {
      await downloadFile(doc.url, doc.fichier)
      setEtat('pret')
    } catch {
      setEtat('erreur')
    }
  }

  return (
    <div>
      <button
        type="button"
        onClick={telecharger}
        disabled={etat === 'encours'}
        className="inline-flex max-w-full items-center gap-2 rounded-lg border border-brand-200 bg-white px-3 py-1.5 text-left text-xs font-semibold text-brand-800 transition hover:bg-brand-50 disabled:opacity-60"
      >
        <Icone nom={etat === 'encours' ? 'progress_activity' : 'picture_as_pdf'} className={`text-[18px] ${etat === 'encours' ? 'animate-spin' : ''}`} />
        {doc.libelle}
      </button>
      {etat === 'erreur' && <p role="alert" className="mt-1 text-xs text-red-600">Document indisponible : il n’existe peut-être pas encore pour cette période.</p>}
    </div>
  )
}

/**
 * Assistant IA : bouton flottant et panneau de conversation. Ne s'affiche que
 * si l'API le déclare actif pour l'établissement.
 */
export default function Assistant() {
  const [config, setConfig] = useState(null)
  const [ouvert, setOuvert] = useState(false)
  const [conversationId, setConversationId] = useState(null)
  const [messages, setMessages] = useState([])
  const [saisie, setSaisie] = useState('')
  const [modele, setModele] = useState(lireModele)
  const [enCours, setEnCours] = useState(false)
  const [erreur, setErreur] = useState(null)
  const fin = useRef(null)
  const champ = useRef(null)

  const charger = useCallback(
    () => api.get('/assistant').then(({ data }) => setConfig(data)).catch(() => {}),
    [],
  )

  useEffect(() => {
    charger()
  }, [charger])

  useEffect(() => {
    if (ouvert) fin.current?.scrollIntoView({ block: 'end' })
  }, [messages, enCours, ouvert])

  useEffect(() => {
    if (!ouvert) return
    champ.current?.focus()
    const auClavier = (e) => e.key === 'Escape' && setOuvert(false)
    document.addEventListener('keydown', auClavier)
    return () => document.removeEventListener('keydown', auClavier)
  }, [ouvert])

  if (!config?.actif) return null

  // Un modèle mémorisé peut avoir disparu (clé retirée du serveur).
  const choisi = config.modeles.find((m) => m.code === modele) ?? config.modeles.find((m) => m.code === config.modele_defaut)

  function choisirModele(code) {
    setModele(code)
    try {
      localStorage.setItem(CLE_MODELE, code)
    } catch {
      // stockage indisponible : le choix vaut pour la session
    }
  }

  function nouvelle() {
    setConversationId(null)
    setMessages([])
    setErreur(null)
    champ.current?.focus()
  }

  async function ouvrirConversation(id) {
    if (!id) return nouvelle()
    setErreur(null)
    try {
      const { data } = await api.get(`/assistant/conversations/${id}`)
      setConversationId(data.id)
      setMessages(data.messages)
    } catch {
      setErreur('Cette conversation n’a pas pu être ouverte.')
    }
  }

  async function supprimer() {
    if (!(await confirmAction('Supprimer cette conversation ?', { confirmText: 'Supprimer' }))) return
    try {
      await api.delete(`/assistant/conversations/${conversationId}`)
      nouvelle()
      charger()
    } catch {
      setErreur('La conversation n’a pas pu être supprimée.')
    }
  }

  async function envoyer(texte) {
    const message = texte.trim()
    if (!message || enCours) return

    setSaisie('')
    setErreur(null)
    setEnCours(true)
    setMessages((m) => [...m, { role: 'utilisateur', contenu: message }])
    try {
      const { data } = await api.post('/assistant/messages', {
        message,
        modele: choisi.code,
        ...(conversationId ? { conversation_id: conversationId } : {}),
      })
      setConversationId(data.conversation.id)
      setMessages((m) => [...m, data.message])
    } catch (e) {
      const reponse = e.response?.data
      if (reponse?.conversation_id) setConversationId(reponse.conversation_id)
      // La demande revient dans le champ : rien à retaper pour réessayer.
      setMessages((m) => m.slice(0, -1))
      setSaisie(message)
      setErreur(reponse?.message ?? 'La réponse n’est pas arrivée. Vérifiez la connexion puis réessayez.')
    } finally {
      setEnCours(false)
      charger()
    }
  }

  if (!ouvert) {
    return (
      <button
        type="button"
        onClick={() => setOuvert(true)}
        className="fixed right-5 bottom-5 z-30 flex items-center gap-2 rounded-full bg-brand-700 px-4 py-3 text-sm font-bold text-white shadow-float transition hover:bg-brand-800"
      >
        <Icone nom="forum" className="text-[22px]" />
        Assistant
      </button>
    )
  }

  return (
    <section
      role="dialog"
      aria-label="Assistant"
      className="fixed inset-0 z-40 flex flex-col bg-white shadow-float sm:inset-auto sm:right-5 sm:bottom-5 sm:h-[min(44rem,calc(100vh-2.5rem))] sm:w-[28rem] sm:rounded-2xl sm:border sm:border-ink-100"
    >
      <header className="flex items-center gap-1.5 border-b border-ink-100 px-3 py-2.5">
        <select
          aria-label="Conversation"
          value={conversationId ?? ''}
          disabled={enCours}
          onChange={(e) => ouvrirConversation(Number(e.target.value))}
          className="min-w-0 flex-1 truncate rounded-lg border border-ink-100 bg-white px-2 py-1.5 text-sm font-semibold text-ink-900"
        >
          <option value="">Nouvelle conversation</option>
          {config.conversations.map((c) => <option key={c.id} value={c.id}>{c.titre}</option>)}
        </select>
        {conversationId && (
          <>
            <button type="button" onClick={nouvelle} disabled={enCours} title="Nouvelle conversation" aria-label="Nouvelle conversation" className="rounded-lg p-1.5 text-ink-500 hover:bg-ink-50 disabled:opacity-40">
              <Icone nom="add" className="text-[20px]" />
            </button>
            <button type="button" onClick={supprimer} disabled={enCours} title="Supprimer la conversation" aria-label="Supprimer la conversation" className="rounded-lg p-1.5 text-ink-500 hover:bg-ink-50 disabled:opacity-40">
              <Icone nom="delete" className="text-[20px]" />
            </button>
          </>
        )}
        <button type="button" onClick={() => setOuvert(false)} title="Fermer" aria-label="Fermer l’assistant" className="rounded-lg p-1.5 text-ink-500 hover:bg-ink-50">
          <Icone nom="close" className="text-[20px]" />
        </button>
      </header>

      <div className="flex-1 space-y-3 overflow-y-auto px-4 py-4 text-sm text-ink-800" aria-live="polite">
        {messages.length === 0 && (
          <div className="space-y-2">
            <p className="text-ink-500">Posez une question sur les données de votre établissement. L’assistant les consulte avec vos droits d’accès, sans rien modifier.</p>
            {EXEMPLES.map((e) => (
              <button key={e} type="button" onClick={() => envoyer(e)} disabled={enCours} className="block w-full rounded-lg border border-ink-100 px-3 py-2 text-left transition hover:border-brand-300 hover:bg-brand-50">
                {e}
              </button>
            ))}
          </div>
        )}
        {messages.map((m, i) =>
          m.role === 'utilisateur' ? (
            <p key={i} className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-brand-700 px-3.5 py-2 break-words whitespace-pre-wrap text-white">{m.contenu}</p>
          ) : (
            <div key={i} className="space-y-2">
              <TexteAssistant texte={m.contenu} />
              {m.documents?.map((d) => <BoutonDocument key={d.url} doc={d} />)}
            </div>
          ),
        )}
        {enCours && (
          <p className="flex items-center gap-2 text-ink-500">
            <Icone nom="progress_activity" className="animate-spin text-[18px]" />
            Consultation des données…
          </p>
        )}
        <div ref={fin} />
      </div>

      {erreur && <p role="alert" className="mx-4 mb-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{erreur}</p>}

      <form
        onSubmit={(e) => {
          e.preventDefault()
          envoyer(saisie)
        }}
        className="border-t border-ink-100 p-3"
      >
        <div className="flex items-end gap-2">
          <textarea
            ref={champ}
            value={saisie}
            onChange={(e) => setSaisie(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
                e.preventDefault()
                envoyer(saisie)
              }
            }}
            rows={2}
            maxLength={4000}
            placeholder="Votre question…"
            aria-label="Votre question"
            className="min-w-0 flex-1 resize-none rounded-lg border border-ink-200 px-3 py-2 text-sm focus:border-brand-400 focus:outline-none"
          />
          <button type="submit" disabled={enCours || !saisie.trim()} aria-label="Envoyer" className="rounded-lg bg-brand-700 p-2.5 text-white transition hover:bg-brand-800 disabled:opacity-40">
            <Icone nom="send" className="block text-[20px]" />
          </button>
        </div>
        <div className="mt-2 flex items-center justify-between gap-2 text-xs text-ink-500">
          <select
            aria-label="Modèle d’IA"
            value={choisi.code}
            disabled={enCours}
            onChange={(e) => choisirModele(e.target.value)}
            className="min-w-0 rounded-md border border-ink-100 bg-white px-1.5 py-1"
          >
            {config.modeles.map((m) => <option key={m.code} value={m.code}>{m.libelle} ({m.fournisseur})</option>)}
          </select>
          <span className="shrink-0">{config.demandes} / {config.demandes_max} ce mois-ci</span>
        </div>
        <p className="mt-1.5 text-xs text-ink-400">
          Les données utiles à la réponse sont envoyées à {choisi.fournisseur}. Vérifiez les chiffres importants.
        </p>
      </form>
    </section>
  )
}
