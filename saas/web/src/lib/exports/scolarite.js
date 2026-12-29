import * as XLSX from 'xlsx'
import { jsPDF } from 'jspdf'
import autoTable from 'jspdf-autotable'
import {
  AlignmentType,
  Document,
  Packer,
  Paragraph,
  Table,
  TableCell,
  TableLayoutType,
  TableRow,
  TextRun,
  VerticalAlign,
  WidthType,
} from 'docx'
import { bordure, enTetePdf, enTeteWord, imageWord, paraCentre } from './generateurs'
import { AXES, BLOCS, CLES } from '../effectifs'
import { formatDate } from '../datetime'

/** Documents de la scolarité générés dans le navigateur : effectifs et certificats. */

const VERT = [9, 117, 81]
const SOUS_TOTAL = [230, 244, 238]
const VERT_HEX = '097551'
const SOUS_TOTAL_HEX = 'E6F4EE'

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

/* ------------------------------------------------- Charpente des documents */

/** Titre bilingue et sous-titre ; renvoie l'ordonnée sous le bloc. */
export function titresPdf(doc, y, { titre, titreEn, sousTitre }) {
  const w = doc.internal.pageSize.getWidth()
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(12)
  doc.setTextColor(20)
  doc.text(titre, w / 2, y, { align: 'center' })
  doc.setFont('helvetica', 'bolditalic')
  doc.setFontSize(10.5)
  doc.setTextColor(60)
  doc.text(titreEn, w / 2, y + 15, { align: 'center' })
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(9)
  doc.text(sousTitre, w / 2, y + 29, { align: 'center', maxWidth: w - 64 })
  return y + 42
}

/** Signature sous le contenu et code PDF417 en bas ; page suivante s'ils n'y tiennent pas. */
export function cloturePdf(doc, entete, finContenu, codeBarres) {
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const m = 32
  let fin = finContenu
  const largeurCode = 190
  const hauteurCode = codeBarres ? Math.min((codeBarres.height / codeBarres.width) * largeurCode || 50, 64) : 0
  if (fin + 30 + 24 + 14 + hauteurCode > h - 34) {
    doc.addPage()
    fin = m
  }
  signature(doc, entete, w - m, fin + 30, null)
  if (codeBarres) {
    doc.addImage(codeBarres.dataUrl, 'PNG', w / 2 - largeurCode / 2, h - 34 - hauteurCode, largeurCode, hauteurCode)
  }
}

/** Document Word A4 officiel autour de `corps` (paragraphes et tableaux). */
export function composerWord({ entete, titre, titreEn, sousTitre, corps, codeBarres }) {
  const droite = (texte, options, espacement) =>
    new Paragraph({
      alignment: AlignmentType.RIGHT,
      spacing: espacement,
      keepNext: true,
      children: [new TextRun({ text: texte, size: 20, ...options })],
    })

  const doc = new Document({
    sections: [
      {
        properties: { page: { margin: { top: 720, bottom: 720, left: 720, right: 720 } } },
        children: [
          enTeteWord(entete),
          paraCentre([new TextRun({ text: entete.contact || '', size: 15, color: '777777' })], { apres: 120 }),
          paraCentre([new TextRun({ text: titre, bold: true, size: 24 })], { apres: 20 }),
          paraCentre([new TextRun({ text: titreEn, bold: true, italics: true, size: 21, color: '333333' })], { apres: 20 }),
          paraCentre([new TextRun({ text: sousTitre, size: 18, color: '555555' })], { apres: 140 }),
          ...corps,
          droite(`Fait à ${entete.ville || '…………………'}, le ……………………`, {}, { before: 300 }),
          droite(entete.signataire || 'Le Proviseur', { bold: true }, { before: 60, after: 160 }),
          paraCentre(codeBarres ? [imageWord(codeBarres, 200)] : [], { apres: 0 }),
        ],
      },
    ],
  })
  return Packer.toBlob(doc)
}

/* -------------------------------------------------- Tableau des effectifs */

export function genererEffectifsPdf({ entete, tableau, affichage, annee, perimetre, codeBarres }) {
  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const m = 32
  let y = enTetePdf(doc, entete, w, m)

  y = titresPdf(doc, y, {
    titre: `TABLEAU DES EFFECTIFS — ${annee}`,
    titreEn: 'ENROLMENT TABLE',
    sousTitre: `${AXES[affichage].titre} · ${perimetre}`,
  })

  const corps = lignesAPlat(tableau).map((l) => {
    if (l.type === 'groupe') {
      return [{ content: l.libelle, colSpan: 10, styles: { fontStyle: 'bold', halign: 'center', textColor: VERT } }]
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

  cloturePdf(doc, entete, doc.lastAutoTable.finalY, codeBarres)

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

/** Largeurs en twips : A4 portrait moins deux marges de 720. */
const LARGEUR_LIBELLE = 3500
const LARGEUR_CHIFFRE = 774

function celluleEffectif(texte, { gras, fond, couleur = '232323', align = AlignmentType.CENTER, largeur, colonnes, lignes } = {}) {
  return new TableCell({
    width: largeur ? { size: largeur, type: WidthType.DXA } : undefined,
    columnSpan: colonnes,
    rowSpan: lignes,
    verticalAlign: VerticalAlign.CENTER,
    shading: fond ? { fill: fond } : undefined,
    margins: { top: 30, bottom: 30, left: 70, right: 70 },
    children: [new Paragraph({ alignment: align, children: [new TextRun({ text: String(texte), bold: gras, color: couleur, size: 17 })] })],
  })
}

export function genererEffectifsWord({ entete, tableau, affichage, annee, perimetre, codeBarres }) {
  const tete = { gras: true, fond: VERT_HEX, couleur: 'FFFFFF' }
  const styles = {
    ligne: {},
    'sous-total': { gras: true, fond: SOUS_TOTAL_HEX },
    total: tete,
  }

  const lignes = lignesAPlat(tableau).map((l) => {
    if (l.type === 'groupe') {
      return new TableRow({ cantSplit: true, children: [celluleEffectif(l.libelle, { gras: true, couleur: VERT_HEX, colonnes: 10 })] })
    }
    const style = styles[l.type]
    return new TableRow({
      cantSplit: true,
      children: [
        celluleEffectif(l.libelle, { ...style, align: AlignmentType.LEFT, largeur: LARGEUR_LIBELLE }),
        ...l.valeurs.map((v, i) => celluleEffectif(v, { ...style, gras: style.gras || i % 3 === 2, largeur: LARGEUR_CHIFFRE })),
      ],
    })
  })

  const table = new Table({
    layout: TableLayoutType.FIXED,
    width: { size: LARGEUR_LIBELLE + 9 * LARGEUR_CHIFFRE, type: WidthType.DXA },
    columnWidths: [LARGEUR_LIBELLE, ...CLES.map(() => LARGEUR_CHIFFRE)],
    borders: {
      top: bordure(), bottom: bordure(), left: bordure(), right: bordure(),
      insideHorizontal: bordure(), insideVertical: bordure(),
    },
    rows: [
      new TableRow({
        tableHeader: true,
        children: [
          celluleEffectif(AXES[affichage].colonne, { ...tete, lignes: 2, largeur: LARGEUR_LIBELLE }),
          ...BLOCS.map((b) => celluleEffectif(b.titre, { ...tete, colonnes: 3, largeur: 3 * LARGEUR_CHIFFRE })),
        ],
      }),
      new TableRow({
        tableHeader: true,
        children: BLOCS.flatMap(() => ['G', 'F', 'T'].map((t) => celluleEffectif(t, { ...tete, largeur: LARGEUR_CHIFFRE }))),
      }),
      ...lignes,
    ],
  })

  return composerWord({
    entete,
    titre: `TABLEAU DES EFFECTIFS — ${annee}`,
    titreEn: 'ENROLMENT TABLE',
    sousTitre: `${AXES[affichage].titre} · ${perimetre}`,
    corps: [table],
    codeBarres,
  })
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

function signature(doc, entete, xDroite, y, date, nom) {
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(10.5)
  doc.setTextColor(40)
  doc.text(`Fait à ${entete.ville || '…………………'}, le ${date || '……………………'}`, xDroite, y, { align: 'right' })
  doc.setFont('helvetica', 'bold')
  doc.text(entete.signataire || 'Le Proviseur', xDroite, y + 24, { align: 'right' })
  // Le nom, sous l'espace laissé à la signature et au cachet.
  if (nom) doc.text(nom, xDroite, y + 100, { align: 'right' })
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

/**
 * Certificat A4 bilingue. `textes(accord)` fournit ce qui distingue les modèles :
 * titre, attestation (français, anglais) et champs ajoutés sous l'identité.
 */
function rendreCertificat(doc, { entete, eleve, reference, date, codeBarres, textes }) {
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const m = 56
  let y = enTetePdf(doc, entete, w, 32)

  const accord = eleve.sexe === 'F' ? 'e' : eleve.sexe === 'M' ? '' : '(e)'
  const fonction = (entete.signataire || 'Proviseur').replace(/^(le|la)\s+|^l['’]\s*/i, '')
  const { titre, titreEn, attestation, attestationEn, champs: ajouts = [] } = textes(accord)

  doc.setFont('helvetica', 'normal')
  doc.setFontSize(10)
  doc.setTextColor(40)
  doc.text(`N° ${reference}`, m, y + 8)

  y += 62
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(21)
  doc.setTextColor(VERT[0], VERT[1], VERT[2])
  doc.text(titre, w / 2, y, { align: 'center' })
  doc.setFont('helvetica', 'bolditalic')
  doc.setFontSize(12)
  doc.setTextColor(90)
  doc.text(titreEn, w / 2, y + 19, { align: 'center' })
  y += 62

  y = paragraphe(
    doc,
    `Je soussigné(e), ${entete.chef || POINTS + POINTS}, agissant en qualité de ${fonction} de l’établissement désigné ci-dessus, certifie que l’élève :`,
    'I, the undersigned, head of the above-named school, hereby certify that the student:',
    m,
    y,
    w - 2 * m,
  )

  const champs = [
    ['Nom et prénoms', 'Full name', eleve.nom_complet],
    [`Né${accord} le`, 'Date of birth', eleve.date_naissance ? formatDate(eleve.date_naissance) : ''],
    ['À', 'Place of birth', eleve.lieu_naissance],
    ['Matricule national', 'National ID No.', eleve.matricule],
    ['Classe', 'Class', eleve.classe],
    ...ajouts,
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
    attestation,
    attestationEn,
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
  signature(doc, entete, w - m, y + 34, date, entete.chef)

  if (codeBarres) {
    const bw = 170
    const bh = Math.min((codeBarres.height / codeBarres.width) * bw || 50, 58)
    doc.addImage(codeBarres.dataUrl, 'PNG', w / 2 - bw / 2, h - 34 - bh, bw, bh)
  }
}

/** Un certificat A4 par élève, dans un seul PDF. */
export function genererCertificatsPdf({ entete, certificats, date }) {
  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  certificats.forEach((certificat, i) => {
    if (i > 0) doc.addPage()
    rendreCertificat(doc, {
      entete,
      date,
      ...certificat,
      textes: (accord) => ({
        titre: 'CERTIFICAT DE SCOLARITÉ',
        titreEn: 'SCHOOL ATTENDANCE CERTIFICATE',
        attestation: `est régulièrement inscrit${accord} dans l’établissement au titre de l’année scolaire ${certificat.annee}.`,
        attestationEn: `is duly enrolled in the school for the ${certificat.annee} academic year.`,
      }),
    })
  })
  return doc.output('blob')
}

/** Certificat de transfert d'un élève parti vers un autre établissement. */
export function genererCertificatTransfertPdf({ entete, transfert, date, codeBarres }) {
  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  const depart = formatDate(transfert.date_depart)
  rendreCertificat(doc, {
    entete,
    eleve: transfert.eleve,
    reference: transfert.reference,
    date,
    codeBarres,
    textes: (accord) => ({
      titre: 'CERTIFICAT DE TRANSFERT',
      titreEn: 'TRANSFER CERTIFICATE',
      champs: [
        ['Destination', 'Receiving school', transfert.etablissement_destination],
        ...(transfert.motif ? [['Motif', 'Reason', transfert.motif]] : []),
      ],
      attestation: `a été inscrit${accord} dans l’établissement au titre de l’année scolaire ${transfert.annee} et l’a quitté le ${depart} pour l’établissement de destination indiqué ci-dessus.`,
      attestationEn: `was enrolled in the school for the ${transfert.annee} academic year and left on ${depart} for the receiving school named above.`,
    }),
  })
  return doc.output('blob')
}
