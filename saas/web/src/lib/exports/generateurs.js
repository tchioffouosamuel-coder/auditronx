import * as XLSX from 'xlsx'
import JSZip from 'jszip'
import { jsPDF } from 'jspdf'
import autoTable from 'jspdf-autotable'
import {
  AlignmentType,
  BorderStyle,
  Document,
  ImageRun,
  PageBreak,
  PageOrientation,
  Packer,
  Paragraph,
  Table,
  TableCell,
  TableRow,
  TextRun,
  VerticalAlign,
  WidthType,
} from 'docx'

/**
 * Générateurs de fichiers d'export, côté navigateur.
 *
 * - Excel : une grille de données (bandeau de titre, intitulés, lignes), un
 *   onglet par classe ou une feuille unique.
 * - PDF / Word : la **liste administrative officielle** — en-tête bilingue de
 *   l'établissement (sans bordure), titre bilingue, cartouche Garçons/Filles/
 *   Total, tableau, « Fait à … le … », signataire, et code-barres de référence.
 *
 * Un `doc` décrit un document : `{ groupe:{titre,lignes}, titreFr, titreEn,
 * effectif:{garcons,filles,total}|null, codeBarres:{dataUrl,bytes,width,height}|null }`.
 * Un `entete` : `{ gauche[], droite[], contact, ville, signataire, logo }`.
 */

const VERT = [9, 117, 81]
const VERT_HEX = '097551'
const ZEBRE = [244, 248, 246]
const ZEBRE_HEX = 'F4F8F6'
const BORDURE_HEX = 'B9C2BD'

function matrice(colonnes, lignes) {
  return {
    entetes: colonnes.map((c) => c.label),
    corps: lignes.map((row, i) => colonnes.map((c) => c.valeur(row, i))),
  }
}

/* ------------------------------------------------------------------ Excel */

function nomOnglet(brut, repli, prisEnCompte) {
  const nom =
    String(brut || repli)
      .replace(/[\\/?*[\]:]/g, ' ')
      .trim()
      .slice(0, 31) || repli
  let candidat = nom
  let n = 2
  while (prisEnCompte.has(candidat.toLowerCase())) {
    const suffixe = ` (${n++})`
    candidat = nom.slice(0, 31 - suffixe.length) + suffixe
  }
  prisEnCompte.add(candidat.toLowerCase())
  return candidat
}

function lignesEntete({ etablissement, titre, sousTitre }) {
  return [etablissement, titre, sousTitre].filter((t) => t != null && String(t).trim() !== '')
}

function feuilleExcel({ entete, groupeTitre, colonnes, corps, largeurs }) {
  const prefixe = [...lignesEntete(entete)]
  if (groupeTitre) prefixe.push(groupeTitre)

  const labels = colonnes.map((c) => c.label)
  const aoa = [...prefixe.map((t) => [t]), labels, ...corps]
  const ws = XLSX.utils.aoa_to_sheet(aoa)
  ws['!cols'] = largeurs

  const lastCol = Math.max(0, colonnes.length - 1)
  ws['!merges'] = prefixe.map((_, r) => ({ s: { r, c: 0 }, e: { r, c: lastCol } }))

  const ligneLabels = prefixe.length
  const ligneFin = ligneLabels + corps.length
  ws['!autofilter'] = {
    ref: XLSX.utils.encode_range({ s: { r: ligneLabels, c: 0 }, e: { r: ligneFin, c: lastCol } }),
  }
  return ws
}

export function genererExcel({ etablissement, titre, sousTitre, groupes, colonnes, options = {} }) {
  const wb = XLSX.utils.book_new()
  const largeurs = colonnes.map((c) => ({ wch: c.largeur ?? 16 }))
  const entete = { etablissement, titre, sousTitre }

  if (options.feuilleParGroupe && groupes.length > 0) {
    const noms = new Set()
    for (const groupe of groupes) {
      const { corps } = matrice(colonnes, groupe.lignes)
      const ws = feuilleExcel({ entete, groupeTitre: `${groupe.titre} (${groupe.lignes.length})`, colonnes, corps, largeurs })
      XLSX.utils.book_append_sheet(wb, ws, nomOnglet(groupe.titre, 'Feuille', noms))
    }
  } else {
    let index = 0
    const corps = []
    for (const groupe of groupes) {
      for (const row of groupe.lignes) {
        corps.push(colonnes.map((c) => c.valeur(row, index)))
        index++
      }
    }
    const ws = feuilleExcel({ entete, groupeTitre: null, colonnes, corps, largeurs })
    XLSX.utils.book_append_sheet(wb, ws, 'Export')
  }

  const buffer = XLSX.write(wb, { type: 'array', bookType: 'xlsx' })
  return new Blob([buffer], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  })
}

/* -------------------------------------------------------------------- PDF */

/** En-tête officiel bilingue (sans bordure) ; renvoie l'ordonnée sous le trait. */
export function enTetePdf(doc, entete, w, m) {
  const colW = w - 2 * m
  const gaucheC = m + colW * 0.2
  const droiteC = w - m - colW * 0.2
  const maxLargeur = colW * 0.36
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(8.5)
  doc.setTextColor(25)
  const hauteurLigne = 10
  // Une ligne trop longue est repliée avant l'impression : elle décale les
  // suivantes au lieu de les chevaucher.
  const replier = (textes) => textes.flatMap((t) => doc.splitTextToSize(t, maxLargeur))
  const gauche = replier(entete.gauche)
  const droite = replier(entete.droite)
  gauche.forEach((t, i) => doc.text(t, gaucheC, 34 + i * hauteurLigne, { align: 'center' }))
  droite.forEach((t, i) => doc.text(t, droiteC, 34 + i * hauteurLigne, { align: 'center' }))

  let logoBas = 34
  if (entete.logo) {
    const lw = 52
    const lh = Math.min((entete.logo.height / entete.logo.width) * lw || lw, 52)
    doc.addImage(entete.logo.dataUrl, 'PNG', w / 2 - lw / 2, 28, lw, lh)
    logoBas = 28 + lh
  }

  const lignes = Math.max(gauche.length, droite.length)
  let bas = Math.max(30 + lignes * hauteurLigne, logoBas)
  if (entete.contact) {
    doc.setFontSize(8)
    doc.setTextColor(110)
    doc.text(entete.contact, w / 2, bas + 9, { align: 'center' })
    bas += 11
  }
  doc.setDrawColor(VERT[0], VERT[1], VERT[2])
  doc.setLineWidth(1)
  doc.line(m, bas + 6, w - m, bas + 6)
  return bas + 22
}

/** Cartouche Garçons / Filles / Total, calé à droite. */
function cartoucheEffectifPdf(doc, eff, rightX, topY) {
  const cases = [['GARÇONS', eff.garcons], ['FILLES', eff.filles], ['TOTAL', eff.total]]
  const cw = 60
  const ch = 15
  const x0 = rightX - cw * cases.length
  doc.setDrawColor(130)
  doc.setLineWidth(0.5)
  doc.setFontSize(8)
  cases.forEach(([label, val], i) => {
    const cx = x0 + i * cw
    doc.setFillColor(VERT[0], VERT[1], VERT[2])
    doc.rect(cx, topY, cw, ch, 'FD')
    doc.setTextColor(255)
    doc.setFont('helvetica', 'bold')
    doc.text(label, cx + cw / 2, topY + 10, { align: 'center' })
    doc.rect(cx, topY + ch, cw, ch)
    doc.setTextColor(30)
    doc.setFont('helvetica', 'normal')
    doc.text(String(val), cx + cw / 2, topY + ch + 10, { align: 'center' })
  })
  return topY + 2 * ch
}

function rendreDocumentPdf(doc, { entete, colonnes, document: d }) {
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const m = 32
  let y = enTetePdf(doc, entete, w, m)

  doc.setFont('helvetica', 'bold')
  doc.setFontSize(12)
  doc.setTextColor(20)
  doc.text(String(d.titreFr).toUpperCase(), w / 2, y, { align: 'center', maxWidth: w - 2 * m })
  y += 15
  if (d.titreEn) {
    doc.setFont('helvetica', 'bolditalic')
    doc.setFontSize(10.5)
    doc.setTextColor(60)
    doc.text(String(d.titreEn), w / 2, y, { align: 'center', maxWidth: w - 2 * m })
    y += 12
  }

  let yTable = y + 12
  if (d.effectif) {
    const bas = cartoucheEffectifPdf(doc, d.effectif, w - m, y + 8)
    yTable = bas + 12
  }

  const { entetes, corps } = matrice(colonnes, d.groupe.lignes)
  autoTable(doc, {
    head: [entetes],
    body: corps,
    startY: yTable,
    theme: 'grid',
    margin: { left: m, right: m, bottom: 90 },
    styles: { fontSize: 8, cellPadding: 4, overflow: 'linebreak', lineColor: [185, 194, 189], lineWidth: 0.5, textColor: 35 },
    headStyles: { fillColor: VERT, textColor: 255, fontStyle: 'bold', halign: 'left' },
    alternateRowStyles: { fillColor: ZEBRE },
  })
  let fin = doc.lastAutoTable.finalY

  // Place le bloc signature + code-barres ; saut de page si trop bas.
  if (fin + 120 > h - m) {
    doc.addPage()
    fin = m + 10
  }
  const yFait = fin + 34
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(10)
  doc.setTextColor(40)
  const ville = entete.ville || '…………………'
  doc.text(`Fait à ${ville}, le ……………………`, w - m, yFait, { align: 'right' })
  doc.setFont('helvetica', 'bold')
  doc.text(String(entete.signataire || 'Le Proviseur'), w - m, yFait + 26, { align: 'right' })

  if (d.codeBarres) {
    const bw = 190
    const bh = Math.min((d.codeBarres.height / d.codeBarres.width) * bw || 50, 64)
    doc.addImage(d.codeBarres.dataUrl, 'PNG', w / 2 - bw / 2, h - 30 - bh, bw, bh)
  }
}

export function genererPdf({ entete, colonnes, documents, orientation }) {
  // Orientation choisie à la configuration ; à défaut, paysage si le tableau
  // est large (plus de 6 colonnes).
  const paysage = orientation ? orientation === 'paysage' : colonnes.length > 6
  const doc = new jsPDF({ orientation: paysage ? 'landscape' : 'portrait', unit: 'pt', format: 'a4' })
  documents.forEach((d, i) => {
    if (i > 0) doc.addPage()
    rendreDocumentPdf(doc, { entete, colonnes, document: d })
  })
  return doc.output('blob')
}

/* ------------------------------------------------------------------- Word */

const SANS_BORDURE = { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' }

export function bordure(couleur = BORDURE_HEX) {
  return { style: BorderStyle.SINGLE, size: 4, color: couleur }
}

export function imageWord(img, largeur) {
  const ratio = img.height && img.width ? img.height / img.width : 1
  return new ImageRun({
    data: img.bytes,
    type: 'png',
    transformation: { width: largeur, height: Math.round(largeur * ratio) },
  })
}

export function paraCentre(runs, { apres = 40, avant = 0 } = {}) {
  return new Paragraph({ alignment: AlignmentType.CENTER, spacing: { after: apres, before: avant }, children: runs })
}

function celluleWord(texte, { entete = false, zebre = false, align } = {}) {
  return new TableCell({
    shading: entete ? { fill: VERT_HEX } : zebre ? { fill: ZEBRE_HEX } : undefined,
    margins: { top: 30, bottom: 30, left: 70, right: 70 },
    children: [
      new Paragraph({
        alignment: align,
        children: [new TextRun({ text: String(texte ?? ''), bold: entete, color: entete ? 'FFFFFF' : '1A1A1A', size: 18 })],
      }),
    ],
  })
}

/** En-tête officiel : tableau 3 colonnes sans bordure (gauche · logo · droite). */
export function enTeteWord(entete) {
  const bordures = {
    top: SANS_BORDURE, bottom: SANS_BORDURE, left: SANS_BORDURE, right: SANS_BORDURE,
    insideHorizontal: SANS_BORDURE, insideVertical: SANS_BORDURE,
  }
  const colonneCell = (lignes, width) =>
    new TableCell({
      width: { size: width, type: WidthType.PERCENTAGE },
      verticalAlign: VerticalAlign.CENTER,
      margins: { top: 20, bottom: 20, left: 40, right: 40 },
      children: lignes.length
        ? lignes.map((t) => new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: t, size: 17 })] }))
        : [new Paragraph({ text: '' })],
    })
  const logoCell = new TableCell({
    width: { size: 20, type: WidthType.PERCENTAGE },
    verticalAlign: VerticalAlign.CENTER,
    children: [entete.logo ? paraCentre([imageWord(entete.logo, 70)], { apres: 0 }) : new Paragraph({ text: '' })],
  })
  return new Table({
    width: { size: 100, type: WidthType.PERCENTAGE },
    borders: bordures,
    rows: [new TableRow({ children: [colonneCell(entete.gauche, 40), logoCell, colonneCell(entete.droite, 40)] })],
  })
}

/** Cartouche Garçons / Filles / Total, aligné à droite. */
function cartoucheEffectifWord(eff) {
  const entete = (t) => celluleWord(t, { entete: true, align: AlignmentType.CENTER })
  const valeur = (v) => celluleWord(String(v), { align: AlignmentType.CENTER })
  return new Table({
    alignment: AlignmentType.RIGHT,
    width: { size: 42, type: WidthType.PERCENTAGE },
    borders: {
      top: bordure(), bottom: bordure(), left: bordure(), right: bordure(),
      insideHorizontal: bordure(), insideVertical: bordure(),
    },
    rows: [
      new TableRow({ tableHeader: true, children: [entete('GARÇONS'), entete('FILLES'), entete('TOTAL')] }),
      new TableRow({ children: [valeur(eff.garcons), valeur(eff.filles), valeur(eff.total)] }),
    ],
  })
}

export async function genererWord({ entete, colonnes, documents, orientation }) {
  const paysage = orientation ? orientation === 'paysage' : colonnes.length > 6
  const bordures = {
    top: bordure(), bottom: bordure(), left: bordure(), right: bordure(),
    insideHorizontal: bordure(), insideVertical: bordure(),
  }
  const children = []

  documents.forEach((d, i) => {
    if (i > 0) children.push(new Paragraph({ children: [new PageBreak()] }))

    children.push(enTeteWord(entete))
    if (entete.contact) children.push(paraCentre([new TextRun({ text: entete.contact, size: 15, color: '777777' })], { apres: 120 }))
    else children.push(new Paragraph({ spacing: { after: 80 }, children: [] }))

    children.push(paraCentre([new TextRun({ text: String(d.titreFr).toUpperCase(), bold: true, size: 24 })], { apres: d.titreEn ? 20 : 120 }))
    if (d.titreEn) children.push(paraCentre([new TextRun({ text: d.titreEn, bold: true, italics: true, size: 21, color: '333333' })], { apres: 140 }))

    if (d.effectif) {
      children.push(cartoucheEffectifWord(d.effectif))
      children.push(new Paragraph({ spacing: { after: 100 }, children: [] }))
    }

    const enTeteLignes = new TableRow({ tableHeader: true, children: colonnes.map((c) => celluleWord(c.label, { entete: true })) })
    const corps = d.groupe.lignes.map(
      (row, idx) => new TableRow({ children: colonnes.map((c) => celluleWord(c.valeur(row, idx), { zebre: idx % 2 === 1 })) }),
    )
    children.push(new Table({ width: { size: 100, type: WidthType.PERCENTAGE }, borders: bordures, rows: [enTeteLignes, ...corps] }))

    const ville = entete.ville || '…………………'
    children.push(
      new Paragraph({ alignment: AlignmentType.RIGHT, spacing: { before: 300 }, children: [new TextRun({ text: `Fait à ${ville}, le ……………………`, size: 20 })] }),
    )
    children.push(
      new Paragraph({ alignment: AlignmentType.RIGHT, spacing: { before: 60, after: 160 }, children: [new TextRun({ text: String(entete.signataire || 'Le Proviseur'), bold: true, size: 20 })] }),
    )
    if (d.codeBarres) children.push(paraCentre([imageWord(d.codeBarres, 200)], { apres: 0 }))
  })

  const doc = new Document({
    sections: [
      {
        properties: { page: paysage ? { size: { orientation: PageOrientation.LANDSCAPE } } : undefined },
        children,
      },
    ],
  })
  return Packer.toBlob(doc)
}

/* ----------------------------------------------------------------- Paquet */

/** Réunit des blobs déjà construits en un paquet ZIP. `entries: {nom, blob}[]`. */
export async function zipper(entries, onProgres) {
  const zip = new JSZip()
  const noms = new Set()
  for (const { nom, blob } of entries) {
    let base = nom || 'fichier'
    let unique = base
    let n = 2
    while (noms.has(unique)) unique = `${base} (${n++})`
    noms.add(unique)
    zip.file(unique, blob)
  }
  return zip.generateAsync({ type: 'blob', compression: 'DEFLATE' }, (meta) => onProgres?.(meta.percent / 100))
}
