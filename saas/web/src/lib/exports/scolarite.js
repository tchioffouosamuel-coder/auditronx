import * as XLSX from 'xlsx'
import { jsPDF } from 'jspdf'
import autoTable from 'jspdf-autotable'
import { enTetePdf } from './generateurs'
import { AXES, BLOCS, CLES } from '../effectifs'
import { formatDate } from '../datetime'

/** Documents de la scolarité générés dans le navigateur : effectifs et certificats. */

const VERT = [9, 117, 81]
const SOUS_TOTAL = [230, 244, 238]

/** Lignes du tableau à plat : données, sous-totaux puis total général. */
function lignesAPlat({ groupes, total }) {
  const lignes = []
  for (const g of groupes) {
    if (g.titre) lignes.push({ type: 'groupe', libelle: g.titre })
    for (const l of g.lignes) lignes.push({ type: 'ligne', libelle: l.libelle, valeurs: CLES.map((k) => l[k]) })
    if (g.total) lignes.push({ type: 'sous-total', libelle: `Sous-total ${g.titre}`, valeurs: CLES.map((k) => g.total[k]) })
  }
  lignes.push({ type: 'total', libelle: 'TOTAL', valeurs: CLES.map((k) => total[k]) })
  return lignes
}

/* -------------------------------------------------- Tableau des effectifs */

export function genererEffectifsPdf({ entete, tableau, affichage, annee, perimetre }) {
  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const m = 32
  let y = enTetePdf(doc, entete, w, m)

  doc.setFont('helvetica', 'bold')
  doc.setFontSize(12)
  doc.setTextColor(20)
  doc.text(`TABLEAU DES EFFECTIFS — ${annee}`, w / 2, y, { align: 'center' })
  doc.setFont('helvetica', 'bolditalic')
  doc.setFontSize(10.5)
  doc.setTextColor(60)
  doc.text('ENROLMENT TABLE', w / 2, y + 15, { align: 'center' })
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(9)
  doc.text(`${AXES[affichage].titre} · ${perimetre}`, w / 2, y + 29, { align: 'center', maxWidth: w - 2 * m })
  y += 42

  const corps = lignesAPlat(tableau).map((l) => {
    if (l.type === 'groupe') {
      return [{ content: l.libelle, colSpan: 10, styles: { fontStyle: 'bold', halign: 'left', textColor: VERT } }]
    }
    const styles =
      l.type === 'total'
        ? { fontStyle: 'bold', fillColor: VERT, textColor: 255 }
        : l.type === 'sous-total'
          ? { fontStyle: 'bold', fillColor: SOUS_TOTAL }
          : {}
    return [
      { content: l.libelle, styles: { ...styles, halign: 'left' } },
      ...l.valeurs.map((v, i) => ({ content: String(v), styles: i % 3 === 2 ? { fontStyle: 'bold', ...styles } : styles })),
    ]
  })

  autoTable(doc, {
    head: [
      [{ content: AXES[affichage].colonne, rowSpan: 2 }, ...BLOCS.map((b) => ({ content: b.titre, colSpan: 3 }))],
      BLOCS.flatMap(() => ['G', 'F', 'T']),
    ],
    body: corps,
    startY: y,
    theme: 'grid',
    margin: { left: m, right: m, top: m, bottom: 40 },
    rowPageBreak: 'avoid',
    styles: { fontSize: 8, cellPadding: 3, halign: 'center', valign: 'middle', lineColor: [185, 194, 189], lineWidth: 0.5, textColor: 35 },
    headStyles: { fillColor: VERT, textColor: 255, fontStyle: 'bold' },
    columnStyles: { 0: { cellWidth: 180 } },
  })

  let fin = doc.lastAutoTable.finalY
  if (fin + 90 > h - m) {
    doc.addPage()
    fin = m
  }
  signature(doc, entete, w - m, fin + 30, null)

  const pages = doc.getNumberOfPages()
  for (let p = 1; p <= pages; p++) {
    doc.setPage(p)
    doc.setFont('helvetica', 'normal')
    doc.setFontSize(8)
    doc.setTextColor(120)
    doc.text(`${p} / ${pages}`, w / 2, h - 18, { align: 'center' })
  }
  return doc.output('blob')
}

export function genererEffectifsExcel({ etablissement, tableau, affichage, annee, perimetre }) {
  const titres = [etablissement, `Tableau des effectifs — ${annee}`, `${AXES[affichage].titre} · ${perimetre}`].filter(Boolean)
  const r = titres.length
  const lignes = lignesAPlat(tableau)
  const ws = XLSX.utils.aoa_to_sheet([
    ...titres.map((t) => [t]),
    [AXES[affichage].colonne, ...BLOCS.flatMap((b) => [b.titre, '', ''])],
    ['', ...BLOCS.flatMap(() => ['G', 'F', 'T'])],
    ...lignes.map((l) => [l.libelle, ...(l.valeurs ?? [])]),
  ])
  ws['!cols'] = [{ wch: 38 }, ...CLES.map(() => ({ wch: 9 }))]
  ws['!merges'] = [
    ...titres.map((_, i) => ({ s: { r: i, c: 0 }, e: { r: i, c: 9 } })),
    { s: { r, c: 0 }, e: { r: r + 1, c: 0 } },
    ...BLOCS.map((_, i) => ({ s: { r, c: 1 + i * 3 }, e: { r, c: 3 + i * 3 } })),
  ]
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, 'Effectifs')
  return new Blob([XLSX.write(wb, { type: 'array', bookType: 'xlsx' })], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  })
}

/* ---------------------------------------------- Certificats de scolarité */

const POINTS = '……………………………………'

function signature(doc, entete, xDroite, y, date) {
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(10.5)
  doc.setTextColor(40)
  doc.text(`Fait à ${entete.ville || '…………………'}, le ${date || '……………………'}`, xDroite, y, { align: 'right' })
  doc.setFont('helvetica', 'bold')
  doc.text(entete.signataire || 'Le Proviseur', xDroite, y + 24, { align: 'right' })
}

/** Texte français, suivi de sa traduction en italique ; renvoie l'ordonnée suivante. */
function paragraphe(doc, fr, en, x, y, largeur) {
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(11.5)
  doc.setTextColor(25)
  const lignesFr = doc.splitTextToSize(fr, largeur)
  doc.text(lignesFr, x, y, { lineHeightFactor: 1.4 })
  let bas = y + lignesFr.length * 16.1
  doc.setFont('helvetica', 'italic')
  doc.setFontSize(9.5)
  doc.setTextColor(95)
  const lignesEn = doc.splitTextToSize(en, largeur)
  doc.text(lignesEn, x, bas, { lineHeightFactor: 1.3 })
  bas += lignesEn.length * 12.4
  return bas
}

function rendreCertificat(doc, { entete, eleve, annee, date, codeBarres }) {
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const m = 56
  let y = enTetePdf(doc, entete, w, 32)

  const accord = eleve.sexe === 'F' ? 'e' : eleve.sexe === 'M' ? '' : '(e)'
  const fonction = (entete.signataire || 'Proviseur').replace(/^(le|la)\s+|^l['’]\s*/i, '')

  doc.setFont('helvetica', 'normal')
  doc.setFontSize(10)
  doc.setTextColor(40)
  doc.text('N° ……………………………', m, y + 8)

  y += 62
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(21)
  doc.setTextColor(VERT[0], VERT[1], VERT[2])
  doc.text('CERTIFICAT DE SCOLARITÉ', w / 2, y, { align: 'center' })
  doc.setFont('helvetica', 'bolditalic')
  doc.setFontSize(12)
  doc.setTextColor(90)
  doc.text('SCHOOL ATTENDANCE CERTIFICATE', w / 2, y + 19, { align: 'center' })
  y += 62

  y = paragraphe(
    doc,
    `Je soussigné(e), ${POINTS}${POINTS}, agissant en qualité de ${fonction} de l’établissement désigné ci-dessus, certifie que l’élève :`,
    'I, the undersigned, head of the above-named school, hereby certify that the student:',
    m,
    y,
    w - 2 * m,
  )

  const champs = [
    ['Nom et prénoms', 'Full name', eleve.nom_complet],
    [`Né${accord} le`, 'Date of birth', eleve.date_naissance ? formatDate(eleve.date_naissance) : ''],
    ['À', 'Place of birth', eleve.lieu_naissance],
    ['Matricule', 'Registration No.', eleve.matricule_national || eleve.matricule],
    ['Classe', 'Class', eleve.classe],
  ]
  autoTable(doc, {
    body: champs.map(([fr, en, valeur]) => [`${fr} / ${en}`, valeur || POINTS]),
    startY: y + 6,
    theme: 'plain',
    margin: { left: m, right: m },
    styles: { fontSize: 11.5, cellPadding: { top: 6, bottom: 6, left: 6, right: 6 }, textColor: 25 },
    columnStyles: { 0: { cellWidth: 185, textColor: 95, fontSize: 10 }, 1: { fontStyle: 'bold' } },
  })
  y = doc.lastAutoTable.finalY + 26

  y = paragraphe(
    doc,
    `est régulièrement inscrit${accord} dans l’établissement au titre de l’année scolaire ${annee}.`,
    `is duly enrolled in the school for the ${annee} academic year.`,
    m,
    y,
    w - 2 * m,
  )
  y = paragraphe(
    doc,
    'En foi de quoi, le présent certificat est établi pour servir et valoir ce que de droit.',
    'In witness whereof, this certificate is issued to serve the purpose for which it is intended.',
    m,
    y + 12,
    w - 2 * m,
  )
  signature(doc, entete, w - m, y + 34, date)

  if (codeBarres) {
    const bw = 170
    const bh = Math.min((codeBarres.height / codeBarres.width) * bw || 50, 58)
    doc.addImage(codeBarres.dataUrl, 'PNG', m, h - 34 - bh, bw, bh)
  }
}

/** Un certificat A4 par élève, dans un seul PDF. */
export function genererCertificatsPdf({ entete, certificats, date }) {
  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  certificats.forEach((certificat, i) => {
    if (i > 0) doc.addPage()
    rendreCertificat(doc, { entete, date, ...certificat })
  })
  return doc.output('blob')
}
