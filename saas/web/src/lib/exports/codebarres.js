import JsBarcode from 'jsbarcode'
import { dataUrlVersBytes } from './image'

/**
 * Code-barres Code128 d'une référence de document, rendu sur un canvas.
 * Renvoie le data URL (jsPDF) et les octets PNG (docx), avec ses dimensions ;
 * la valeur est imprimée sous les barres. `null` hors navigateur.
 */
export function codeBarres(texte, { largeur = 1.6, hauteur = 46 } = {}) {
  if (typeof document === 'undefined') return null
  try {
    const canvas = document.createElement('canvas')
    JsBarcode(canvas, String(texte || ' '), {
      format: 'CODE128',
      width: largeur,
      height: hauteur,
      displayValue: true,
      fontSize: 13,
      textMargin: 2,
      margin: 8,
      background: '#ffffff',
      lineColor: '#000000',
    })
    const dataUrl = canvas.toDataURL('image/png')
    return { dataUrl, bytes: dataUrlVersBytes(dataUrl), width: canvas.width, height: canvas.height }
  } catch {
    return null
  }
}
