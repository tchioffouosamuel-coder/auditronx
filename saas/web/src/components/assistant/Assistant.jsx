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
  const [piecesJointes, setPiecesJointes] = useState([])
  const [modele, setModele] = useState(lireModele)
  const [enCours, setEnCours] = useState(false)
  const [erreur, setErreur] = useState(null)
  const [ecouteEnCours, setEcouteEnCours] = useState(false)
  const [messageLu, setMessageLu] = useState(null)
  const [actionEnCours, setActionEnCours] = useState(null)
  const fin = useRef(null)
  const champ = useRef(null)
  const fichier = useRef(null)
  const reconnaissance = useRef(null)
  const saisieAvantDictee = useRef('')
  const voixDisponible = typeof window !== 'undefined' && Boolean(window.SpeechRecognition || window.webkitSpeechRecognition)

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

  useEffect(() => () => {
    reconnaissance.current?.abort()
    window.speechSynthesis?.cancel()
  }, [])

  useEffect(() => {
    if (!ouvert) {
      reconnaissance.current?.abort()
      window.speechSynthesis?.cancel()
    }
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

  function dicter() {
    if (!voixDisponible || enCours) return
    if (ecouteEnCours) {
      reconnaissance.current?.stop()
      return
    }

    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition
    const instance = new SpeechRecognition()
    reconnaissance.current = instance
    instance.lang = 'fr-FR'
    instance.continuous = false
    instance.interimResults = true
    saisieAvantDictee.current = saisie.trim()
    instance.onstart = () => {
      setEcouteEnCours(true)
      setErreur(null)
    }
    instance.onresult = (event) => {
      const texte = Array.from(event.results, (resultat) => resultat[0].transcript).join('').trim()
      if (texte) setSaisie(`${saisieAvantDictee.current}${saisieAvantDictee.current ? ' ' : ''}${texte}`)
    }
    instance.onerror = (event) => {
      if (event.error !== 'aborted' && event.error !== 'no-speech') {
        setErreur(event.error === 'not-allowed'
          ? 'Autorisez le microphone dans votre navigateur pour dicter votre question.'
          : 'La reconnaissance vocale a échoué. Vous pouvez saisir votre question.')
      }
    }
    instance.onend = () => {
      setEcouteEnCours(false)
      reconnaissance.current = null
    }
    try {
      instance.start()
    } catch {
      setEcouteEnCours(false)
      setErreur('Le microphone n’a pas pu démarrer. Réessayez ou saisissez votre question.')
    }
  }

  function lireReponse(contenu, index) {
    if (!window.speechSynthesis) return
    if (messageLu === index) {
      window.speechSynthesis.cancel()
      setMessageLu(null)
      return
    }
    window.speechSynthesis.cancel()
    const utterance = new SpeechSynthesisUtterance(contenu)
    utterance.lang = 'fr-FR'
    utterance.onend = () => setMessageLu(null)
    utterance.onerror = () => setMessageLu(null)
    setMessageLu(index)
    window.speechSynthesis.speak(utterance)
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

  async function deciderActions(messageId, decision) {
    setActionEnCours(messageId)
    setErreur(null)
    try {
      const { data } = await api.post(`/assistant/messages/${messageId}/actions`, { decision })
      setMessages((actuelles) => actuelles.map((m) => m.id === data.message.id ? { ...m, ...data.message } : m))
    } catch (e) {
      setErreur(e.response?.data?.message ?? 'L’action n’a pas pu être traitée. Rechargez la conversation puis réessayez.')
    } finally {
      setActionEnCours(null)
    }
  }

  async function envoyer(texte) {
    const message = texte.trim()
    if ((!message && piecesJointes.length === 0) || enCours) return

    const joints = piecesJointes
    setSaisie('')
    setErreur(null)
    setEnCours(true)
    setMessages((m) => [...m, {
      role: 'utilisateur',
      contenu: message || 'Que peux-tu me dire sur ces fichiers ?',
      pieces_jointes: joints.map(({ nom, type, url }) => ({ nom, type, url })),
    }])
    try {
      const corps = new FormData()
      corps.append('message', message || 'Que peux-tu me dire sur ces fichiers ?')
      corps.append('modele', choisi.code)
      if (conversationId) corps.append('conversation_id', conversationId)
      joints.forEach(({ file }) => corps.append('fichiers[]', file))
      const { data } = await api.post('/assistant/messages', corps)
      setConversationId(data.conversation.id)
      setMessages((m) => [...m, data.message])
      setPiecesJointes([])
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

  function ajouterFichiers(liste) {
    const ajoutes = Array.from(liste)
    const limites = config.limites_fichiers
    if (piecesJointes.length + ajoutes.length > limites.fichiers_max) {
      setErreur(`Vous pouvez joindre au maximum ${limites.fichiers_max} fichiers par message.`)
      return
    }
    const autorise = ajoutes.every((f) => /^(image\/(jpeg|png|webp|gif)|text\/(plain|csv|markdown)|application\/(json|pdf|vnd\.openxmlformats-officedocument\.(wordprocessingml\.document|spreadsheetml\.sheet)))$/.test(f.type) || /\.(txt|csv|md|json|pdf|docx|xlsx)$/i.test(f.name))
    if (!autorise) {
      setErreur('Formats acceptés : images JPG, PNG, WebP, GIF et fichiers TXT, CSV, MD, JSON, PDF, DOCX ou XLSX.')
      return
    }
    if (ajoutes.some((f) => f.size > limites.fichier_max_kb * 1024)) {
      setErreur(`Chaque fichier doit faire ${Math.round(limites.fichier_max_kb / 1024 * 10) / 10} Mo maximum.`)
      return
    }
    setErreur(null)
    setPiecesJointes((existants) => [...existants, ...ajoutes.map((file) => ({
      file, nom: file.name, type: file.type,
      url: file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
    }))])
  }

  function retirerFichier(index) {
    setPiecesJointes((existants) => {
      const retire = existants[index]
      if (retire?.url) URL.revokeObjectURL(retire.url)
      return existants.filter((_, i) => i !== index)
    })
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
            <div key={i} className="ml-auto w-fit max-w-[85%] space-y-2 rounded-2xl rounded-br-sm bg-brand-700 px-3.5 py-2 text-white">
              {m.contenu && <p className="break-words whitespace-pre-wrap">{m.contenu}</p>}
              {m.pieces_jointes?.map((p, j) => p.type?.startsWith('image/') && p.url
                ? <img key={j} src={p.url} alt={p.nom} className="max-h-48 max-w-full rounded-lg object-contain" />
                : <p key={j} className="flex items-center gap-1 text-xs"><Icone nom="attach_file" className="text-[16px]" />{p.nom}</p>)}
            </div>
          ) : (
            <div key={i} className="space-y-2">
              <TexteAssistant texte={m.contenu} />
              {typeof window !== 'undefined' && window.speechSynthesis && (
                <button type="button" onClick={() => lireReponse(m.contenu, i)} className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-brand-700 hover:bg-brand-50" aria-label={messageLu === i ? 'Arrêter la lecture' : 'Écouter la réponse'}>
                  <Icone nom={messageLu === i ? 'stop' : 'volume_up'} className="text-[16px]" />
                  {messageLu === i ? 'Arrêter' : 'Écouter'}
                </button>
              )}
              {m.actions?.length > 0 && (() => {
                const enAttente = m.actions.filter((action) => action.statut === 'en_attente').length
                return (
                  <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm">
                    <p className="font-semibold text-amber-950">{enAttente ? 'Confirmation requise pour le groupe' : 'Actions traitées'}</p>
                    <div className="mt-2 space-y-2 text-amber-900">
                      {m.actions.map((action, index) => (
                        <div key={`${action.type}-${index}`} className="border-t border-amber-200 pt-2 first:border-0 first:pt-0">
                          <p>Affecter <strong>{action.enseignant_apres}</strong> à <strong>{action.matiere}</strong> en <strong>{action.classe}</strong> (coefficient {action.coefficient}).</p>
                          {action.enseignant_avant && <p className="mt-0.5 text-xs text-amber-800">Enseignant actuel : {action.enseignant_avant}</p>}
                          {action.statut !== 'en_attente' && <p className="mt-0.5 text-xs font-semibold">{action.statut === 'confirmee' ? 'Enregistrée' : 'Annulée'}</p>}
                        </div>
                      ))}
                    </div>
                    {enAttente > 0 ? (
                      <div className="mt-3 flex flex-wrap gap-2">
                        <button type="button" disabled={Boolean(actionEnCours)} onClick={() => deciderActions(m.id, 'confirmer')} className="rounded-lg bg-brand-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-800 disabled:opacity-50">
                          {actionEnCours === m.id ? 'Enregistrement…' : `Confirmer ${enAttente === 1 ? 'l’affectation' : `les ${enAttente} affectations`}`}
                        </button>
                        <button type="button" disabled={Boolean(actionEnCours)} onClick={() => deciderActions(m.id, 'annuler')} className="rounded-lg border border-amber-300 px-3 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100 disabled:opacity-50">
                          Annuler toutes
                        </button>
                      </div>
                    ) : (
                      <p className="mt-2 text-xs font-semibold text-amber-900">Groupe traité.</p>
                    )}
                  </div>
                )
              })()}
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
        className="border-t border-ink-100 bg-ink-50/40 p-3"
      >
        {piecesJointes.length > 0 && (
          <div className="mb-2 flex flex-wrap gap-2">
            {piecesJointes.map((p, i) => (
              <div key={`${p.nom}-${i}`} className="relative flex max-w-full items-center gap-2 rounded-lg border border-ink-200 bg-ink-50 p-1.5 pr-8 text-xs text-ink-700">
                {p.url ? <img src={p.url} alt="" className="h-10 w-10 rounded object-cover" /> : <Icone nom="description" className="text-[20px]" />}
                <span className="max-w-40 truncate">{p.nom}</span>
                <button type="button" onClick={() => retirerFichier(i)} aria-label={`Retirer ${p.nom}`} className="absolute top-1 right-1 rounded p-0.5 hover:bg-ink-200"><Icone nom="close" className="text-[16px]" /></button>
              </div>
            ))}
          </div>
        )}
        <div className="rounded-2xl border border-ink-200 bg-white p-2 shadow-sm transition focus-within:border-brand-400 focus-within:ring-2 focus-within:ring-brand-100">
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
            className="block max-h-32 min-h-14 w-full resize-y border-0 bg-transparent px-2 py-1.5 text-sm text-ink-900 outline-none placeholder:text-ink-400 focus:ring-0"
          />
          <input ref={fichier} type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif,.txt,.csv,.md,.json,.pdf,.docx,.xlsx" className="hidden" onChange={(e) => { ajouterFichiers(e.target.files); e.target.value = '' }} />
          <div className="flex items-center gap-1 border-t border-ink-100 pt-2">
            <button type="button" onClick={() => fichier.current?.click()} disabled={enCours || piecesJointes.length >= config.limites_fichiers.fichiers_max} aria-label="Joindre des fichiers ou des images" title="Joindre des fichiers ou des images" className="rounded-lg p-2 text-ink-600 transition hover:bg-ink-50 disabled:opacity-40">
              <Icone nom="attach_file" className="block text-[20px]" />
            </button>
            {voixDisponible && (
              <button type="button" onClick={dicter} disabled={enCours} aria-label={ecouteEnCours ? 'Arrêter la dictée' : 'Dicter une question'} title={ecouteEnCours ? 'Arrêter la dictée' : 'Dicter une question'} className={`rounded-lg p-2 transition disabled:opacity-40 ${ecouteEnCours ? 'bg-red-600 text-white hover:bg-red-700' : 'text-ink-600 hover:bg-ink-50'}`}>
                <Icone nom={ecouteEnCours ? 'stop' : 'mic'} className="block text-[20px]" />
              </button>
            )}
            <span className="min-w-0 flex-1" />
            <button type="submit" disabled={enCours || (!saisie.trim() && piecesJointes.length === 0)} aria-label="Envoyer" className="rounded-lg bg-brand-700 p-2 text-white transition hover:bg-brand-800 disabled:opacity-40">
              <Icone nom="send" className="block text-[20px]" />
            </button>
          </div>
        </div>
        {ecouteEnCours && <p role="status" className="mt-1 text-xs text-red-600">Écoute en cours… parlez puis arrêtez la dictée.</p>}
        <div className="mt-2 flex items-center justify-between gap-2 text-xs text-ink-500">
          <select
            aria-label="Modèle d’IA"
            value={choisi.code}
            disabled={enCours}
            onChange={(e) => choisirModele(e.target.value)}
            className="min-w-0 max-w-[70%] rounded-md border border-ink-100 bg-white px-1.5 py-1"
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
