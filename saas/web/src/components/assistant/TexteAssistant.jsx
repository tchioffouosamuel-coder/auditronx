/**
 * Rendu du Markdown de l'assistant, volontairement réduit : titres, listes,
 * tableaux, gras, italique, code.
 *
 * Ni HTML, ni lien, ni image : le texte vient d'un modèle qui lit des données
 * saisies par des tiers. Une image distante suffirait à faire sortir une
 * information de l'établissement sans clic.
 */
function enLigne(texte) {
  return texte.split(/(\*\*[^*]+\*\*|`[^`]+`|\*[^*\s][^*]*\*)/g).map((part, i) => {
    if (/^\*\*[^*]+\*\*$/.test(part)) return <strong key={i}>{part.slice(2, -2)}</strong>
    if (/^`[^`]+`$/.test(part)) return <code key={i} className="rounded bg-ink-100 px-1 text-[0.9em]">{part.slice(1, -1)}</code>
    if (/^\*[^*]+\*$/.test(part)) return <em key={i}>{part.slice(1, -1)}</em>
    return part
  })
}

const cellules = (ligne) => ligne.trim().replace(/^\||\|$/g, '').split('|').map((c) => c.trim())
const estSeparateur = (ligne) => ligne !== undefined && ligne.includes('-') && /^\s*\|?[\s:|-]+\|?\s*$/.test(ligne)
const PUCE = /^\s*[-*•]\s+/
const NUMERO = /^\s*\d+[.)]\s+/
const TITRE = /^#{1,6}\s+/

function enBlocs(texte) {
  const lignes = texte.split('\n')
  const blocs = []
  let i = 0

  while (i < lignes.length) {
    const ligne = lignes[i]

    if (!ligne.trim()) {
      i++
    } else if (ligne.includes('|') && estSeparateur(lignes[i + 1])) {
      const entete = cellules(ligne)
      const corps = []
      for (i += 2; i < lignes.length && lignes[i].includes('|'); i++) corps.push(cellules(lignes[i]))
      blocs.push({ type: 'tableau', entete, corps })
    } else if (TITRE.test(ligne)) {
      blocs.push({ type: 'titre', texte: ligne.replace(TITRE, '') })
      i++
    } else if (PUCE.test(ligne) || NUMERO.test(ligne)) {
      const motif = PUCE.test(ligne) ? PUCE : NUMERO
      const debut = Number.parseInt(ligne.trim(), 10) || 1
      const items = []
      for (; i < lignes.length && motif.test(lignes[i]); i++) items.push(lignes[i].replace(motif, ''))
      blocs.push({ type: motif === PUCE ? 'puces' : 'numeros', items, debut })
    } else {
      // La première ligne est prise d'office : la boucle avance toujours.
      const paragraphe = [ligne]
      for (
        i++;
        i < lignes.length &&
        lignes[i].trim() &&
        ![PUCE, NUMERO, TITRE].some((m) => m.test(lignes[i])) &&
        !(lignes[i].includes('|') && estSeparateur(lignes[i + 1]));
        i++
      ) {
        paragraphe.push(lignes[i])
      }
      blocs.push({ type: 'paragraphe', texte: paragraphe.join('\n') })
    }
  }

  return blocs
}

export default function TexteAssistant({ texte }) {
  return (
    <div className="space-y-2 break-words">
      {enBlocs(texte).map((bloc, i) => {
        if (bloc.type === 'titre') return <p key={i} className="font-bold text-ink-900">{enLigne(bloc.texte)}</p>
        if (bloc.type === 'paragraphe') return <p key={i} className="whitespace-pre-line">{enLigne(bloc.texte)}</p>
        if (bloc.type === 'puces') {
          return <ul key={i} className="list-disc space-y-0.5 pl-5">{bloc.items.map((t, j) => <li key={j}>{enLigne(t)}</li>)}</ul>
        }
        if (bloc.type === 'numeros') {
          return <ol key={i} start={bloc.debut} className="list-decimal space-y-0.5 pl-5">{bloc.items.map((t, j) => <li key={j}>{enLigne(t)}</li>)}</ol>
        }
        return (
          <div key={i} className="overflow-x-auto rounded-lg border border-ink-100">
            <table className="w-full text-left text-xs">
              <thead className="bg-ink-50 text-ink-600">
                <tr>{bloc.entete.map((c, j) => <th key={j} className="px-2 py-1.5 font-semibold">{enLigne(c)}</th>)}</tr>
              </thead>
              <tbody>
                {bloc.corps.map((ligne, j) => (
                  <tr key={j} className="border-t border-ink-100">
                    {ligne.map((c, k) => <td key={k} className="px-2 py-1.5">{enLigne(c)}</td>)}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )
      })}
    </div>
  )
}
