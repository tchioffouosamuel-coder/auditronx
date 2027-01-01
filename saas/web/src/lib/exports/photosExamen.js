import { jsPDF } from 'jspdf'
import { chargerImagePng } from './image'
import { zipper } from './generateurs'
import { nomFichierSafe } from './telecharger'

/**
 * Photos d'examen générées côté navigateur (§photos & carte scolaire), portées
 * du projet www/photos : chaque photo d'élève est posée sur un fond blanc et
 * étiquetée (date, nom, code d'examen), puis soit réunie en ZIP (une image par
 * élève), soit disposée en planche 4×4 imprimable (PDF).
 *
 * Les photos sont d'abord passées par `chargerImagePng` (qui les ré-encode en
 * dataURL via un canvas, neutralisant le cross-origin) : le canvas d'étiquetage
 * n'est donc jamais « tainted » et `toBlob` fonctionne.
 */

const BLEU = '#0000ff'

/** Charge une Image depuis un dataURL (même origine → pas de contamination canvas). */
function imageDepuisDataUrl(dataUrl) {
  return new Promise((resolve, reject) => {
    const img = new Image()
    img.onload = () => resolve(img)
    img.onerror = reject
    img.src = dataUrl
  })
}

/**
 * Fabrique une vignette étiquetée sur un canvas.
 * @param {string|null} dataUrl  photo ré-encodée, ou null (cadre « sans photo »)
 */
async function fabriquerVignette(dataUrl, { largeur, hauteur, hautTexte, basTexte, date, nom, exam, tDate, tNom, tExam }) {
  const cv = document.createElement('canvas')
  cv.width = largeur
  cv.height = hauteur
  const ctx = cv.getContext('2d')
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, largeur, hauteur)

  const zoneH = hauteur - hautTexte - basTexte
  if (dataUrl) {
    const el = await imageDepuisDataUrl(dataUrl)
    const r = Math.max(largeur / el.width, zoneH / el.height)
    const dw = el.width * r
    const dh = el.height * r
    ctx.save()
    ctx.beginPath()
    ctx.rect(0, hautTexte, largeur, zoneH)
    ctx.clip()
    ctx.drawImage(el, (largeur - dw) / 2, hautTexte + (zoneH - dh) / 2, dw, dh)
    ctx.restore()
  } else {
    ctx.fillStyle = '#999999'
    ctx.font = `${Math.round(tNom)}px Arial`
    ctx.textAlign = 'center'
    ctx.fillText('Sans photo', largeur / 2, hautTexte + zoneH / 2)
  }

  ctx.fillStyle = BLEU
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  if (date) {
    ctx.font = `${Math.round(tDate)}px Arial`
    ctx.fillText(date, largeur / 2, hautTexte / 2)
  }
  ctx.font = `bold ${Math.round(tNom)}px Arial`
  ctx.fillText((nom || '').toUpperCase(), largeur / 2, hauteur - basTexte + basTexte * 0.33, largeur - 8)
  if (exam) {
    ctx.font = `${Math.round(tExam)}px Arial`
    ctx.fillText(exam, largeur / 2, hauteur - basTexte * 0.3, largeur - 8)
  }

  return cv
}

/** Ligne d'examen d'une classe : « CODEEXAMEN CODEETAB » si classe d'examen, sinon le code classe. */
function ligneExam(classe, codeEtablissement) {
  if (classe?.est_classe_examen && classe?.code_examen) {
    return [classe.code_examen, codeEtablissement].filter(Boolean).join(' ').toUpperCase()
  }
  return (classe?.code || '').toUpperCase()
}

function canvasVersBlob(cv) {
  return new Promise((resolve) => cv.toBlob((b) => resolve(b), 'image/jpeg', 0.9))
}

const dateDuJour = () => new Date().toLocaleDateString('fr-FR')

/**
 * Photos étiquetées, une image par élève, réunies en ZIP.
 * @returns {Promise<Blob>}
 */
export async function genererPhotosEtiquetees(eleves, { classe, codeEtablissement }, maj) {
  const avecPhoto = eleves.filter((e) => e.photo_url)
  if (avecPhoto.length === 0) throw new Error('Aucune photo dans cette classe.')

  const date = dateDuJour()
  const exam = ligneExam(classe, codeEtablissement)
  const entries = []
  for (let i = 0; i < avecPhoto.length; i++) {
    const e = avecPhoto[i]
    maj?.((0.9 * i) / avecPhoto.length, `${e.nom_complet} (${i + 1}/${avecPhoto.length})`)
    const img = await chargerImagePng(e.photo_url)
    const cv = await fabriquerVignette(img?.dataUrl ?? null, {
      largeur: 800, hauteur: 1000, hautTexte: 100, basTexte: 100,
      date, nom: e.nom_complet, exam, tDate: 40, tNom: 36, tExam: 30,
    })
    const blob = await canvasVersBlob(cv)
    entries.push({ nom: `${nomFichierSafe(e.nom_complet)}.jpg`, blob })
  }
  maj?.(0.92, 'Compression…')
  return zipper(entries, (f) => maj?.(0.92 + 0.08 * f))
}

/**
 * Planche de vignettes 4×4 imprimables (PDF A4).
 * @returns {Promise<Blob>}
 */
export async function genererPlanche4x4(eleves, { classe, codeEtablissement }, maj) {
  const avecPhoto = eleves.filter((e) => e.photo_url)
  if (avecPhoto.length === 0) throw new Error('Aucune photo dans cette classe.')

  const date = dateDuJour()
  const exam = ligneExam(classe, codeEtablissement)
  const doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' })
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const marge = 10
  const cols = 4
  const gap = 4
  const cell = (w - 2 * marge - (cols - 1) * gap) / cols // ~44 mm
  const cellH = cell * 1.25
  let x = marge
  let y = marge
  let col = 0

  for (let i = 0; i < avecPhoto.length; i++) {
    const e = avecPhoto[i]
    maj?.((0.95 * i) / avecPhoto.length, `${e.nom_complet} (${i + 1}/${avecPhoto.length})`)
    const img = await chargerImagePng(e.photo_url)
    const cv = await fabriquerVignette(img?.dataUrl ?? null, {
      largeur: 302, hauteur: 378, hautTexte: 34, basTexte: 48,
      date, nom: e.nom_complet, exam, tDate: 22, tNom: 20, tExam: 18,
    })
    doc.setDrawColor(150)
    doc.rect(x, y, cell, cellH)
    doc.addImage(cv.toDataURL('image/jpeg', 0.9), 'JPEG', x, y, cell, cellH)

    col++
    if (col >= cols) {
      col = 0
      x = marge
      y += cellH + gap
      if (y + cellH > h - marge) {
        doc.addPage()
        y = marge
      }
    } else {
      x += cell + gap
    }
  }
  maj?.(1, 'Terminé')
  return doc.output('blob')
}
