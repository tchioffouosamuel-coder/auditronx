import { jsPDF } from 'jspdf'
import autoTable from 'jspdf-autotable'
import QRCode from 'qrcode'
import { formatDate } from '../datetime.js'
import { chargerImagePng } from './image.js'

const BLEU = [27, 48, 118]
const BLEU_CLAIR = [231, 238, 250]
const TURQUOISE = [0, 126, 138]
const ROUGE = [178, 42, 42]
const VIOLET = [99, 47, 111]
const TEXTE = [28, 35, 49]
const TIRET = '—'
const MARGE = 24

function valeur(value, repli = TIRET) {
  return value === null || value === undefined || value === '' ? repli : String(value)
}

function nombre(value) {
  if (value === null || value === undefined || value === '') return TIRET
  const number = Number(value)
  return Number.isFinite(number) ? number.toLocaleString('fr-FR', { maximumFractionDigits: 2 }) : String(value)
}

function numerique(value) {
  if (value === null || value === undefined || value === '') return null
  const text = String(value).replace(',', '.').replace(/[()]/g, '')
  const number = Number(text.match(/^-?\d+(?:\.\d+)?/)?.[0])
  return Number.isFinite(number) ? number : null
}

function rang(value, exAequo = false) {
  if (value === null || value === undefined || value === '') return TIRET
  return `${value}${Number(value) === 1 ? 'er' : 'e'}${exAequo ? ' ex æquo' : ''}`
}

function libelleDecisionClassique(decision) {
  return ({
    admis: 'Admis(e)',
    insuffisant: 'Travail insuffisant',
    admis_classe_superieure: 'Admis(e) en classe supérieure',
    redoublement: 'Redouble',
  })[decision] ?? decision
}

function libelleSexe(sexe) {
  const code = String(sexe ?? '').trim().toUpperCase()
  if (code === 'F') return 'Female / Féminin'
  if (code === 'M') return 'Male / Masculin'
  return sexe
}

function cleLigne(ligne) {
  return String(ligne.classe_discipline_id ?? ligne.code ?? ligne.id ?? ligne.intitule ?? ligne.nom ?? '')
}

function indexLignes(lignes) {
  return Object.fromEntries((lignes ?? []).map((ligne) => [cleLigne(ligne), ligne]))
}

function indexHistorique(historique, inscriptionId) {
  return Object.fromEntries(
    Object.entries(historique ?? {}).map(([periode, bulletins]) => {
      const bulletin = (bulletins ?? []).find((item) => String(item.inscription_id) === String(inscriptionId))
      return [periode, indexLignes(bulletin?.lignes)]
    }),
  )
}

function moyenneTrimestre(page, ligne, trimestre) {
  const duBulletin = page.historique?.[trimestre]?.[cleLigne(ligne)]
  const periode = Number(page.periode)
  if (page.annuel) return ligne.moyennes_trimestres?.[trimestre] ?? ligne.notes?.[trimestre] ?? null
  if (periode === trimestre) return ligne.moyenne ?? ligne.note_finale
  return duBulletin?.moyenne ?? duBulletin?.note_finale ?? null
}

function statistiquesSexe(bulletins) {
  let garcons = 0
  let filles = 0
  for (const bulletin of bulletins ?? []) {
    const sexe = String(bulletin.eleve?.sexe ?? '').trim().toLowerCase()
    if (['m', 'masculin', 'male', 'garçon', 'garcon'].includes(sexe)) garcons++
    if (['f', 'féminin', 'feminin', 'female', 'fille'].includes(sexe)) filles++
  }
  return { garcons, filles }
}

function normaliserClassique(donnees) {
  const annuels = donnees.periode === 'annuel'
  const periode = annuels ? 3 : Number(donnees.periode)
  const sexes = statistiquesSexe(donnees.bulletins)

  return (donnees.bulletins ?? []).map((bulletin) => ({
    systeme: 'classique',
    inscriptionId: bulletin.inscription_id,
    periode,
    annuel: annuels,
    annee: donnees.annee_scolaire,
    classe: donnees.classe ?? {},
    effectif: bulletin.effectif_classe ?? donnees.effectif,
    garcons: sexes.garcons,
    filles: sexes.filles,
    eleve: bulletin.eleve ?? {},
    statut: bulletin.statut_inscription,
    lignes: (bulletin.lignes ?? []).map((ligne) => ({
      ...ligne,
      key: cleLigne(ligne),
      intitule: ligne.nom ?? ligne.code,
      noteFinale: ligne.moyenne,
      moyenneUea: ligne.evaluations?.[0],
      noteIntegratrice: ligne.evaluations?.[1],
      evaluations: ligne.evaluations ?? [],
      coefficient: ligne.coefficient,
      totalPondere: ligne.total,
      noteMin: ligne.min,
      noteMax: ligne.max,
      classement: ligne.rang_matiere,
      appreciation: ligne.mention,
      enseignant: ligne.enseignant,
      competence: '',
      bloc: ligne.departement || 'Matières générales / General subjects',
    })),
    historique: indexHistorique(donnees.historique, bulletin.inscription_id),
    resume: {
      moyenne: bulletin.moyenne_generale,
      rang: rang(bulletin.rang, bulletin.ex_aequo),
      moyenneClasse: bulletin.moyenne_classe,
      moyenneMax: bulletin.moyenne_max,
      moyenneMin: bulletin.moyenne_min,
      totalPoints: bulletin.total_points,
      totalCoefficients: bulletin.total_coefficients,
      mention: bulletin.mention,
      decision: libelleDecisionClassique(bulletin.decision_proposee),
      credits: bulletin.total_coefficients,
      absencesNonJustifiees: bulletin.absences_non_justifiees,
      absencesJustifiees: bulletin.absences_justifiees,
      sanctions: bulletin.sanctions,
      observation: bulletin.observation,
      competences: '',
      validation: '',
    },
    bareme: donnees.bareme ?? {},
    specialite: donnees.classe?.specialite,
    photoUrl: bulletin.eleve?.photo_url,
    matricule: bulletin.eleve?.matricule_national,
    dateNaissance: bulletin.eleve?.date_naissance ? formatDate(bulletin.eleve.date_naissance) : '',
    lieuNaissance: bulletin.eleve?.lieu_naissance,
  }))
}

function normaliserApc({ pages, historique = [] }) {
  return (pages ?? []).map((page) => {
    const sexes = statistiquesSexe(pages)
    const resume = page.synthese ?? {}
    const lignes = (page.blocs ?? []).flatMap((bloc) =>
      (bloc.lignes ?? []).map((ligne) => ({
        ...ligne,
        key: cleLigne(ligne),
        bloc: bloc.libelle,
        noteFinale: ligne.note_finale,
        coefficient: ligne.credit,
        noteMin: null,
        noteMax: null,
        classement: null,
        totalPondere: ligne.total_pondere,
        appreciation: ligne.mention,
        enseignant: ligne.enseignant,
        moyenneUea: ligne.moyenne_uea,
        noteIntegratrice: ligne.note_integratrice,
        competence: ligne.sanction,
      })),
    )
    const historiqueEleve = Object.fromEntries(
      Object.entries(historique).map(([trimestre, historiques]) => {
        const bulletin = (historiques ?? []).find(
          (item) => String(item.inscription_id) === String(page.inscription_id),
        )
        const lignesHistoriques = (bulletin?.blocs ?? []).flatMap((bloc) => bloc.lignes ?? [])
        return [trimestre, indexLignes(lignesHistoriques)]
      }),
    )

    return {
      systeme: 'apc',
      inscriptionId: page.inscription_id,
      periode: page.annuel ? 3 : Number(page.trimestre),
      annuel: Boolean(page.annuel),
      annee: page.annee,
      classe: page.classe ?? {},
      effectif: page.effectif,
      garcons: sexes.garcons,
      filles: sexes.filles,
      eleve: page.eleve ?? {},
      statut: page.statuts?.[page.statut],
      lignes,
      historique: historiqueEleve,
      resume: {
        moyenne: resume.moyenne,
        rang: resume.rang,
        moyenneClasse: resume.moyenne_classe,
        moyenneMax: resume.moyenne_max,
        moyenneMin: resume.moyenne_min,
        totalPoints: null,
        totalCoefficients: page.pied?.credits,
        mention: page.pied?.mention,
        decision: page.pied?.decision,
        credits: page.pied?.credits,
        absencesNonJustifiees: resume.absences_non_justifiees,
        absencesJustifiees: resume.absences_justifiees,
        sanctions: resume.sanctions,
        observation: resume.observation,
        competences: page.pied?.competences,
        validation: resume.validation,
      },
      bareme: { seuil_reussite: page.seuil },
      specialite: page.classe?.specialite,
      photoUrl: page.eleve?.photo_url,
      matricule: page.eleve?.matricule,
      dateNaissance: page.eleve?.date_naissance,
      lieuNaissance: page.eleve?.lieu_naissance,
      legende: page.legende ?? [],
      positions: resume.positions ?? {},
      position: resume.position,
      decisions: resume.decisions ?? {},
      decisionsCochees: resume.decisions_cochees ?? [],
      validationCompetences: resume.validation,
      statutTexte: page.statuts?.[page.statut],
      specialiteTexte: page.classe?.specialite,
      observation: resume.observation,
      baremeUea: page.bareme_uea,
      baremeIntegratrice: page.bareme_integratrice,
      filigrane: page.filigrane,
    }
  })
}

async function imageCirculaire(dataUrl) {
  const image = new Image()
  image.src = dataUrl
  await image.decode()
  const canvas = document.createElement('canvas')
  canvas.width = 180
  canvas.height = 180
  const context = canvas.getContext('2d')
  context.beginPath()
  context.arc(90, 90, 88, 0, Math.PI * 2)
  context.clip()
  const cote = Math.min(image.naturalWidth, image.naturalHeight)
  const sx = (image.naturalWidth - cote) / 2
  const sy = (image.naturalHeight - cote) / 2
  context.drawImage(image, sx, sy, cote, cote, 0, 0, 180, 180)
  return canvas.toDataURL('image/png')
}

async function preparerRessources(pages) {
  return Promise.all(pages.map(async (page) => {
    const [photo] = await Promise.all([chargerImagePng(page.photoUrl)])
    const photoRonde = photo ? await imageCirculaire(photo.dataUrl) : null
    const periode = page.annuel ? 'ANNUEL' : `T${page.periode}`
    const qrValue = page.matricule
      ? `${page.annee ?? ''}|${periode}|${page.matricule}`
      : ''
    const qr = qrValue ? await QRCode.toDataURL(qrValue, { margin: 0, width: 160 }) : null
    return { ...page, photoRonde, qr }
  }))
}

function dessinerEntete(doc, entete, largeur) {
  const gauche = entete.gauche ?? []
  const droite = entete.droite ?? []
  const largeurColonne = 184

  const basColonnes = []
  for (const [lignes, x] of [[gauche, MARGE + 95], [droite, largeur - MARGE - 95]]) {
    let ligneY = 23
    lignes.forEach((ligne, index) => {
      doc.setFont('helvetica', index === 0 ? 'bold' : 'normal')
      doc.setFontSize(5.4)
      doc.setTextColor(...BLEU)
      const morceaux = doc.splitTextToSize(String(ligne), largeurColonne)
      doc.text(morceaux, x, ligneY, {
        align: 'center',
        maxWidth: largeurColonne,
      })
      ligneY += morceaux.length * 9
    })
    basColonnes.push(ligneY)
  }

  if (entete.logo?.dataUrl) {
    const image = entete.logo
    const w = 34
    const h = Math.min((image.height / image.width) * w || w, 38)
    doc.addImage(image.dataUrl, 'PNG', largeur / 2 - w / 2, 18, w, h)
  }

  const logoBas = entete.logo?.dataUrl
    ? 18 + Math.min((entete.logo.height / entete.logo.width) * 34 || 34, 38)
    : 0
  const bas = Math.max(...basColonnes, logoBas, 64)
  const contact = [entete.ville ? `Fait à ${entete.ville}` : '', entete.contact].filter(Boolean).join('  ·  ')
  if (contact) {
    doc.setFont('helvetica', 'italic')
    doc.setFontSize(5.5)
    doc.setTextColor(...VIOLET)
    doc.text(contact, largeur / 2, bas + 3, { align: 'center', maxWidth: largeur - MARGE * 2 })
  }
  doc.setDrawColor(...BLEU)
  doc.setLineWidth(0.9)
  doc.line(MARGE, bas + 8, largeur - MARGE, bas + 8)
  return bas + 35
}

function dessinerTitre(doc, page, largeur, y) {
  const libelle = page.annuel
    ? 'ANNUAL REPORT CARD'
    : `${['', '1st', '2nd', '3rd'][page.periode] ?? `TERM ${page.periode}`} TERM REPORT CARD`
  const terme = page.annuel ? 'ANNUEL' : `${page.periode}${page.periode === 1 ? 'er' : 'e'} TRIMESTRE`
  const francais = `BULLETIN DE NOTES DU ${terme} ${page.annee ?? ''}`.trim()

  doc.setFont('helvetica', 'bold')
  doc.setFontSize(8.5)
  doc.setTextColor(...BLEU)
  doc.text(libelle, MARGE + 4, y, { maxWidth: (largeur - MARGE * 2) / 2 - 8 })
  doc.setTextColor(...TURQUOISE)
  doc.text(francais, largeur - MARGE - 4, y, {
    align: 'right',
    maxWidth: (largeur - MARGE * 2) / 2 - 8,
  })
  return y + 20
}

function texteChamp(doc, libelle, contenu, x, y, maxWidth, couleur = ROUGE) {
  const prefixe = `${libelle} : `
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(5.6)
  doc.setTextColor(...TURQUOISE)
  const largeurPrefixe = doc.getTextWidth(prefixe)
  doc.text(prefixe, x, y, { maxWidth })
  doc.setFont('helvetica', 'bold')
  doc.setTextColor(...couleur)
  doc.text(valeur(contenu), x + largeurPrefixe, y, { maxWidth: Math.max(12, maxWidth - largeurPrefixe) })
}

function dessinerIdentite(doc, page, largeur, y) {
  const h = 68
  const w = largeur - MARGE * 2
  doc.setDrawColor(...BLEU)
  doc.setLineWidth(0.8)
  doc.setFillColor(255, 255, 255)
  doc.roundedRect(MARGE, y, w, h, 6, 6, 'FD')

  const imageX = MARGE + 8
  const imageY = y + 9
  if (page.photoRonde) {
    doc.addImage(page.photoRonde, 'PNG', imageX, imageY, 50, 50)
  } else {
    doc.setFillColor(...BLEU_CLAIR)
    doc.circle(imageX + 25, imageY + 25, 25, 'F')
    const initiales = String(page.eleve.nom_complet ?? '')
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((nom) => nom[0].toUpperCase())
      .join('')
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(10)
    doc.setTextColor(...BLEU)
    doc.text(initiales || '?', imageX + 25, imageY + 29, { align: 'center' })
  }

  const x1 = MARGE + 68
  const x2 = MARGE + 285
  const ligne = (index) => y + 12 + index * 10
  texteChamp(doc, "Student's name / Nom", page.eleve.nom_complet, x1, ligne(0), 208)
  texteChamp(doc, 'Born on / Né(e) le', page.dateNaissance, x1, ligne(1), 208)
  texteChamp(doc, 'At / À', page.lieuNaissance, x1, ligne(2), 208)
  texteChamp(doc, 'National ID / Matricule', page.matricule, x1, ligne(3), 208)
  texteChamp(doc, 'Gender / Sexe', libelleSexe(page.eleve.sexe), x1, ligne(4), 208)

  const effectif = `${page.garcons} garçons / ${page.filles} filles / ${valeur(page.effectif)}`
  const classe = [page.classe.code, page.classe.nom].filter(Boolean).join(' — ')
  texteChamp(doc, 'Class / Classe', classe, x2, ligne(0), 258, BLEU)
  texteChamp(doc, 'Enrollment / Effectif', effectif, x2, ligne(1), 258, BLEU)
  texteChamp(doc, 'Class master / Prof. principal', page.classMaster, x2, ligne(2), 258, BLEU)
  texteChamp(doc, 'Speciality / Série', page.specialite, x2, ligne(3), 258, BLEU)
  texteChamp(doc, 'Status / Statut', page.statut, x2, ligne(4), 258, BLEU)
  return y + h
}

function colonnesTable(page, largeurTable) {
  const uea = page.systeme === 'apc' ? `UEA /${page.baremeUea}` : null
  const integratrice = page.systeme === 'apc' ? `Épreuve int. /${page.baremeIntegratrice}` : null
  const coefficient = page.systeme === 'apc' ? 'Crédits' : 'Coef.'
  let colonnes
  if (page.annuel) {
    colonnes = [
      ['subject', 'Matière / Subject', 106],
      ['comp', 'Comp.', 0],
      ['t1', 'Moy. T1', 0],
      ['t2', 'Moy. T2', 0],
      ['t3', 'Moy. T3', 0],
      ['mean', 'Moy. annuelle', 0],
      ['coef', coefficient, 0],
      ['weighted', 'T × C', 0],
      ['grade', 'Cote / Grade', 0],
      ['min', 'Min.', 0],
      ['max', 'Max.', 0],
      ['rank', 'Rang', 0],
      ['observation', 'Obs. / Sign.', 42],
    ]
  } else if (page.periode === 1) {
    colonnes = [
      ['subject', 'Matière / Subject', 110],
      ['comp', 'Comp.', 0],
      ['eval1', uea ?? 'Eval. 1', 0],
      ['eval2', integratrice ?? 'Eval. 2', 0],
      ['mean', 'Moy. T1', 0],
      ['coef', coefficient, 0],
      ['weighted', 'T × C', 0],
      ['grade', 'Cote / Grade', 0],
      ['min', 'Min.', 0],
      ['max', 'Max.', 0],
      ['rank', 'Rang', 0],
      ['observation', 'Obs. / Sign.', 45],
    ]
  } else if (page.periode === 2) {
    colonnes = [
      ['subject', 'Matière / Subject', 84],
      ['comp', 'Comp.', 0],
      ['t1', 'Moy. T1', 0],
      ['eval1', uea ?? 'Eval. 3', 0],
      ['eval2', integratrice ?? 'Eval. 4', 0],
      ['mean', 'Moy. T2', 0],
      ['provisional', 'Moy. annuelle\nprovisoire', 0],
      ['minimumT3', 'Min. à viser\nT3', 0],
      ['coef', coefficient, 0],
      ['weighted', 'T × C', 0],
      ['grade', 'Cote / Grade', 0],
      ['min', 'Min.', 0],
      ['max', 'Max.', 0],
      ['rank', 'Rang', 0],
      ['observation', 'Obs. / Sign.', 39],
    ]
  } else {
    colonnes = [
      ['subject', 'Matière / Subject', 84],
      ['comp', 'Comp.', 0],
      ['t1', 'Moy. T1', 0],
      ['t2', 'Moy. T2', 0],
      ['eval1', uea ?? 'Eval. 5', 0],
      ['eval2', integratrice ?? 'Eval. 6', 0],
      ['mean', 'Moy. T3', 0],
      ['annualMean', 'Moy. annuelle', 0],
      ['coef', 'Coef.', 0],
      ['weighted', 'T × C', 0],
      ['grade', 'Cote / Grade', 0],
      ['min', 'Min.', 0],
      ['max', 'Max.', 0],
      ['rank', 'Rang', 0],
      ['observation', 'Obs. / Sign.', 39],
    ]
  }

  const flexible = colonnes.filter((colonne) => colonne[2] === 0)
  const restant = largeurTable - colonnes.reduce((total, colonne) => total + colonne[2], 0)
  flexible.forEach((colonne) => { colonne[2] = restant / flexible.length })
  return colonnes
}

function valeurCellule(page, ligne, key) {
  const terme = (n) => moyenneTrimestre(page, ligne, n)
  const evaluation = ligne.evaluations ?? []
  const moyenne = numerique(ligne.noteFinale)
  const points = numerique(ligne.totalPondere)

  switch (key) {
    case 'subject':
      return [ligne.intitule, ligne.enseignant].filter(Boolean).join('\n')
    case 'comp':
      return valeur(ligne.competence, '')
    case 'eval1':
      return valeur(ligne.moyenneUea ?? evaluation[0], '')
    case 'eval2':
      return valeur(ligne.noteIntegratrice ?? evaluation[1], '')
    case 't1':
      return nombre(terme(1))
    case 't2':
      return nombre(terme(2))
    case 't3':
      return nombre(terme(3))
    case 'mean':
      return nombre(ligne.noteFinale)
    case 'provisional': {
      const terms = [terme(1), terme(2)].map(numerique).filter((value) => value !== null)
      return terms.length ? nombre(terms.reduce((total, value) => total + value, 0) / terms.length) : TIRET
    }
    case 'minimumT3': {
      if (page.systeme !== 'classique') return TIRET
      const terms = [terme(1), terme(2)].map(numerique)
      const threshold = numerique(page.bareme.seuil_reussite)
      if (terms.some((value) => value === null) || threshold === null) return TIRET
      const minimum = threshold * 3 - terms[0] - terms[1]
      return minimum <= 0 ? '0' : minimum > 20 ? '>20' : nombre(minimum)
    }
    case 'annualMean': {
      const terms = [terme(1), terme(2), terme(3)].map(numerique).filter((value) => value !== null)
      return terms.length ? nombre(terms.reduce((total, value) => total + value, 0) / terms.length) : nombre(moyenne)
    }
    case 'coef':
      return valeur(ligne.coefficient)
    case 'weighted':
      return points === null ? TIRET : nombre(points)
    case 'grade':
      return valeur(ligne.appreciation)
    case 'min':
      return nombre(ligne.noteMin)
    case 'max':
      return nombre(ligne.noteMax)
    case 'rank':
      return rang(ligne.classement)
    case 'observation':
      return ''
    default:
      return ''
  }
}

function lignesTableau(page, colonnes) {
  const groupes = new Map()
  for (const ligne of page.lignes) {
    const groupe = ligne.bloc || 'Matières / Subjects'
    if (!groupes.has(groupe)) groupes.set(groupe, [])
    groupes.get(groupe).push(ligne)
  }

  const lignes = []
  for (const [groupe, matieres] of groupes) {
    lignes.push([{
      content: groupe,
      colSpan: colonnes.length,
      styles: { fillColor: BLEU_CLAIR, textColor: BLEU, fontStyle: 'bold', minCellHeight: 8 },
    }])

    let totalPoints = 0
    let totalCoefficients = 0
    let pointsDisponibles = false
    for (const matiere of matieres) {
      lignes.push(colonnes.map(([key]) => valeurCellule(page, matiere, key)))
      const coef = numerique(matiere.coefficient)
      const points = numerique(matiere.totalPondere)
      if (coef !== null && coef > 0 && !String(matiere.coefficient).startsWith('(')) totalCoefficients += coef
      if (points !== null) {
        totalPoints += points
        pointsDisponibles = true
      }
    }

    const sousTotal = Array(colonnes.length).fill('')
    sousTotal[0] = { content: `Sous-total / Subtotal (${matieres.length})`, styles: { fontStyle: 'bold' } }
    const indexCoef = colonnes.findIndex(([key]) => key === 'coef')
    const indexPoints = colonnes.findIndex(([key]) => key === 'weighted')
    if (indexCoef >= 0) sousTotal[indexCoef] = { content: nombre(totalCoefficients), styles: { fontStyle: 'bold' } }
    if (indexPoints >= 0 && pointsDisponibles) {
      sousTotal[indexPoints] = { content: nombre(totalPoints), styles: { fontStyle: 'bold' } }
    }
    lignes.push(sousTotal)
  }
  return lignes
}

function dessinerTableau(doc, page, largeur, y) {
  const largeurTable = largeur - MARGE * 2
  const colonnes = colonnesTable(page, largeurTable)
  autoTable(doc, {
    head: [colonnes.map((colonne) => colonne[1])],
    body: lignesTableau(page, colonnes),
    startY: y,
    theme: 'grid',
    margin: { left: MARGE, right: MARGE, top: y, bottom: 18 },
    rowPageBreak: 'avoid',
    styles: {
      font: 'helvetica',
      fontSize: 4.6,
      cellPadding: 1.15,
      minCellHeight: 8,
      overflow: 'linebreak',
      lineColor: BLEU,
      lineWidth: 0.3,
      textColor: TEXTE,
      valign: 'middle',
    },
    headStyles: { fillColor: BLEU, textColor: 255, fontStyle: 'bold', halign: 'center', minCellHeight: 17 },
    alternateRowStyles: { fillColor: [250, 251, 253] },
    columnStyles: Object.fromEntries(colonnes.map((colonne, index) => [
      index,
      { cellWidth: colonne[2], halign: index === 0 ? 'left' : 'center' },
    ])),
    didParseCell: (data) => {
      if (data.section === 'body' && data.column.index === 0) {
        data.cell.styles.fontStyle = 'bold'
      }
    },
  })
  return doc.lastAutoTable.finalY
}

function boite(doc, x, y, w, h, titre, lignes, couleur = BLEU) {
  doc.setDrawColor(...BLEU)
  doc.setLineWidth(0.55)
  doc.setFillColor(255, 255, 255)
  doc.roundedRect(x, y, w, h, 4, 4, 'FD')
  doc.setFillColor(...BLEU_CLAIR)
  doc.roundedRect(x + 0.5, y + 0.5, w - 1, 13, 3.5, 3.5, 'F')
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(5.4)
  doc.setTextColor(...couleur)
  doc.text(titre, x + 5, y + 9)
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(5.2)
  doc.setTextColor(...TEXTE)
  let ligneY = y + 22
  const maxLignes = Math.max(1, Math.floor((h - 26) / 8))
  for (const contenu of lignes.slice(0, maxLignes)) {
    const parts = doc.splitTextToSize(String(contenu), w - 10)
    doc.text(parts.slice(0, 2), x + 5, ligneY)
    ligneY += Math.max(8, parts.slice(0, 2).length * 6)
  }
}

function dessinerSynthese(doc, page, largeur, y) {
  const w = (largeur - MARGE * 2 - 15) / 4
  const s = page.resume
  const boxes = [
    {
      title: 'SUBJECT PERFORMANCE / RÉSULTATS',
      lines: [
        `Moyenne / Average : ${nombre(s.moyenne)} / ${page.systeme === 'apc' ? '100' : '20'}`,
        `Rang / Position : ${valeur(s.rang)}`,
        `Mention / Grade : ${valeur(s.mention)}`,
        ...(page.systeme === 'classique' ? [`Total points : ${nombre(s.totalPoints)}`] : []),
      ],
    },
    {
      title: 'CLASS PROFILE / PROFIL CLASSE',
      lines: [
        `Effectif / Enrollment : ${valeur(page.effectif)}`,
        `Garçons / Boys : ${page.garcons}   Filles / Girls : ${page.filles}`,
        `Moyenne classe : ${nombre(s.moyenneClasse)}`,
        `Min. / Max. : ${nombre(s.moyenneMin)} / ${nombre(s.moyenneMax)}`,
      ],
    },
    {
      title: 'WORK / TRAVAIL',
      lines: [
        ...(page.systeme === 'classique'
          ? [`Total points : ${nombre(s.totalPoints)}`]
          : [`Modules / Modules : ${page.lignes.length}`]),
        `Total coefficients / crédits : ${valeur(s.totalCoefficients)}`,
        `Spécialité / Série : ${valeur(page.specialite)}`,
        `Année : ${valeur(page.annee)}`,
      ],
    },
    {
      title: 'YEAR STATUS / BILAN',
      lines: [
        `Décision / Decision : ${valeur(s.decision)}`,
        `Crédits / Coefficients : ${valeur(s.credits)}`,
        `Compétences / Skills : ${valeur(s.competences)}`,
        `Statut / Status : ${valeur(page.statut)}`,
      ],
    },
  ]
  boxes.forEach((item, index) => boite(doc, MARGE + index * (w + 5), y, w, 64, item.title, item.lines))
  return y + 70
}

function dessinerPanneaux(doc, page, largeur, y, hauteur) {
  const ecart = 6
  const w = (largeur - MARGE * 2 - ecart * 2) / 3
  const hauteurHaut = Math.min(76, Math.max(60, hauteur * 0.36))
  const ameliorer = page.lignes
    .filter((ligne) => {
      const note = numerique(ligne.noteFinale)
      const seuil = numerique(page.bareme.seuil_reussite)
      return note !== null && seuil !== null && note < seuil
    })
    .sort((a, b) => (numerique(a.noteFinale) ?? 0) - (numerique(b.noteFinale) ?? 0))
    .slice(0, 5)
    .map((ligne) => `${valeur(ligne.intitule)} : ${nombre(ligne.noteFinale)}`)

  boite(
    doc,
    MARGE,
    y,
    w,
    hauteurHaut,
    'SUBJECTS TO REINFORCE / MATIÈRES À RENFORCER',
    ameliorer.length ? ameliorer : ['Aucune matière sous le seuil de réussite renseigné.'],
    ROUGE,
  )

  const competences = [
    page.resume.competences ? `Compétences : ${page.resume.competences}` : '',
    page.resume.validation ? `Validation : ${page.resume.validation}` : '',
    page.legende?.length ? `Cote : ${page.legende.join(' · ')}` : '',
    page.positions && page.position ? `Position : ${page.positions[page.position] ?? page.position}` : '',
  ].filter(Boolean)
  const assiduite = [
    `Absences justifiées : ${valeur(page.resume.absencesJustifiees, '0')} h`,
    `Absences non justifiées : ${valeur(page.resume.absencesNonJustifiees, '0')} h`,
    `Sanctions : ${valeur(page.resume.sanctions)}`,
  ]
  boite(doc, MARGE + w + ecart, y, w, hauteurHaut, 'ATTENDANCE / ASSIDUITÉ', assiduite, VIOLET)
  boite(
    doc,
    MARGE + (w + ecart) * 2,
    y,
    w,
    hauteurHaut,
    'COMPETENCIES / COMPÉTENCES',
    competences.length
      ? competences
      : [page.systeme === 'apc'
          ? 'Évaluation des compétences non renseignée.'
          : 'Résultats par matière sur 20.'],
    TURQUOISE,
  )

  const largeurTotale = largeur - MARGE * 2
  const yBas = y + hauteurHaut + ecart
  const hauteurBas = hauteur - hauteurHaut - ecart
  const largeurDecision = 118
  doc.setDrawColor(...BLEU)
  doc.setLineWidth(0.55)
  doc.setFillColor(255, 255, 255)
  doc.roundedRect(MARGE, yBas, largeurTotale, hauteurBas, 4, 4, 'FD')
  doc.setFillColor(...BLEU_CLAIR)
  doc.roundedRect(MARGE + 0.5, yBas + 0.5, largeurTotale - 1, 13, 3.5, 3.5, 'F')
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(5.4)
  doc.setTextColor(...BLEU)
  doc.text('GENERAL OBSERVATIONS / OBSERVATIONS GÉNÉRALES', MARGE + 5, yBas + 9)
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(5.2)
  doc.setTextColor(...TEXTE)
  const largeurCommentaires = largeurTotale - largeurDecision - 12
  const observation = page.resume.observation || TIRET
  doc.text(
    doc.splitTextToSize(`Observation : ${observation}`, largeurCommentaires).slice(0, 4),
    MARGE + 5,
    yBas + 23,
  )
  doc.setDrawColor(190, 197, 208)
  doc.setLineWidth(0.3)
  const lignesEcriture = Math.max(1, Math.floor((hauteurBas - 32) / 12))
  for (let index = 0; index < lignesEcriture; index++) {
    const ligneY = yBas + 34 + index * 12
    if (ligneY < yBas + hauteurBas - 4) {
      doc.line(MARGE + 5, ligneY, MARGE + largeurCommentaires, ligneY)
    }
  }

  const decisionX = MARGE + largeurTotale - largeurDecision
  doc.setDrawColor(...BLEU)
  doc.roundedRect(decisionX, yBas + 18, largeurDecision - 5, hauteurBas - 23, 3, 3, 'S')
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(5.3)
  doc.setTextColor(...ROUGE)
  doc.text('DECISION / DÉCISION', decisionX + (largeurDecision - 5) / 2, yBas + 29, { align: 'center' })
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(5)
  doc.setTextColor(...TEXTE)
  const decisionTexte = page.decisions && Object.keys(page.decisions).length
    ? Object.entries(page.decisions)
      .map(([key, libelle]) => `${page.decisionsCochees.includes(key) ? '[X]' : '[ ]'} ${libelle}`)
      .join('\n')
    : `Décision proposée : ${valeur(page.resume.decision)}`
  doc.text(doc.splitTextToSize(decisionTexte, largeurDecision - 15).slice(0, 5), decisionX + 5, yBas + 39)
  if (page.qr) {
    doc.addImage(page.qr, 'PNG', decisionX + largeurDecision - 44, yBas + hauteurBas - 43, 34, 34)
  }
  return y + hauteur
}

function dessinerSignatures(doc, entete, page, largeur, hauteur) {
  const centres = [MARGE + 77, largeur / 2, largeur - MARGE - 77]
  const libelles = [
    ['Signature du parent', 'Parent’s signature'],
    ['Professeur principal', 'Class master'],
    [entete.chef || entete.signataire || 'Chef d’établissement', 'Principal'],
  ]
  const y = hauteur - 27
  libelles.forEach(([fr, en], index) => {
    doc.setDrawColor(125, 133, 148)
    doc.setLineWidth(0.4)
    doc.line(centres[index] - 48, y - 12, centres[index] + 48, y - 12)
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(5.7)
    doc.setTextColor(...BLEU)
    doc.text(fr, centres[index], y, { align: 'center', maxWidth: 145 })
    doc.setFont('helvetica', 'italic')
    doc.setFontSize(5.2)
    doc.setTextColor(90)
    doc.text(en, centres[index], y + 7, { align: 'center' })
  })
  if (entete.ville) {
    doc.setFont('helvetica', 'italic')
    doc.setFontSize(5)
    doc.setTextColor(100)
    doc.text(`${entete.ville}, ${page.annee ?? ''}`, largeur - MARGE, hauteur - 6, { align: 'right' })
  }
}

async function genererPages({ entete, pages }) {
  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  const largeur = doc.internal.pageSize.getWidth()
  const hauteur = doc.internal.pageSize.getHeight()
  const pagesPreparees = await preparerRessources(pages)

  pagesPreparees.forEach((page, index) => {
    if (index > 0) doc.addPage()

    let y = dessinerEntete(doc, entete, largeur)
    y = dessinerTitre(doc, page, largeur, y)
    y = dessinerIdentite(doc, page, largeur, y + 2) + 7
    y = dessinerTableau(doc, page, largeur, y)
    y = dessinerSynthese(doc, page, largeur, y + 6)
    const margePied = 42
    const hauteurPanneaux = Math.max(90, Math.min(250, hauteur - margePied - y - 40))
    y = dessinerPanneaux(doc, page, largeur, y + 2, hauteurPanneaux)
    dessinerSignatures(doc, entete, page, largeur, hauteur)
  })

  return doc.output('blob')
}

/** Génère les bulletins classiques à partir des notes et snapshots exposés en JSON. */
export async function genererBulletinsClassiquesPdf({ entete, donnees }) {
  return genererPages({ entete, pages: normaliserClassique(donnees) })
}

/** Génère les bulletins APC à partir des pages et snapshots exposés en JSON. */
export async function genererBulletinsApcPdf({ entete, pages, historique = {} }) {
  return genererPages({ entete, pages: normaliserApc({ pages, historique }) })
}
