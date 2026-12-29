import SelectField from './SelectField'

/** Choix d'un élève : la classe d'abord, puis l'élève (listes recherchables). */
export default function ChoixEleve({ classes, eleves, classeId, eleveId, onClasse, onEleve }) {
  return (
    <>
      <label className="block text-sm">
        <span className="mb-1 block text-ink-700">Classe</span>
        <SelectField value={classeId} onChange={(e) => onClasse(e.target.value)} className="w-full">
          <option value="">Choisir une classe…</option>
          {classes.map((c) => (
            <option key={c.id} value={c.id}>{c.nom}</option>
          ))}
        </SelectField>
      </label>
      <label className="block text-sm">
        <span className="mb-1 block text-ink-700">Élève</span>
        <SelectField value={eleveId} onChange={(e) => onEleve(e.target.value)} disabled={!classeId} className="w-full">
          <option value="">Choisir un élève…</option>
          {eleves
            .filter((e) => String(e.classe_id) === String(classeId))
            .map((e) => (
              <option key={e.eleve_id} value={e.eleve_id}>{e.nom_complet}</option>
            ))}
        </SelectField>
      </label>
    </>
  )
}
