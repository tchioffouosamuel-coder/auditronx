import bwipjs from 'bwip-js'
import { dataUrlVersBytes } from './image'

/**
 * Code PDF417 (code-barres 2D empilé) de la référence d'un document, rendu sur
 * un canvas. Renvoie le data URL (jsPDF) et les octets PNG (docx), avec ses
 * dimensions. `null` hors navigateur ou en cas d'échec d'encodage.
 */
export function codeBarres(texte) {
  if (typeof document === 'undefined') return null
  try {
    const canvas = document.createElement('canvas')
    bwipjs.toCanvas(canvas, {
      bcid: 'pdf417',
      text: String(texte || ' '),
      scale: 3,
      padding: 2,
      backgroundcolor: 'FFFFFF',
    })
    const dataUrl = canvas.toDataURL('image/png')
    return { dataUrl, bytes: dataUrlVersBytes(dataUrl), width: canvas.width, height: canvas.height }
  } catch {
    return null
  }
}
