import { jsPDF } from 'jspdf'
import QRCode from 'qrcode'
import { chargerEntete } from './entete'
import { chargerImagePng } from './image'
import { codeBarres } from './codebarres'

/**
 * Cartes d'identité scolaire, générées côté navigateur (§photos & carte
 * scolaire). Une planche A4 portrait de cartes « badge » (2 colonnes × 4
 * lignes), chaque carte portant l'en-tête de l'établissement (logo + nom), la
 * photo, l'identité, un QR code et un code-barres PDF417 de la référence.
 *
 * Réutilise le socle d'export existant : `chargerEntete` (logo + nom de
 * l'établissement), `chargerImagePng` (ré-encodage des photos), `codeBarres`
 * (PDF417), et le paquet `qrcode`. Vert de marque identique à generateurs.js.
 *
 * Chaque `carte` est une forme normalisée par l'appelant, indépendante du
 * modèle (élève ou candidat libre) :
 *   { nom_complet, reference, referenceLabel, contexte, naissance, sexe, photo_url }
 */

const VERT = [9, 117, 81]

// Géométrie de la planche, en points (unité jsPDF 'pt').
const MARGE = 30
const COLS = 2
const LIGNES = 4
const ESPACE_X = 18
const ESPACE_Y = 16

/** Charge en parallèle (mais plafonné) les PNG des photos présentes. */
async function prechargerPhotos(cartes, maj) {
  const images = new Map()
  const avecPhoto = cartes.filter((c) => c.photo_url)
  for (let i = 0; i < avecPhoto.length; i++) {
    const c = avecPhoto[i]
    maj?.(0.05 + (0.45 * i) / (avecPhoto.length || 1), 'Chargement des photos…')
    images.set(c, await chargerImagePng(c.photo_url))
  }
  return images
}

function dessinerPhoto(doc, img, x, y, w, h) {
  doc.setDrawColor(200)
  doc.setFillColor(244, 246, 242)
  doc.rect(x, y, w, h, 'FD')
  if (!img) {
    doc.setTextColor(170)
    doc.setFontSize(7)
    doc.text('Sans photo', x + w / 2, y + h / 2, { align: 'center', baseline: 'middle' })
    return
  }
  // Recadrage « cover » : jsPDF n'offre pas de rognage, on met l'image à
  // l'échelle qui remplit le cadre (la plus grande des deux), le léger débord
  // étant masqué par le cadre redessiné par-dessus les bords.
  const echelle = Math.max(w / img.width, h / img.height)
  const dw = img.width * echelle
  const dh = img.height * echelle
  doc.addImage(img.dataUrl, 'PNG', x + (w - dw) / 2, y + (h - dh) / 2, dw, dh)
  // Re-cadre par-dessus pour masquer un éventuel débord.
  doc.setDrawColor(200)
  doc.rect(x, y, w, h)
}

function dessinerCarte(doc, carte, x, y, cw, ch, nomEtablissement, logo, qrDataUrl) {
  // Cadre.
  doc.setDrawColor(VERT[0], VERT[1], VERT[2])
  doc.setLineWidth(1)
  doc.roundedRect(x, y, cw, ch, 6, 6, 'S')

  // Bandeau d'en-tête.
  const bandeau = 26
  doc.setFillColor(VERT[0], VERT[1], VERT[2])
  doc.roundedRect(x, y, cw, bandeau, 6, 6, 'F')
  doc.rect(x, y + bandeau - 6, cw, 6, 'F')
  let texteX = x + 6
  if (logo) {
    const lh = 16
    const lw = Math.min((logo.width / logo.height) * lh || lh, 20)
    doc.addImage(logo.dataUrl, 'PNG', x + 5, y + (bandeau - lh) / 2, lw, lh)
    texteX = x + 5 + lw + 4
  }
  doc.setTextColor(255)
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(7)
  doc.text(String(nomEtablissement || 'CARTE SCOLAIRE').toUpperCase(), texteX, y + 11, {
    maxWidth: cw - (texteX - x) - 6,
  })
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(6)
  doc.text('CARTE SCOLAIRE', texteX, y + 20, { maxWidth: cw - (texteX - x) - 6 })

  const corpsY = y + bandeau + 8
  const photoW = 58
  const photoH = 72
  dessinerPhoto(doc, carte.img, x + 6, corpsY, photoW, photoH)

  // Bloc identité à droite de la photo.
  const infoX = x + 6 + photoW + 8
  const infoLargeur = cw - (infoX - x) - 6
  let ty = corpsY + 8
  doc.setTextColor(20)
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(8.5)
  doc.splitTextToSize(carte.nom_complet || '—', infoLargeur).slice(0, 2).forEach((l) => {
    doc.text(l, infoX, ty)
    ty += 10
  })

  doc.setFont('helvetica', 'normal')
  doc.setFontSize(7)
  doc.setTextColor(60)
  const lignes = [
    carte.reference ? `${carte.referenceLabel || 'Réf.'} : ${carte.reference}` : null,
    carte.contexte || null,
    carte.naissance ? `Né(e) : ${carte.naissance}` : null,
    carte.sexe ? `Sexe : ${carte.sexe}` : null,
  ].filter(Boolean)
  ty += 2
  for (const l of lignes) {
    doc.splitTextToSize(l, infoLargeur).forEach((part) => {
      doc.text(part, infoX, ty)
      ty += 9
    })
  }

  // QR code en bas à droite.
  if (qrDataUrl) {
    const qr = 40
    doc.addImage(qrDataUrl, 'PNG', x + cw - qr - 6, y + ch - qr - 8, qr, qr)
  }

  // Code-barres PDF417 en bas, sous la photo.
  if (carte.barcode) {
    const bw = cw - 12 - 48
    const bh = Math.min((carte.barcode.height / carte.barcode.width) * bw, 18)
    doc.addImage(carte.barcode.dataUrl, 'PNG', x + 6, y + ch - bh - 8, bw, bh)
  }
}

/**
 * Construit le PDF des cartes et renvoie un Blob.
 *
 * @param {Array} cartes  formes normalisées (cf. en-tête du module)
 * @param {object} [options]
 * @param {(fraction:number, etape?:string)=>void} [maj]
 */
export async function genererCartesPdf(cartes, options = {}, maj) {
  maj?.(0.02, 'Préparation…')
  const entete = await chargerEntete()
  const nomEtablissement =
    options.etablissement || entete.droite?.[0] || entete.gauche?.[0] || ''

  const images = await prechargerPhotos(cartes, maj)

  // QR + code-barres de chaque carte (référence, ou nom à défaut).
  for (let i = 0; i < cartes.length; i++) {
    const c = cartes[i]
    maj?.(0.5 + (0.3 * i) / (cartes.length || 1), 'Codes…')
    c.img = images.get(c) ?? null
    const ref = c.reference || c.nom_complet || ' '
    try {
      c.qr = await QRCode.toDataURL(String(ref), { margin: 0, width: 160 })
    } catch {
      c.qr = null
    }
    c.barcode = codeBarres(ref)
  }

  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  const w = doc.internal.pageSize.getWidth()
  const h = doc.internal.pageSize.getHeight()
  const cw = (w - 2 * MARGE - (COLS - 1) * ESPACE_X) / COLS
  const ch = (h - 2 * MARGE - (LIGNES - 1) * ESPACE_Y) / LIGNES
  const parPage = COLS * LIGNES

  cartes.forEach((carte, i) => {
    maj?.(0.8 + (0.2 * i) / (cartes.length || 1), 'Mise en page…')
    const pos = i % parPage
    if (i > 0 && pos === 0) doc.addPage()
    const col = pos % COLS
    const ligne = Math.floor(pos / COLS)
    const x = MARGE + col * (cw + ESPACE_X)
    const y = MARGE + ligne * (ch + ESPACE_Y)
    dessinerCarte(doc, carte, x, y, cw, ch, nomEtablissement, entete.logo, carte.qr)
  })

  maj?.(1, 'Terminé')
  return doc.output('blob')
}

/** Date ISO (Y-m-d) → JJ/MM/AAAA, chaîne vide si absente/illisible. */
function formatNaissance(iso) {
  if (!iso) return ''
  const s = String(iso).slice(0, 10)
  const m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/)
  return m ? `${m[3]}/${m[2]}/${m[1]}` : s
}

/** Normalise un élève (liste /eleves) en carte. */
export function carteDepuisEleve(eleve) {
  const classe = eleve.inscriptions?.[0]?.classe
  return {
    nom_complet: eleve.nom_complet || `${eleve.nom ?? ''} ${eleve.prenoms ?? ''}`.trim(),
    reference: eleve.matricule_national || '',
    referenceLabel: 'Matricule',
    contexte: classe ? `Classe : ${classe.nom || classe.code}` : '',
    naissance: [formatNaissance(eleve.date_naissance), eleve.lieu_naissance].filter(Boolean).join(' à '),
    sexe: eleve.sexe || '',
    photo_url: eleve.photo_url || null,
  }
}

/** Normalise un candidat libre en carte. */
export function carteDepuisCandidat(candidat) {
  return {
    nom_complet: candidat.nom_complet || `${candidat.nom ?? ''} ${candidat.prenoms ?? ''}`.trim(),
    reference: candidat.numero_candidat || '',
    referenceLabel: 'N° candidat',
    contexte: [candidat.examen, candidat.serie].filter(Boolean).join(' • '),
    naissance: [formatNaissance(candidat.date_naissance), candidat.lieu_naissance].filter(Boolean).join(' à '),
    sexe: candidat.sexe || '',
    photo_url: candidat.photo_url || null,
  }
}
