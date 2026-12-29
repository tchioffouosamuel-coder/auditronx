/** Octets bruts d'un data URL base64 (pour docx, qui veut des octets). */
export function dataUrlVersBytes(dataUrl) {
  const base64 = String(dataUrl).split(',')[1] || ''
  const binaire = atob(base64)
  const octets = new Uint8Array(binaire.length)
  for (let i = 0; i < binaire.length; i++) octets[i] = binaire.charCodeAt(i)
  return octets
}

function chargerElement(url) {
  return new Promise((resolve, reject) => {
    const img = new Image()
    img.crossOrigin = 'anonymous'
    img.onload = () => resolve(img)
    img.onerror = reject
    img.src = url
  })
}

/**
 * Charge une image (logo de l'établissement) et la ré-encode en PNG via un
 * canvas : jsPDF n'accepte que PNG/JPEG et docx que des octets, alors qu'un
 * logo peut arriver en WebP. On renvoie à la fois le data URL (jsPDF) et les
 * octets (docx), plus les dimensions. `null` si l'image est absente ou illisible.
 */
export async function chargerImagePng(url) {
  if (!url) return null
  try {
    const img = await chargerElement(url)
    const canvas = document.createElement('canvas')
    canvas.width = img.naturalWidth || 1
    canvas.height = img.naturalHeight || 1
    canvas.getContext('2d').drawImage(img, 0, 0)
    const dataUrl = canvas.toDataURL('image/png')
    return { dataUrl, bytes: dataUrlVersBytes(dataUrl), width: canvas.width, height: canvas.height }
  } catch {
    return null
  }
}
