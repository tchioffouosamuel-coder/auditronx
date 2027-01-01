const VERT = [9, 117, 81]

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
  doc.setDrawColor(...VERT)
  doc.setLineWidth(1)
  doc.line(m, bas + 6, w - m, bas + 6)
  return bas + 22
}
