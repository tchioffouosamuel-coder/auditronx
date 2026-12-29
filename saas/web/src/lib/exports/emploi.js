import { jsPDF } from 'jspdf'
import { todayIso } from '../datetime'
import { dureePeriodeMinutes, toHeureAffichee, toHeureMinute } from '../grilleHoraire'
import { enTetePdf } from './generateurs'

/**
 * Emploi de temps individuel d'un enseignant (A4 paysage) : les jours en
 * lignes, les périodes en colonnes, les pauses en colonnes grises communes à
 * toute la semaine, puis « Fait le », le visa du censeur et le code PDF417.
 */

const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']
const GRIS = 222
const GRIS_PAUSE = 200
const BLEU = [31, 78, 140]
const MARGE = 32
const POINTILLES = '...............'

const minutes = (heure) => {
  const [h, m] = toHeureMinute(heure).split(':').map(Number)
  return h * 60 + m
}

const recouvrement = (a, b) => Math.max(0, Math.min(a.fin, b.fin) - Math.max(a.debut, b.debut))

/** « P5 » numérote une période, il ne nomme pas une pause. */
const libelleParlant = (libelle) => (/\p{L}{3}/u.test(libelle ?? '') ? libelle.trim() : null)

/**
 * Colonnes du tableau. Certains établissements ont saisi leurs pauses comme
 * des périodes ordinaires : une période nettement plus courte que la durée
 * normale en est une, sauf si un cours s'y tient tout entier.
 */
export function colonnesEmploi(periodes, creneaux) {
  const cours = creneaux.map((c) => ({ debut: minutes(c.heure_debut), fin: minutes(c.heure_fin) }))
  const colonnes = []
  const triees = periodes
    .map((p) => ({ debut: minutes(p.heure_debut), fin: minutes(p.heure_fin), p }))
    .filter((c) => c.fin > c.debut)
    .sort((a, b) => a.debut - b.debut || b.fin - a.fin)

  for (const { debut, fin, p } of triees) {
    const duree = fin - debut
    const courte =
      !p.est_pause && duree <= dureePeriodeMinutes() * 0.6 && !cours.some((c) => c.debut >= debut && c.fin <= fin)
    const pause = Boolean(p.est_pause) || courte
    // Deux périodes saisies l'une sur l'autre ne font qu'une colonne.
    const double = colonnes.some((c) => c.pause === pause && recouvrement(c, { debut, fin }) * 2 >= duree)
    if (double) continue
    colonnes.push({
      debut,
      fin,
      pause,
      titre: `${toHeureAffichee(p.heure_debut)}-${toHeureAffichee(p.heure_fin)}`,
      libelle: pause
        ? (libelleParlant(p.libelle) ?? (courte && duree > 10 ? 'Période transitoire' : 'Pause')).toUpperCase()
        : null,
    })
  }
  return colonnes
}

/** Rangs des colonnes de cours qu'occupe un créneau (au moins une). */
function rangsOccupes(creneau, colonnes) {
  const plage = { debut: minutes(creneau.heure_debut), fin: minutes(creneau.heure_fin) }
  const utiles = colonnes.map((c, i) => ({ c, i })).filter(({ c }) => !c.pause)
  const couverts = utiles.filter(({ c }) => recouvrement(c, plage) * 2 >= c.fin - c.debut).map(({ i }) => i)
  if (couverts.length || !utiles.length) return couverts
  const ecart = ({ c }) => Math.abs((c.debut + c.fin) / 2 - (plage.debut + plage.fin) / 2)
  return [utiles.reduce((a, b) => (ecart(b) < ecart(a) ? b : a)).i]
}

/**
 * Cases d'un jour : `{ de, a, cours }`, un même ensemble de cours sur des
 * périodes consécutives ne formant qu'une case. Une pause coupe toujours.
 */
export function casesDuJour(creneaux, colonnes) {
  const parColonne = colonnes.map(() => [])
  for (const c of creneaux) for (const i of rangsOccupes(c, colonnes)) parColonne[i].push(c)

  const cases = []
  parColonne.forEach((cours, i) => {
    if (colonnes[i].pause || !cours.length) return
    const derniere = cases.at(-1)
    const suite =
      derniere?.a === i - 1 && derniere.cours.length === cours.length && cours.every((c) => derniere.cours.includes(c))
    if (suite) derniere.a = i
    else cases.push({ de: i, a: i, cours })
  })
  return cases
}

/** Matière puis classe(s) ; l'heure s'ajoute si le cours sort de la grille. */
function lignesCase({ cours }, colonnes) {
  const matieres = new Map()
  for (const c of cours) {
    const nom = c.discipline?.nom ?? 'Matière non précisée'
    const horsGrille =
      !colonnes.some((col) => col.debut === minutes(c.heure_debut)) ||
      !colonnes.some((col) => col.fin === minutes(c.heure_fin))
    const heure = horsGrille ? `${toHeureAffichee(c.heure_debut)}-${toHeureAffichee(c.heure_fin)}` : ''
    const cle = `${nom}|${heure}`
    if (!matieres.has(cle)) matieres.set(cle, { nom, heure, classes: new Set() })
    matieres.get(cle).classes.add(c.classe?.nom ?? c.classe?.code ?? '')
  }
  return [...matieres.values()].flatMap(({ nom, heure, classes }) => [
    { texte: nom.toUpperCase(), gras: true },
    { texte: [[...classes].filter(Boolean).join(' + '), heure && `(${heure})`].filter(Boolean).join(' ') },
  ])
}

/** Une seule matière la nomme ; sinon les spécialités des classes tenues. */
function specialiteDe(enseignant, creneaux) {
  const distincts = (valeurs) => [...new Set(valeurs.map((v) => (v ?? '').trim()).filter(Boolean))]
  const matieres = distincts(creneaux.map((c) => c.discipline?.nom))
  if (matieres.length === 1) return matieres[0]
  const specialites = distincts(creneaux.map((c) => c.classe?.specialite))
  if (specialites.length && specialites.length <= 3) return specialites.join(' / ')
  return enseignant.section || POINTILLES
}

/** Écrit des lignes centrées dans un cadre, au plus grand corps qui y tient. */
function ecrireDansCase(doc, lignes, x, y, l, h, corpsMax = 8.5) {
  const largeur = l - 5
  const police = (ligne) => doc.setFont('helvetica', ligne.gras ? 'bold' : 'normal')
  let corps = corpsMax
  let rendu
  for (; ; corps -= 0.5) {
    doc.setFontSize(corps)
    let motTropLong = false
    rendu = lignes.flatMap((ligne) => {
      police(ligne)
      if (ligne.texte.split(/\s+/).some((mot) => doc.getTextWidth(mot) > largeur)) motTropLong = true
      return doc.splitTextToSize(ligne.texte, largeur).map((texte) => ({ ...ligne, texte }))
    })
    if ((!motTropLong && rendu.length * corps * 1.15 <= h - 4) || corps <= 4) break
  }
  const pas = corps * 1.15
  const y0 = y + h / 2 - (rendu.length * pas) / 2 + corps * 0.85
  rendu.forEach((ligne, i) => {
    police(ligne)
    doc.text(ligne.texte, x + l / 2, y0 + i * pas, { align: 'center' })
  })
}

/** Rubriques « intitulé : valeur » réparties sur toute la largeur. */
function ligneRubriques(doc, rubriques, y, largeur) {
  let corps = 10
  let largeurs
  const mesurer = () =>
    rubriques.map(([intitule, valeur]) => {
      doc.setFontSize(corps)
      doc.setFont('helvetica', 'normal')
      const li = doc.getTextWidth(`${intitule} : `)
      doc.setFont('helvetica', 'bold')
      return [li, doc.getTextWidth(valeur)]
    })
  const total = () => largeurs.reduce((s, [a, b]) => s + a + b, 0)
  largeurs = mesurer()
  while (total() + 10 * (rubriques.length - 1) > largeur && corps > 6) {
    corps -= 0.25
    largeurs = mesurer()
  }
  const espace = (largeur - total()) / Math.max(1, rubriques.length - 1)
  let x = MARGE
  rubriques.forEach(([intitule, valeur], i) => {
    doc.setFont('helvetica', 'normal')
    doc.text(`${intitule} : `, x, y)
    doc.setFont('helvetica', 'bold')
    doc.text(valeur, x + largeurs[i][0], y)
    x += largeurs[i][0] + largeurs[i][1] + espace
  })
}

/** Années révolues depuis la prise de service : « 05 an(s) ». */
export function anciennete(datePriseService, aujourdhui) {
  if (!datePriseService) return '........ an(s)'
  const [a, m, j] = datePriseService.slice(0, 10).split('-').map(Number)
  const [an, mois, jour] = aujourdhui.split('-').map(Number)
  const annees = an - a - (mois < m || (mois === m && jour < j) ? 1 : 0)
  return `${String(Math.max(0, annees)).padStart(2, '0')} an(s)`
}

/**
 * « 2H / 3H » : les heures supplémentaires sont celles faites au-delà des
 * heures dues, abattement déduit. Rien n'est affirmé sans les heures dues.
 */
export function abattementEtHeuresSup({ heures_dues: dues, abattement }, faites) {
  if (dues == null) return `${abattement == null ? '.....' : `${abattement}H`} / .....`
  return `${abattement ?? 0}H / ${Math.max(0, faites - Math.max(0, dues - (abattement ?? 0)))}H`
}

export function genererEmploiIndividuelPdf({ entete, enseignant, creneaux, periodes, annee, codeBarres }) {
  const doc = new jsPDF({ orientation: 'landscape', unit: 'pt', format: 'a4' })
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const largeur = w - 2 * MARGE

  const colonnes = colonnesEmploi(periodes, creneaux)
  const jours = [1, 2, 3, 4, 5, 6, 7].filter((j) => j <= 5 || creneaux.some((c) => Number(c.jour) === j))
  const semaine = jours.map((j) => casesDuJour(creneaux.filter((c) => Number(c.jour) === j), colonnes))
  const heuresFaites = semaine.flat().reduce((total, c) => total + c.a - c.de + 1, 0)

  let y = enTetePdf(doc, entete, w, MARGE)

  // Spécialité et année scolaire
  doc.setTextColor(20)
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(10)
  const specialite = `SPÉCIALITÉ/DISCIPLINE : ${specialiteDe(enseignant, creneaux).toUpperCase()}`
  doc.text(doc.splitTextToSize(specialite, largeur * 0.65)[0], MARGE, y)
  doc.setFont('helvetica', 'bolditalic')
  doc.text(`ANNÉE SCOLAIRE : ${String(annee || POINTILLES).replace('-', '/')}`, w - MARGE, y, { align: 'right' })
  y += 9

  // Titre encadré. `align: center` ignore l'espacement des lettres : on centre
  // d'après la largeur réelle.
  const titre = 'EMPLOI DE TEMPS INDIVIDUEL'
  const espacement = 3
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(14)
  const largeurTitre = doc.getTextWidth(titre) + espacement * (titre.length - 1)
  doc.setDrawColor(...BLEU)
  doc.setLineWidth(1.4)
  doc.setFillColor(232)
  doc.roundedRect(w / 2 - largeurTitre / 2 - 22, y, largeurTitre + 44, 24, 6, 6, 'FD')
  doc.text(titre, w / 2 - largeurTitre / 2, y + 17, { charSpace: espacement })
  y += 41

  const valeur = (v) => String(v ?? '').trim() || POINTILLES
  ligneRubriques(
    doc,
    [
      ['Noms et prénoms', valeur(enseignant.nom)],
      ['Contact', valeur(enseignant.tel)],
      ['Fonction', valeur(enseignant.fonction)],
    ],
    y,
    largeur,
  )
  y += 16
  // Ce que la fiche du personnel ne renseigne pas reste en pointillés, à
  // compléter à la main.
  ligneRubriques(
    doc,
    [
      ['Grade', valeur(enseignant.grade)],
      ['Heures dues', enseignant.heures_dues == null ? '........' : `${enseignant.heures_dues}H`],
      ['Matricule', valeur(enseignant.matricule)],
      ['Heures faites', `${heuresFaites}H`],
      ['Ancienneté', anciennete(enseignant.date_prise_service, todayIso())],
      ['Abattement / Heures sup.', abattementEtHeuresSup(enseignant, heuresFaites)],
    ],
    y,
    largeur,
  )
  y += 10

  // Tableau
  const largeurCode = 190
  const hauteurCode = codeBarres ? Math.min((codeBarres.height / codeBarres.width) * largeurCode || 50, 60) : 0
  const basCode = h - 22
  const hautPied = basCode - Math.max(hauteurCode, 54)
  const hauteurTete = 26
  const hauteurJour = Math.min(58, (hautPied - 10 - y - hauteurTete) / jours.length)
  const largeurJour = 62
  const largeurPause = 20
  const nbPauses = colonnes.filter((c) => c.pause).length
  const largeurPeriode = (largeur - largeurJour - nbPauses * largeurPause) / Math.max(1, colonnes.length - nbPauses)
  const xs = [MARGE + largeurJour]
  colonnes.forEach((c, i) => xs.push(xs[i] + (c.pause ? largeurPause : largeurPeriode)))
  const yCorps = y + hauteurTete
  const hauteurCorps = hauteurJour * jours.length

  doc.setDrawColor(70)
  doc.setLineWidth(0.6)
  doc.setTextColor(20)
  const cadre = (x, haut, l, ht, gris) => {
    if (gris) doc.setFillColor(gris)
    doc.rect(x, haut, l, ht, gris ? 'FD' : 'S')
  }

  cadre(MARGE, y, largeurJour, hauteurTete, GRIS)
  ecrireDansCase(doc, [{ texte: 'Heures /', gras: true }, { texte: 'Jours', gras: true }], MARGE, y, largeurJour, hauteurTete)

  colonnes.forEach((c, i) => {
    const l = xs[i + 1] - xs[i]
    if (!c.pause) {
      cadre(xs[i], y, l, hauteurTete, GRIS)
      ecrireDansCase(doc, [{ texte: c.titre, gras: true }], xs[i], y, l, hauteurTete, 8)
      return
    }
    // La pause court sur toute la hauteur ; son heure se lit à la verticale,
    // une colonne si étroite ne la contiendrait pas.
    const hauteur = hauteurTete + hauteurCorps
    cadre(xs[i], y, l, hauteur, GRIS_PAUSE)
    doc.setFont('helvetica', 'bold')
    const texte = `${c.libelle}  ${c.titre}`
    let corps = 9
    doc.setFontSize(corps)
    while (doc.getTextWidth(texte) > hauteur - 8 && corps > 5) doc.setFontSize((corps -= 0.5))
    doc.text(texte, xs[i] + l / 2 + corps * 0.35, y + hauteur / 2 + doc.getTextWidth(texte) / 2, { angle: 90 })
  })

  jours.forEach((j, rang) => {
    const haut = yCorps + rang * hauteurJour
    cadre(MARGE, haut, largeurJour, hauteurJour, GRIS)
    ecrireDansCase(doc, [{ texte: JOURS[j - 1], gras: true }], MARGE, haut, largeurJour, hauteurJour, 10)
    colonnes.forEach((c, i) => {
      if (!c.pause) cadre(xs[i], haut, xs[i + 1] - xs[i], hauteurJour)
    })
    for (const bloc of semaine[rang]) {
      const l = xs[bloc.a + 1] - xs[bloc.de]
      cadre(xs[bloc.de], haut, l, hauteurJour, GRIS)
      ecrireDansCase(doc, lignesCase(bloc, colonnes), xs[bloc.de], haut, l, hauteurJour)
    }
  })

  // Pied : code PDF417 au centre, visa à droite.
  if (codeBarres) {
    doc.addImage(codeBarres.dataUrl, 'PNG', w / 2 - largeurCode / 2, basCode - hauteurCode, largeurCode, hauteurCode)
  }
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(10)
  doc.text('Fait le ..............................', w - MARGE - 85, hautPied + 10, { align: 'center' })
  doc.setFont('helvetica', 'bold')
  doc.text('Le Censeur', w - MARGE - 85, hautPied + 26, { align: 'center' })

  return doc.output('blob')
}
