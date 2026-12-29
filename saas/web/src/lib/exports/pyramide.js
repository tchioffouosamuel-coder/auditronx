import * as XLSX from 'xlsx'
import { jsPDF } from 'jspdf'
import { dataUrlVersBytes } from './image'
import { enTetePdf, imageWord, paraCentre } from './generateurs'
import { cloturePdf, composerWord, titresPdf } from './scolarite'
import { formaterAge, SERIES } from '../pyramide'

/** Exports de la pyramide des âges : PDF vectoriel, Word (image) et Excel. */

const TITRE_FR = 'PYRAMIDE DES ÂGES'
const TITRE_EN = 'AGE PYRAMID'
const DEMI_AXE = 20
const PLACE_VALEUR = 30

const resume = (p) => `${p.total} élèves · ${p.garcons} garçons · ${p.filles} filles · âge moyen ${formaterAge(p.ageMoyen)} ans`

/** Géométrie commune aux rendus : barres et textes, en coordonnées absolues. */
function mettreEnPage(pyramide, { x, y, largeur, rangee }) {
  const centre = x + largeur / 2
  const longueurMax = largeur / 2 - DEMI_AXE - PLACE_VALEUR
  const epaisseur = Math.min(rangee * 0.66, 16)
  const barres = []
  const textes = [
    { x: centre - DEMI_AXE, y: y + 10, texte: SERIES.garcons.label, align: 'right', gras: true, pastille: 'garcons' },
    { x: centre, y: y + 10, texte: 'Âge', align: 'center', gras: true },
    { x: centre + DEMI_AXE, y: y + 10, texte: SERIES.filles.label, align: 'left', gras: true, pastille: 'filles' },
  ]
  pyramide.rangees.forEach((r, i) => {
    const haut = y + 20 + i * rangee
    const base = haut + rangee / 2 + 3
    const lg = (r.garcons / pyramide.max) * longueurMax
    const lf = (r.filles / pyramide.max) * longueurMax
    const yBarre = haut + (rangee - epaisseur) / 2
    if (r.garcons) barres.push({ x: centre - DEMI_AXE - lg, y: yBarre, l: lg, h: epaisseur, serie: 'garcons' })
    if (r.filles) barres.push({ x: centre + DEMI_AXE, y: yBarre, l: lf, h: epaisseur, serie: 'filles' })
    textes.push(
      { x: centre - DEMI_AXE - lg - 5, y: base, texte: String(r.garcons), align: 'right' },
      { x: centre, y: base, texte: String(r.age), align: 'center', gras: true },
      { x: centre + DEMI_AXE + lf + 5, y: base, texte: String(r.filles), align: 'left' },
    )
  })
  return { barres, textes, bas: y + 20 + pyramide.rangees.length * rangee }
}

export function genererPyramidePdf({ entete, pyramide, annee, perimetre, codeBarres }) {
  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const m = 32
  let y = titresPdf(doc, enTetePdf(doc, entete, w, m), { titre: `${TITRE_FR} — ${annee}`, titreEn: TITRE_EN, sousTitre: perimetre })
  doc.text(resume(pyramide), w / 2, y, { align: 'center' })
  y += 18

  // La pyramide, la signature et le code tiennent toujours sur une page.
  const rangee = Math.min(22, (h - y - 200) / Math.max(1, pyramide.rangees.length))
  const { barres, textes, bas } = mettreEnPage(pyramide, { x: m, y, largeur: w - 2 * m, rangee })
  for (const b of barres) {
    doc.setFillColor(SERIES[b.serie].couleur)
    doc.rect(b.x, b.y, b.l, b.h, 'F')
  }
  doc.setFontSize(9)
  doc.setTextColor(40)
  for (const t of textes) {
    doc.setFont('helvetica', t.gras ? 'bold' : 'normal')
    doc.text(t.texte, t.x, t.y, { align: t.align })
    if (t.pastille) {
      const largeur = doc.getTextWidth(t.texte)
      doc.setFillColor(SERIES[t.pastille].couleur)
      doc.rect(t.align === 'right' ? t.x - largeur - 13 : t.x + largeur + 5, t.y - 7, 8, 8, 'F')
    }
  }
  cloturePdf(doc, entete, bas, codeBarres)
  return doc.output('blob')
}

/** La pyramide en PNG, pour Word. */
function pyramideEnImage(pyramide) {
  const echelle = 3
  const largeur = 640
  const rangee = Math.min(22, 560 / Math.max(1, pyramide.rangees.length))
  const { barres, textes, bas } = mettreEnPage(pyramide, { x: 0, y: 4, largeur, rangee })
  const canvas = document.createElement('canvas')
  canvas.width = largeur * echelle
  canvas.height = Math.ceil(bas + 4) * echelle
  const ctx = canvas.getContext('2d')
  ctx.scale(echelle, echelle)
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, largeur, bas + 4)
  for (const b of barres) {
    ctx.fillStyle = SERIES[b.serie].couleur
    ctx.fillRect(b.x, b.y, b.l, b.h)
  }
  for (const t of textes) {
    ctx.font = `${t.gras ? 'bold ' : ''}11px Arial, Helvetica, sans-serif`
    ctx.textAlign = t.align
    ctx.fillStyle = '#282828'
    ctx.fillText(t.texte, t.x, t.y)
    if (t.pastille) {
      const l = ctx.measureText(t.texte).width
      ctx.fillStyle = SERIES[t.pastille].couleur
      ctx.fillRect(t.align === 'right' ? t.x - l - 13 : t.x + l + 5, t.y - 8, 8, 8)
    }
  }
  return { bytes: dataUrlVersBytes(canvas.toDataURL('image/png')), width: canvas.width, height: canvas.height }
}

export function genererPyramideWord({ entete, pyramide, annee, perimetre, codeBarres }) {
  return composerWord({
    entete,
    titre: `${TITRE_FR} — ${annee}`,
    titreEn: TITRE_EN,
    sousTitre: `${perimetre} — ${resume(pyramide)}`,
    corps: [paraCentre([imageWord(pyramideEnImage(pyramide), 640)])],
    codeBarres,
  })
}

export function genererPyramideExcel({ etablissement, pyramide, annee, perimetre }) {
  const titres = [etablissement, `Pyramide des âges — ${annee}`, perimetre].filter(Boolean)
  const ws = XLSX.utils.aoa_to_sheet([
    ...titres.map((t) => [t]),
    ['Âge', 'Garçons', 'Filles', 'Total'],
    ...pyramide.rangees.map((r) => [r.age, r.garcons, r.filles, r.garcons + r.filles]),
    ['TOTAL', pyramide.garcons, pyramide.filles, pyramide.total],
  ])
  ws['!cols'] = [12, 14, 14, 14].map((wch) => ({ wch }))
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, 'Pyramide des âges')
  return new Blob([XLSX.write(wb, { type: 'array', bookType: 'xlsx' })], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  })
}
