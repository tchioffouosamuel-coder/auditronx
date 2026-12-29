import * as XLSX from 'xlsx'
import { jsPDF } from 'jspdf'
import autoTable from 'jspdf-autotable'
import {
  Document,
  HeadingLevel,
  PageOrientation,
  Packer,
  Paragraph,
  Table,
  TableCell,
  TableRow,
  TextRun,
  WidthType,
} from 'docx'

/**
 * Générateurs de fichiers d'export, côté navigateur. Tous reçoivent la même
 * forme : un titre, des `groupes` { titre, lignes } (une classe = un groupe,
 * ou un seul groupe pour « tous les élèves »), les `colonnes` résolues
 * (intitulé + extracteur `valeur`), et des `options` propres au format.
 *
 * Chacun renvoie un Blob prêt à télécharger.
 */

/** La matrice [intitulés, ...lignes] d'un groupe (numéro remis à 1 par groupe). */
function matrice(colonnes, lignes) {
  const entetes = colonnes.map((c) => c.label)
  const corps = lignes.map((row, i) => colonnes.map((c) => c.valeur(row, i)))
  return { entetes, corps }
}

/** Nom d'onglet Excel : 31 caractères max, sans les caractères interdits. */
function nomOnglet(brut, repli, prisEnCompte) {
  let nom = String(brut || repli)
    .replace(/[\\/?*[\]:]/g, ' ')
    .trim()
    .slice(0, 31) || repli
  // Excel refuse deux onglets de même nom : on suffixe au besoin.
  let candidat = nom
  let n = 2
  while (prisEnCompte.has(candidat.toLowerCase())) {
    const suffixe = ` (${n++})`
    candidat = nom.slice(0, 31 - suffixe.length) + suffixe
  }
  prisEnCompte.add(candidat.toLowerCase())
  return candidat
}

/**
 * Excel (.xlsx). `options.feuilleParGroupe` : un onglet par classe. Sinon tout
 * sur une seule feuille (numérotation continue, ligne de titre en tête).
 */
export function genererExcel({ titre, groupes, colonnes, options = {} }) {
  const wb = XLSX.utils.book_new()
  const largeurs = colonnes.map((c) => ({ wch: c.largeur ?? 16 }))

  if (options.feuilleParGroupe && groupes.length > 0) {
    const noms = new Set()
    for (const groupe of groupes) {
      const { entetes, corps } = matrice(colonnes, groupe.lignes)
      const aoa = [[groupe.titre], entetes, ...corps]
      const ws = XLSX.utils.aoa_to_sheet(aoa)
      ws['!cols'] = largeurs
      XLSX.utils.book_append_sheet(wb, ws, nomOnglet(groupe.titre, 'Feuille', noms))
    }
  } else {
    // Numérotation continue sur toute la feuille : l'index global, et non
    // l'index dans le groupe, alimente la colonne N°.
    let index = 0
    const corps = []
    for (const groupe of groupes) {
      for (const row of groupe.lignes) {
        corps.push(colonnes.map((c) => c.valeur(row, index)))
        index++
      }
    }
    const aoa = [[titre], [], colonnes.map((c) => c.label), ...corps]
    const ws = XLSX.utils.aoa_to_sheet(aoa)
    ws['!cols'] = largeurs
    XLSX.utils.book_append_sheet(wb, ws, 'Export')
  }

  const buffer = XLSX.write(wb, { type: 'array', bookType: 'xlsx' })
  return new Blob([buffer], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  })
}

/** PDF (.pdf) : un tableau par groupe, titré, avec pagination. */
export function genererPdf({ titre, groupes, colonnes }) {
  const paysage = colonnes.length > 6
  const doc = new jsPDF({ orientation: paysage ? 'landscape' : 'portrait', unit: 'pt', format: 'a4' })
  const margeX = 32
  // Titre général en tête de la première page.
  doc.setFontSize(13)
  doc.setFont('helvetica', 'bold')
  doc.text(titre, margeX, 34)

  let premier = true

  for (const groupe of groupes) {
    const { entetes, corps } = matrice(colonnes, groupe.lignes)
    const startY = premier ? 56 : doc.lastAutoTable.finalY + 28
    doc.setFontSize(10)
    doc.setFont('helvetica', 'bold')
    doc.text(`${groupe.titre}  (${groupe.lignes.length})`, margeX, startY - 8)

    autoTable(doc, {
      head: [entetes],
      body: corps,
      startY,
      margin: { left: margeX, right: margeX },
      styles: { fontSize: 8, cellPadding: 3, overflow: 'linebreak' },
      headStyles: { fillColor: [9, 117, 81], textColor: 255, fontStyle: 'bold' },
      alternateRowStyles: { fillColor: [244, 248, 246] },
    })
    premier = false
  }

  // Pied de page : numéro de page sur chaque feuille.
  const pages = doc.getNumberOfPages()
  for (let p = 1; p <= pages; p++) {
    doc.setPage(p)
    doc.setFontSize(8)
    doc.setFont('helvetica', 'normal')
    doc.setTextColor(120)
    const largeur = doc.internal.pageSize.getWidth()
    const hauteur = doc.internal.pageSize.getHeight()
    doc.text(`${p} / ${pages}`, largeur - margeX, hauteur - 16, { align: 'right' })
  }

  return doc.output('blob')
}

function celluleWord(texte, { entete = false } = {}) {
  return new TableCell({
    shading: entete ? { fill: '097551' } : undefined,
    children: [
      new Paragraph({
        children: [
          new TextRun({
            text: String(texte ?? ''),
            bold: entete,
            color: entete ? 'FFFFFF' : '000000',
            size: 18,
          }),
        ],
      }),
    ],
  })
}

/** Word (.docx) : titre, puis un tableau par groupe. Vrai .docx (OOXML). */
export async function genererWord({ titre, groupes, colonnes }) {
  const children = [
    new Paragraph({ text: titre, heading: HeadingLevel.HEADING_1 }),
  ]

  for (const groupe of groupes) {
    children.push(
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        spacing: { before: 200 },
        children: [new TextRun({ text: `${groupe.titre} (${groupe.lignes.length})` })],
      }),
    )
    const enTete = new TableRow({
      tableHeader: true,
      children: colonnes.map((c) => celluleWord(c.label, { entete: true })),
    })
    const corps = groupe.lignes.map(
      (row, i) =>
        new TableRow({ children: colonnes.map((c) => celluleWord(c.valeur(row, i))) }),
    )
    children.push(
      new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows: [enTete, ...corps],
      }),
    )
  }

  const doc = new Document({
    sections: [
      {
        properties: {
          page: colonnes.length > 6 ? { size: { orientation: PageOrientation.LANDSCAPE } } : undefined,
        },
        children,
      },
    ],
  })

  return Packer.toBlob(doc)
}
