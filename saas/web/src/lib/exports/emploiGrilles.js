import * as XLSX from 'xlsx'
import { jsPDF } from 'jspdf'
import autoTable from 'jspdf-autotable'
import { enTetePdf } from './generateurs'
import {
  AlignmentType,
  BorderStyle,
  Document,
  PageBreak,
  PageOrientation,
  Packer,
  Paragraph,
  Table,
  TableCell,
  TableRow,
  TextRun,
  VerticalMergeType,
  WidthType,
} from 'docx'
import { colonnesEmploi, casesDuJour } from './emploi'

/**
 * Génération d'emplois du temps en GRILLE (jour × période) pour Excel et Word.
 * Le PDF, lui, réutilise le générateur officiel individuel (voir emploi.js) ;
 * ces deux formats-ci offrent une grille simple et réimportable à l'œil.
 *
 * Un `document` : { titre, sousTitre, creneaux, cellule } où `cellule(cours)`
 * renvoie le texte d'une case (plusieurs cours superposés → lignes jointes).
 * Les lignes de la grille sont les créneaux horaires, les colonnes les jours.
 */

const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']
const VERT_HEX = '097551'
const BORDURE_HEX = 'B9C2BD'

/** Cellule d'une grille de CLASSE : matière · enseignant (· salle). */
export function celluleClasse(cours) {
  return cours
    .map((c) =>
      [c.discipline?.nom, c.enseignant?.nom, c.salle].filter(Boolean).join(' · '),
    )
    .join('\n')
}

/** Cellule d'une grille d'ENSEIGNANT : matière · classe (· salle). */
export function celluleEnseignant(cours) {
  return cours
    .map((c) =>
      [c.discipline?.nom, c.classe?.nom ?? c.classe?.code, c.salle].filter(Boolean).join(' · '),
    )
    .join('\n')
}

/** Jours affichés : lun→ven toujours, sam/dim seulement s'ils portent un cours. */
function joursPresents(creneaux) {
  return [1, 2, 3, 4, 5, 6, 7].filter((j) => j <= 5 || creneaux.some((c) => Number(c.jour) === j))
}

/**
 * Modèle commun d'une grille : les colonnes horaires (certaines « pause »), les
 * jours, et pour chaque jour les blocs { de, a, cours } posés par casesDuJour.
 */
function modeleGrille(periodes, creneaux) {
  const colonnes = colonnesEmploi(periodes, creneaux)
  const jours = joursPresents(creneaux)
  const casesParJour = jours.map((j) => casesDuJour(creneaux.filter((c) => Number(c.jour) === j), colonnes))
  return { colonnes, jours, casesParJour }
}

/* ------------------------------------------------------------------ Excel */

function enteteLignesExcel({ etablissement, titre, sousTitre }) {
  return [etablissement, titre, sousTitre].filter((t) => t != null && String(t).trim() !== '')
}

function feuilleGrilleExcel(wb, nomOnglet, { entete, document: d, periodes }) {
  const { colonnes, jours, casesParJour } = modeleGrille(periodes, d.creneaux)
  const bandeau = [...enteteLignesExcel(entete), d.titre, d.sousTitre].filter(Boolean)

  const labelsJours = jours.map((j) => JOURS[j - 1])
  const aoa = [...bandeau.map((t) => [t]), ['Heures / Jours', ...labelsJours]]
  const ligneBandeau = bandeau.length
  const ligneEntete = ligneBandeau // 0-based index of the header row in aoa before pushing periods
  const premiereLignePeriodes = aoa.length // row index where period rows start

  // Lignes = créneaux horaires.
  colonnes.forEach((col) => {
    if (col.pause) {
      aoa.push([`${col.libelle ?? 'PAUSE'} ${col.titre}`])
      return
    }
    aoa.push([col.titre])
  })

  // Remplissage des cases + fusions verticales.
  const merges = bandeau.map((_, r) => ({ s: { r, c: 0 }, e: { r, c: jours.length } }))
  // Pauses : fusion horizontale sur toutes les colonnes-jours.
  colonnes.forEach((col, i) => {
    if (col.pause) {
      const r = premiereLignePeriodes + i
      merges.push({ s: { r, c: 0 }, e: { r, c: jours.length } })
    }
  })

  jours.forEach((j, jIndex) => {
    const col = jIndex + 1
    casesParJour[jIndex].forEach((bloc) => {
      const rDebut = premiereLignePeriodes + bloc.de
      const rFin = premiereLignePeriodes + bloc.a
      // Pose le texte sur la première ligne du bloc.
      if (!aoa[rDebut]) aoa[rDebut] = []
      aoa[rDebut][col] = d.cellule(bloc.cours)
      if (rFin > rDebut) merges.push({ s: { r: rDebut, c: col }, e: { r: rFin, c: col } })
    })
  })

  const ws = XLSX.utils.aoa_to_sheet(aoa)
  ws['!merges'] = merges
  ws['!cols'] = [{ wch: 16 }, ...labelsJours.map(() => ({ wch: 24 }))]
  XLSX.utils.book_append_sheet(wb, ws, nomOnglet)
  return ligneEntete
}

function nomOngletUnique(brut, repli, pris) {
  const base = String(brut || repli).replace(/[\\/?*[\]:]/g, ' ').trim().slice(0, 31) || repli
  let nom = base
  let n = 2
  while (pris.has(nom.toLowerCase())) nom = base.slice(0, 28) + ` (${n++})`
  pris.add(nom.toLowerCase())
  return nom
}

/** Excel : un onglet par document (grille). */
export function genererEmploisExcel({ etablissement, titre, sousTitre, documents, periodes }) {
  const wb = XLSX.utils.book_new()
  const pris = new Set()
  for (const d of documents) {
    feuilleGrilleExcel(wb, nomOngletUnique(d.titre, 'EDT', pris), {
      entete: { etablissement, titre, sousTitre },
      document: d,
      periodes,
    })
  }
  if (documents.length === 0) XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet([['Aucun emploi du temps']]), 'Vide')
  const buffer = XLSX.write(wb, { type: 'array', bookType: 'xlsx' })
  return new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
}

/* ------------------------------------------------------------------- Word */

function bord(couleur = BORDURE_HEX) {
  return { style: BorderStyle.SINGLE, size: 4, color: couleur }
}

function celluleTexte(texte, { entete = false, pause = false, colSpan, vMerge } = {}) {
  const lignes = String(texte ?? '').split('\n')
  return new TableCell({
    columnSpan: colSpan,
    verticalMerge: vMerge,
    shading: entete ? { fill: VERT_HEX } : pause ? { fill: 'E8ECEA' } : undefined,
    margins: { top: 20, bottom: 20, left: 40, right: 40 },
    children: lignes.map(
      (t) =>
        new Paragraph({
          alignment: entete || pause ? AlignmentType.CENTER : AlignmentType.LEFT,
          children: [new TextRun({ text: t, bold: entete || pause, color: entete ? 'FFFFFF' : '1A1A1A', size: 15 })],
        }),
    ),
  })
}

function tableGrilleWord({ document: d, periodes }) {
  const { colonnes, jours, casesParJour } = modeleGrille(periodes, d.creneaux)
  const bordures = {
    top: bord(), bottom: bord(), left: bord(), right: bord(), insideHorizontal: bord(), insideVertical: bord(),
  }

  // En-tête des colonnes.
  const rows = [
    new TableRow({
      tableHeader: true,
      children: [celluleTexte('Heures / Jours', { entete: true }), ...jours.map((j) => celluleTexte(JOURS[j - 1], { entete: true }))],
    }),
  ]

  // Pour gérer les fusions verticales, on sait pour chaque (jour,ligne) si une
  // case commence, continue, ou est absente.
  const infoCase = jours.map((_, jIndex) => {
    const parLigne = colonnes.map(() => null)
    casesParJour[jIndex].forEach((bloc) => {
      for (let r = bloc.de; r <= bloc.a; r++) parLigne[r] = { bloc, debut: r === bloc.de }
    })
    return parLigne
  })

  colonnes.forEach((col, i) => {
    if (col.pause) {
      rows.push(
        new TableRow({
          children: [celluleTexte(`${col.libelle ?? 'PAUSE'} ${col.titre}`, { pause: true, colSpan: jours.length + 1 })],
        }),
      )
      return
    }
    const cellules = [celluleTexte(col.titre, { entete: true })]
    jours.forEach((_, jIndex) => {
      const info = infoCase[jIndex][i]
      if (!info) {
        cellules.push(celluleTexte('', {}))
      } else if (info.debut) {
        const span = info.bloc.a - info.bloc.de + 1
        cellules.push(celluleTexte(d.cellule(info.bloc.cours), span > 1 ? { vMerge: VerticalMergeType.RESTART } : {}))
      } else {
        cellules.push(celluleTexte('', { vMerge: VerticalMergeType.CONTINUE }))
      }
    })
    rows.push(new TableRow({ children: cellules }))
  })

  return new Table({ width: { size: 100, type: WidthType.PERCENTAGE }, borders: bordures, rows })
}

/** Word : un titre + une grille par document, un saut de page entre chacun. */
export async function genererEmploisWord({ etablissement, titre, documents, periodes }) {
  const children = []
  documents.forEach((d, i) => {
    if (i > 0) children.push(new Paragraph({ children: [new PageBreak()] }))
    if (etablissement) children.push(new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: String(etablissement).toUpperCase(), bold: true, color: VERT_HEX, size: 24 })] }))
    children.push(new Paragraph({ alignment: AlignmentType.CENTER, spacing: { after: 40 }, children: [new TextRun({ text: titre, bold: true, size: 22 })] }))
    children.push(new Paragraph({ alignment: AlignmentType.CENTER, spacing: { after: 160 }, children: [new TextRun({ text: [d.titre, d.sousTitre].filter(Boolean).join(' — '), bold: true, size: 20, color: '333333' })] }))
    children.push(tableGrilleWord({ document: d, periodes }))
  })

  const doc = new Document({
    sections: [{ properties: { page: { size: { orientation: PageOrientation.LANDSCAPE } } }, children }],
  })
  return Packer.toBlob(doc)
}

/* -------------------------------------------------------------------- PDF */

/** Corps autoTable d'une grille : lignes = créneaux, colonnes = jours. */
function corpsGrillePdf({ document: d, periodes }) {
  const { colonnes, jours, casesParJour } = modeleGrille(periodes, d.creneaux)
  const infoCase = jours.map((_, jIndex) => {
    const parLigne = colonnes.map(() => null)
    casesParJour[jIndex].forEach((bloc) => {
      for (let r = bloc.de; r <= bloc.a; r++) parLigne[r] = { bloc, debut: r === bloc.de }
    })
    return parLigne
  })

  const head = [['Heures / Jours', ...jours.map((j) => JOURS[j - 1])]]
  const body = colonnes.map((col, i) => {
    if (col.pause) {
      return [{ content: `${col.libelle ?? 'PAUSE'} ${col.titre}`, colSpan: jours.length + 1, styles: { fillColor: [232, 236, 234], fontStyle: 'bold', halign: 'center' } }]
    }
    const ligne = [{ content: col.titre, styles: { fillColor: [244, 248, 246], fontStyle: 'bold' } }]
    jours.forEach((_, jIndex) => {
      const info = infoCase[jIndex][i]
      if (!info) ligne.push('')
      else if (info.debut) ligne.push({ content: d.cellule(info.bloc.cours), rowSpan: info.bloc.a - info.bloc.de + 1 })
      // sinon : couvert par un rowSpan au-dessus → cellule omise (autoTable gère)
    })
    return ligne
  })
  return { head, body }
}

/** PDF (A4 paysage) : une grille par document, en-tête officiel sur chaque page. */
export function genererEmploisPdf({ entete, titre, documents, periodes }) {
  const doc = new jsPDF({ orientation: 'landscape', unit: 'pt', format: 'a4' })
  const w = doc.internal.pageSize.getWidth()
  const m = 32

  documents.forEach((d, i) => {
    if (i > 0) doc.addPage()
    let y = enTetePdf(doc, entete, w, m)
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(12)
    doc.setTextColor(20)
    doc.text(String(titre).toUpperCase(), w / 2, y, { align: 'center' })
    y += 14
    doc.setFontSize(10.5)
    doc.setTextColor(60)
    doc.text([d.titre, d.sousTitre].filter(Boolean).join(' — '), w / 2, y, { align: 'center' })
    y += 10

    const { head, body } = corpsGrillePdf({ document: d, periodes })
    autoTable(doc, {
      head,
      body,
      startY: y + 6,
      theme: 'grid',
      margin: { left: m, right: m },
      styles: { fontSize: 7.5, cellPadding: 3, overflow: 'linebreak', lineColor: [185, 194, 189], lineWidth: 0.5, valign: 'middle' },
      headStyles: { fillColor: [9, 117, 81], textColor: 255, fontStyle: 'bold', halign: 'center' },
    })
  })

  return doc.output('blob')
}
