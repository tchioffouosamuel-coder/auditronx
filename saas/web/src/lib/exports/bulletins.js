import { jsPDF } from 'jspdf'
import autoTable from 'jspdf-autotable'
import QRCode from 'qrcode'
import bwipjs from 'bwip-js'
import { formatDate } from '../datetime.js'
import { chargerImagePng } from './image.js'

const BLEU = [27, 48, 118]
const BLEU_CLAIR = [231, 238, 250]
const BLEU_TOTAL = [141, 179, 226]
const TURQUOISE = [0, 126, 138]
const ROUGE = [178, 42, 42]
const VIOLET = [99, 47, 111]
const TEXTE = [28, 35, 49]
const TIRET = '—'
const MARGE = 24
const LARGEUR_RAPPEL = 300

function valeur(value, repli = TIRET) {
  return value === null || value === undefined || value === '' ? repli : String(value)
}

function nombre(value) {
  if (value === null || value === undefined || value === '') return TIRET
  const number = Number(value)
  if (!Number.isFinite(number)) return String(value)
  // Helvetica (jsPDF) n'a pas l'espace fine insécable de fr-FR : elle s'imprimait « / ».
  return number.toLocaleString('fr-FR', { maximumFractionDigits: 2 }).replace(/[\u202f\u00a0]/g, ' ')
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

function rappelsClassiques(donnees) {
  const parTrimestre = { ...(donnees.historique ?? {}) }
  const trimestreCourant = Number(donnees.periode)
  if (Number.isInteger(trimestreCourant) && trimestreCourant >= 1 && trimestreCourant <= 3) {
    parTrimestre[String(trimestreCourant)] = donnees.bulletins ?? []
  }

  const parInscription = new Map()
  for (const [trimestre, bulletins] of Object.entries(parTrimestre)) {
    const eleves = (bulletins ?? []).map((bulletin) => ({
      bulletin,
      evaluations: [0, 1].map((index) => {
        let points = 0
        let coefficients = 0
        for (const ligne of bulletin.lignes ?? []) {
          const note = numerique(ligne.evaluations?.[index])
          const coefficient = numerique(ligne.coefficient)
          if (note === null || coefficient === null || coefficient <= 0 || String(ligne.coefficient).startsWith('(')) continue
          points += note * coefficient
          coefficients += coefficient
        }
        return coefficients ? Math.round((points / coefficients) * 100) / 100 : null
      }),
    }))
    const rangs = [new Map(), new Map()]

    for (let index = 0; index < 2; index++) {
      const classes = eleves
        .filter((eleve) => eleve.evaluations[index] !== null)
        .sort((a, b) => b.evaluations[index] - a.evaluations[index])
      for (let debut = 0; debut < classes.length;) {
        let fin = debut + 1
        while (fin < classes.length && classes[fin].evaluations[index] === classes[debut].evaluations[index]) fin++
        const position = rang(debut + 1, fin - debut > 1)
        for (let i = debut; i < fin; i++) {
          rangs[index].set(String(classes[i].bulletin.inscription_id), position)
        }
        debut = fin
      }
    }

    for (const eleve of eleves) {
      const id = String(eleve.bulletin.inscription_id)
      const rappel = {
        ev1: {
          moyenne: eleve.evaluations[0],
          rang: rangs[0].get(id),
          anj: eleve.bulletin.absences_non_justifiees ?? 0,
          aj: eleve.bulletin.absences_justifiees ?? 0,
        },
        ev2: {
          moyenne: eleve.evaluations[1],
          rang: rangs[1].get(id),
          anj: eleve.bulletin.absences_non_justifiees ?? 0,
          aj: eleve.bulletin.absences_justifiees ?? 0,
        },
      }
      parInscription.set(id, { ...parInscription.get(id), [trimestre]: rappel })
    }
  }
  return parInscription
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

// Barème des cotes et appréciations, sur 20.
const BAREME = [
  [18, 'A+', 'CTBA'], [16, 'A', 'CTBA'], [15, 'B+', 'CBA'], [14, 'B', 'CBA'],
  [12, 'C+', 'CA'], [10, 'C', 'CMA'], [0, 'D', 'CNA'],
]
const noteSur = (page) => (page.systeme === 'apc' ? 100 : 20)

function evaluer(page, note) {
  const n = numerique(note)
  if (n === null) return { cote: TIRET, appreciation: TIRET }
  const sur20 = Math.round((n * 20 / noteSur(page)) * 100) / 100
  const [, cote, appreciation] = BAREME.find(([min]) => sur20 >= min) ?? BAREME.at(-1)
  return { cote, appreciation }
}

// Taux de réussite : valeurs de l'API si fournies, sinon calcul sur les bulletins générés.
function reussite(moyennes, seuil, admis, classes) {
  if (admis != null && classes) return { admis: Number(admis), classes: Number(classes) }
  const valides = moyennes.map(numerique).filter((m) => m !== null)
  return { admis: valides.filter((m) => m >= seuil).length, classes: valides.length }
}

function normaliserClassique(donnees) {
  const annuels = donnees.periode === 'annuel'
  const periode = annuels ? 3 : Number(donnees.periode)
  const sexes = statistiquesSexe(donnees.bulletins)
  const rappels = rappelsClassiques(donnees)

  const moyennes = (donnees.bulletins ?? []).map((b) => b.moyenne_generale)

  return (donnees.bulletins ?? []).map((bulletin) => ({
    systeme: 'classique',
    reussite: reussite(moyennes, numerique(donnees.bareme?.seuil_reussite) ?? 10, donnees.nombre_admis, donnees.nombre_classes),
    rappel: { ...(rappels.get(String(bulletin.inscription_id)) ?? {}), ...(bulletin.rappel ?? {}) },
    trimestres: Object.fromEntries(Object.entries(donnees.historique ?? {}).map(([t, liste]) => {
      const b = (liste ?? []).find((item) => String(item.inscription_id) === String(bulletin.inscription_id))
      return [t, b ? { moyenne: b.moyenne_generale, rang: rang(b.rang, b.ex_aequo), anj: b.absences_non_justifiees, aj: b.absences_justifiees } : null]
    })),
    filigrane: donnees.filigrane,
    urlVerification: bulletin.url_verification,
    inscriptionId: bulletin.inscription_id,
    periode,
    annuel: annuels,
    annee: donnees.annee_scolaire,
    classe: donnees.classe ?? {},
    effectif: bulletin.effectif_classe ?? donnees.effectif,
    garcons: donnees.garcons ?? sexes.garcons,
    filles: donnees.filles ?? sexes.filles,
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
        noteMin: ligne.min ?? null,
        noteMax: ligne.max ?? null,
        classement: ligne.rang_matiere ?? ligne.rang ?? null,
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

    const trimestres = Object.fromEntries(Object.entries(historique).map(([t, liste]) => {
      const b = (liste ?? []).find((item) => String(item.inscription_id) === String(page.inscription_id))
      const sy = b?.synthese
      return [t, sy ? { moyenne: sy.moyenne, rang: sy.rang, anj: sy.absences_non_justifiees, aj: sy.absences_justifiees } : null]
    }))

    return {
      systeme: 'apc',
      reussite: reussite((pages ?? []).map((p) => p.synthese?.moyenne), numerique(page.seuil) ?? 50, resume.nombre_admis, resume.nombre_classes),
      rappel: page.rappel ?? {},
      trimestres,
      urlVerification: page.url_verification,
      inscriptionId: page.inscription_id,
      periode: page.annuel ? 3 : Number(page.trimestre),
      annuel: Boolean(page.annuel),
      annee: page.annee,
      classe: page.classe ?? {},
      effectif: page.effectif,
      garcons: page.garcons ?? sexes.garcons,
      filles: page.filles ?? sexes.filles,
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
    return { ...page, photoRonde }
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
      doc.setFontSize(6.4)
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
    doc.setFontSize(6.5)
    doc.setTextColor(...VIOLET)
    doc.text(contact, largeur / 2, bas + 3, { align: 'center', maxWidth: largeur - MARGE * 2 })
  }
  doc.setDrawColor(...BLEU)
  doc.setLineWidth(0.9)
  doc.line(MARGE, bas + 8, largeur - MARGE, bas + 8)
  return bas + 30
}

function dessinerTitre(doc, page, largeur, y) {
  const libelle = page.annuel
    ? 'ANNUAL REPORT CARD'
    : `${['', '1st', '2nd', '3rd'][page.periode] ?? `TERM ${page.periode}`} TERM REPORT CARD`
  const terme = page.annuel ? 'ANNUEL' : `${page.periode}${page.periode === 1 ? 'er' : 'e'} TRIMESTRE`
  const francais = `BULLETIN DE NOTES DU ${terme} ${page.annee ?? ''}`.trim()

  doc.setFontSize(12.5)
  doc.setFont('helvetica', 'bold')
  doc.setTextColor(...BLEU)
  doc.text(libelle, largeur / 2, y, { align: 'center' })
  doc.setFont('helvetica', 'bolditalic')
  doc.setTextColor(0, 0, 0)
  doc.text(francais, largeur / 2, y + 15, { align: 'center' })
  return y + 34
}

function texteChamp(doc, libelle, contenu, x, y, maxWidth, couleur = ROUGE) {
  const prefixe = `${libelle} : `
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(6.6)
  doc.setTextColor(...TURQUOISE)
  const largeurPrefixe = doc.getTextWidth(prefixe)
  doc.text(prefixe, x, y, { maxWidth })
  doc.setFont('helvetica', 'bold')
  doc.setTextColor(...couleur)
  doc.text(valeur(contenu), x + largeurPrefixe, y, { maxWidth: Math.max(12, maxWidth - largeurPrefixe) })
}

// QR vectoriel : URL de vérification signée si l'API la fournit, sinon résumé du bulletin.
// Contenu commun au code QR et au PDF417.
function contenuVerification(page) {
  return page.urlVerification ?? [
    page.eleve.nom_complet, page.matricule, page.classe.code, page.annee,
    page.annuel ? 'Annuel' : `T${page.periode}`, `Moy ${nombre(page.resume.moyenne)}/${noteSur(page)}`,
  ].filter(Boolean).join(' | ')
}

function dessinerQr(doc, page, x, y, taille) {
  const contenu = contenuVerification(page)
  const { modules } = QRCode.create(contenu, { errorCorrectionLevel: 'M' })
  const pas = taille / modules.size
  doc.setFillColor(0, 0, 0)
  for (let l = 0; l < modules.size; l++) {
    for (let c = 0; c < modules.size; c++) {
      if (modules.get(l, c)) doc.rect(x + c * pas, y + l * pas, pas + 0.05, pas + 0.05, 'F')
    }
  }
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
  texteChamp(doc, 'Class / Classe', classe, x2, ligne(0), 192, BLEU)
  texteChamp(doc, 'Enrollment / Effectif', effectif, x2, ligne(1), 192, BLEU)
  texteChamp(doc, 'Class master / Prof. principal', page.classMaster, x2, ligne(2), 192, BLEU)
  texteChamp(doc, 'Speciality / Série', page.specialite, x2, ligne(3), 192, BLEU)
  texteChamp(doc, 'Status / Statut', page.statut, x2, ligne(4), 192, BLEU)
  dessinerQr(doc, page, largeur - MARGE - 60, y + 7, 54)
  return y + h
}

const LARGEURS = {
  subject: 150, comp: 22, eval1: 31, eval2: 36, t1: 30, t2: 30, t3: 30, mean: 40, annualMean: 40,
  provisional: 40, minimumT3: 32, coef: 28, weighted: 32, grade: 28, rank: 31, min: 25, max: 25,
  appr: 30, observation: 39,
}

function colonnesTable(page, largeurTable) {
  const apc = page.systeme === 'apc'
  const ev = (n) => (apc ? null : `EV${n}`)
  const uea = apc ? `UEA /${page.baremeUea}` : null
  const integratrice = apc ? `Épreuve int. /${page.baremeIntegratrice}` : null
  const periode = page.annuel ? 'annuel' : page.periode
  const notes = {
    annuel: [['t1', 'Moy. T1'], ['t2', 'Moy. T2'], ['t3', 'Moy. T3'], ['mean', 'MOY. AN.']],
    1: [['eval1', uea ?? ev(1)], ['eval2', integratrice ?? ev(2)], ['mean', 'MOY.']],
    2: [['t1', 'Moy. T1'], ['eval1', uea ?? ev(3)], ['eval2', integratrice ?? ev(4)], ['mean', 'MOY.'],
      ['provisional', 'Moy. an.\nprov.'], ['minimumT3', 'Min. à\nviser T3']],
    3: [['t1', 'Moy. T1'], ['t2', 'Moy. T2'], ['eval1', uea ?? ev(5)], ['eval2', integratrice ?? ev(6)],
      ['mean', 'MOY.'], ['annualMean', 'Moy. an.']],
  }[periode]
  const colonnes = [
    ['subject', 'MATIÈRES / SUBJECTS\nEnseignants / Teachers'],
    ...(apc ? [['comp', 'Comp.']] : []),
    ...notes,
    ['coef', apc ? 'Créd.' : 'Coef.'],
    ['weighted', 'M × C'],
    ['grade', 'Cote\nGrade'],
    ['rank', 'Rang\nPos.'],
    ['min', 'Min.'],
    ['max', 'Max.'],
    ['appr', 'Appr.\nRem.'],
    ['observation', 'Sign.'],
  ]
  const total = colonnes.reduce((somme, [key]) => somme + LARGEURS[key], 0)
  return colonnes.map(([key, titre]) => [key, titre, LARGEURS[key] * largeurTable / total])
}

function valeurCellule(page, ligne, key) {
  const terme = (n) => moyenneTrimestre(page, ligne, n)
  const evaluation = ligne.evaluations ?? []
  const moyenne = numerique(ligne.noteFinale)
  const points = numerique(ligne.totalPondere)

  switch (key) {
    case 'subject':
      return [String(ligne.intitule ?? '').toLocaleUpperCase('fr-FR'), ligne.enseignant].filter(Boolean).join('\n')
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
      return evaluer(page, ligne.noteFinale).cote
    case 'appr':
      return evaluer(page, ligne.noteFinale).appreciation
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

function libelleTotal(groupe) {
  const libelle = String(groupe).toLocaleUpperCase('fr-FR')
  return libelle.startsWith('TOTAL') ? libelle : `TOTAL ${libelle}`
}

function lignesTableau(page, colonnes) {
  const groupes = new Map()
  for (const ligne of page.lignes) {
    const groupe = ligne.bloc || 'Matières / Subjects'
    if (!groupes.has(groupe)) groupes.set(groupe, [])
    groupes.get(groupe).push(ligne)
  }

  const indexCoef = colonnes.findIndex(([key]) => key === 'coef')
  const styleTotal = { fillColor: BLEU_TOTAL, textColor: BLEU, fontStyle: 'bold', halign: 'center' }

  const lignes = []
  for (const [groupe, matieres] of groupes) {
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

    // Ligne de total du module : libellé fusionné jusqu'à la colonne des crédits.
    const total = [{ content: libelleTotal(groupe), colSpan: indexCoef, styles: styleTotal }]
    colonnes.slice(indexCoef).forEach(([key]) => {
      let content = ''
      if (key === 'coef') content = nombre(totalCoefficients)
      if (key === 'weighted' && pointsDisponibles) content = nombre(totalPoints)
      total.push({ content, styles: styleTotal })
    })
    lignes.push(total)
  }
  return lignes
}

function dessinerTableau(doc, page, largeur, y) {
  const largeurTable = largeur - MARGE * 2
  const colonnes = colonnesTable(page, largeurTable)
  const maxEval = { eval1: page.baremeUea ?? 20, eval2: page.baremeIntegratrice ?? 20 }
  autoTable(doc, {
    head: [colonnes.map((colonne) => colonne[1])],
    body: lignesTableau(page, colonnes),
    startY: y,
    theme: 'grid',
    margin: { left: MARGE, right: MARGE, top: 24, bottom: 18 },
    rowPageBreak: 'avoid',
    styles: {
      font: 'helvetica', fontSize: 6, cellPadding: 1.1, minCellHeight: 9, overflow: 'linebreak',
      lineColor: BLEU, lineWidth: 0.35, textColor: TEXTE, valign: 'middle',
    },
    // Traits blancs : chaque colonne de l'en-tête est nettement séparée.
    headStyles: {
      fillColor: BLEU, textColor: 255, fontStyle: 'bold', halign: 'center', minCellHeight: 20,
      lineColor: [255, 255, 255], lineWidth: 0.8, fontSize: 5.8,
    },
    alternateRowStyles: { fillColor: [249, 249, 252] },
    columnStyles: Object.fromEntries(colonnes.map((colonne, index) => [
      index,
      { cellWidth: colonne[2], halign: index === 0 ? 'left' : 'center' },
    ])),
    didParseCell: (data) => {
      const key = colonnes[data.column.index][0]
      if (['eval1', 'eval2', 'mean', 'rank', 't1', 't2', 't3', 'provisional', 'annualMean', 'minimumT3'].includes(key)) {
        data.cell.styles.fontSize = data.section === 'head' ? 6.8 : 8
        data.cell.styles.fontStyle = 'bold'
      }
      if (data.section !== 'body') return
      if (data.cell.colSpan > 1) {
        data.cell.styles.halign = 'center'
        return
      }
      if (key === 'subject') {
        const [nom, enseignant] = String(data.cell.raw).split('\n')
        doc.setFont('helvetica', 'bold')
        doc.setFontSize(6)
        const lignesNom = doc.splitTextToSize(nom, colonnes[0][2] - 4)
        data.cell.text = enseignant ? [...lignesNom, enseignant] : lignesNom
        data.cell.nbNom = lignesNom.length
        data.cell.styles.fontStyle = 'bold'
      }
      const note = numerique(data.cell.raw)
      const sur = maxEval[key] ?? (['mean', 't1', 't2', 't3'].includes(key) ? noteSur(page) : null)
      if (sur && note !== null && note < sur / 2) data.cell.styles.textColor = ROUGE
    },
    willDrawCell: (data) => {
      if (data.section === 'body' && data.cell.nbNom) {
        data.cell.contenu = data.cell.text
        data.cell.text = []
      }
    },
    didDrawCell: (data) => {
      const { contenu, nbNom, x, y: haut, height } = data.cell
      if (!contenu) return
      const interligne = 6.6
      let ligneY = haut + (height - contenu.length * interligne) / 2 + 4.9
      contenu.forEach((texte, i) => {
        doc.setFont('helvetica', i < nbNom ? 'bold' : 'italic')
        doc.setFontSize(i < nbNom ? 6 : 5.6)
        doc.setTextColor(...TEXTE)
        doc.text(texte, x + 2, ligneY)
        ligneY += interligne
      })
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
  doc.setFontSize(6.4)
  doc.setTextColor(...couleur)
  doc.text(titre, x + 5, y + 9)
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(6.2)
  doc.setTextColor(...TEXTE)
  const interligne = 7.5
  let ligneY = y + 22
  for (const contenu of lignes) {
    const place = Math.floor((y + h - 4 - ligneY) / interligne) + 1
    if (place < 1) break
    const parts = doc.splitTextToSize(String(contenu), w - 10).slice(0, place)
    doc.text(parts, x + 5, ligneY, { lineHeightFactor: interligne / 6.2 })
    ligneY += parts.length * interligne + 0.5
  }
}

function dessinerSynthese(doc, page, largeur, y) {
  const ecart = 6
  const total = largeur - MARGE * 2 - ecart
  const s = page.resume
  const h = 84
  const wR = total * 0.55
  const w = total - wR
  const position = page.position ? page.positions?.[page.position] ?? page.position : ''

  // Résultats : moyenne et rang en grand, puis crédits, décision et compétences.
  boite(doc, MARGE, y, wR, h, 'SUBJECT PERFORMANCE / RÉSULTATS', [])
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(10)
  doc.setTextColor(...BLEU)
  doc.text(`Moyenne : ${nombre(s.moyenne)} / ${noteSur(page)}`, MARGE + 5, y + 26)
  doc.text(`Rang : ${valeur(s.rang)}`, MARGE + wR - 5, y + 26, { align: 'right' })
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(6.2)
  doc.setTextColor(...TEXTE)
  let ligneY = y + 37
  for (const texte of [
    `Mention / Grade : ${valeur(s.mention ?? evaluer(page, s.moyenne).cote)}`,
    `Somme des crédits / coefficients : ${valeur(s.totalCoefficients)}`,
    `Décision / Decision : ${valeur(s.decision)}`,
    `Compétences / Skills : ${valeur(s.competences)}`,
    `Position : ${valeur(position)}`,
  ]) {
    const parts = doc.splitTextToSize(texte, wR - 10).slice(0, 2)
    doc.text(parts, MARGE + 5, ligneY)
    ligneY += parts.length * 7.4 + 0.6
  }

  const { admis, classes } = page.reussite
  const taux = classes ? `${nombre(Math.round(admis * 1000 / classes) / 10)} % (${admis}/${classes})` : TIRET
  boite(doc, MARGE + wR + ecart, y, w, h, 'CLASS PROFILE / PROFIL CLASSE', [
    `Effectif / Enrollment : ${valeur(page.effectif)}`,
    `Garçons / Boys : ${page.garcons}   Filles / Girls : ${page.filles}`,
    `Moyenne classe : ${nombre(s.moyenneClasse)}`,
    `Taux de réussite : ${taux}`,
    `Moyenne premier : ${nombre(s.moyenneMax)}`,
    `Moyenne dernier : ${nombre(s.moyenneMin)}`,
  ])
  return y + h
}

function dessinerPanneaux(doc, page, largeur, y) {
  const ecart = 6
  const w = (largeur - MARGE * 2 - LARGEUR_RAPPEL - ecart * 2) / 2
  const h = 77
  const ameliorer = page.lignes
    .filter((ligne) => {
      const note = numerique(ligne.noteFinale)
      const seuil = numerique(page.bareme.seuil_reussite)
      return note !== null && seuil !== null && note < seuil
    })
    .sort((a, b) => (numerique(a.noteFinale) ?? 0) - (numerique(b.noteFinale) ?? 0))
    .slice(0, 5)
    .map((ligne) => `${valeur(ligne.intitule)} : ${nombre(ligne.noteFinale)}`)

  boite(doc, MARGE, y, w, h, 'À RENFORCER / REINFORCE',
    ameliorer.length ? ameliorer : ['Aucune matière sous le seuil de réussite renseigné.'], ROUGE)
  boite(doc, MARGE + w + ecart, y, w, h, 'ATTENDANCE / ASSIDUITÉ', [
    `Absences justifiées : ${valeur(page.resume.absencesJustifiees, '0')} h`,
    `Absences non justifiées : ${valeur(page.resume.absencesNonJustifiees, '0')} h`,
    `Sanctions : ${valeur(page.resume.sanctions)}`,
  ], VIOLET)
  return y + h
}

function dessinerLegendes(doc, page, largeur, y) {
  doc.setFont('helvetica', 'normal')
  doc.setFontSize(5.6)
  doc.setTextColor(...TEXTE)
  const lignes = []
  if (page.systeme === 'apc') {
    lignes.push(
      'FR : CTBA = Compét. très bien acquises ; CBA = Compét. bien acquises ; CA = Compét. acquises ; CMA = Compét. moyennement acquises ; CNA = Compét. non acquises',
      'EN : CVWA = Compet. Very Well Acquired ; CWA = Compet. Well Acquired ; CA = Compet. Acquired ; CAA = Compet. Averagely Acquired ; CNA = Compet. Not Acquired',
    )
  }
  lignes.push('Cotes / Grades : A+ 18–20 ; A 16–<18 ; B+ 15–<16 ; B 14–<15 ; C+ 12–<14 ; C 10–<12 ; D 0–<10 (/20)')
  lignes.forEach((ligne, i) => {
    // « < » et « – » existent dans Helvetica ; le texte tient sur la largeur utile.
    doc.text(ligne, largeur / 2, y + 7 + i * 7, { align: 'center' })
  })
  return y + 7 * lignes.length + 4
}

function dessinerRappel(doc, page, largeur, y) {
  const cellule = (t, cle) => {
    const api = page.rappel?.[t]?.[cle]
    let donnees = api
    if (!donnees && cle === 'trim') {
      donnees = !page.annuel && page.periode === t
        ? { moyenne: page.resume.moyenne, rang: page.resume.rang, anj: page.resume.absencesNonJustifiees ?? 0, aj: page.resume.absencesJustifiees ?? 0 }
        : page.trimestres?.[t]
    }
    return [nombre(donnees?.moyenne), valeur(donnees?.rang), valeur(donnees?.anj), valeur(donnees?.aj)]
  }
  const groupe = { lineColor: [255, 255, 255] }
  autoTable(doc, {
    startY: y,
    margin: { left: largeur - MARGE - LARGEUR_RAPPEL },
    tableWidth: LARGEUR_RAPPEL,
    theme: 'grid',
    pageBreak: 'avoid',
    head: [
      [{ content: 'RAPPEL DES MOYENNES', colSpan: 13 }],
      [{ content: '', rowSpan: 2 }, ...[1, 2, 3].map((t) => ({ content: `Tr. ${t}`, colSpan: 4 }))],
      [1, 2, 3].flatMap(() => ['Moy.', 'Rg', 'ANJ', 'AJ']),
    ],
    body: [['EV1', 'ev1'], ['EV2', 'ev2'], ['Trim.', 'trim']].map(([libelle, cle]) =>
      [libelle, ...[1, 2, 3].flatMap((t) => cellule(t, cle))]),
    styles: { fontSize: 5.8, cellPadding: 1, halign: 'center', valign: 'middle', lineColor: BLEU, lineWidth: 0.35, textColor: TEXTE, minCellHeight: 15.5 },
    headStyles: { ...groupe, fillColor: BLEU, textColor: 255, fontStyle: 'bold', lineWidth: 0.6, minCellHeight: 10 },
    columnStyles: { 0: { cellWidth: 24, fontStyle: 'bold', fillColor: BLEU_CLAIR } },
    didParseCell: (d) => {
      if (d.section === 'body' && d.column.index > 0) {
        const colonneRappel = (d.column.index - 1) % 4
        if (colonneRappel === 0) {
          d.cell.styles.fontSize = 8
          d.cell.styles.fontStyle = 'bold'
        } else if (colonneRappel === 1) {
          d.cell.styles.fontSize = 7.4
          d.cell.styles.fontStyle = 'bold'
        }
      }
    },
  })
  return doc.lastAutoTable.finalY
}

function dessinerVisas(doc, largeur, y) {
  const titres = ['VISA PARENT / PARENT VISA', 'VISA PROF. PRINC. / CLASS MASTER', 'VISA CHEF ÉTAB. / PRINCIPAL VISA']
  const w = (largeur - MARGE * 2) / titres.length
  const h = 66
  titres.forEach((titre, i) => {
    const x = MARGE + i * w
    doc.setDrawColor(...BLEU)
    doc.setLineWidth(0.6)
    doc.rect(x, y, w, h)
    doc.setFillColor(...BLEU)
    doc.rect(x, y, w, 12, 'F')
    doc.setDrawColor(255, 255, 255)
    if (i > 0) doc.line(x, y, x, y + 12)
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(6)
    doc.setTextColor(255, 255, 255)
    doc.text(titre, x + w / 2, y + 8, { align: 'center' })
  })
  return y + h
}

function dessinerFiligrane(doc, page, entete, largeur) {
  const texte = (typeof page.filigrane === 'string' && page.filigrane)
    || page.filigrane?.texte || entete.gauche?.at(-1)
  if (!texte) return
  const hauteur = doc.internal.pageSize.getHeight()
  doc.saveGraphicsState()
  doc.setGState(doc.GState({ opacity: 0.07 }))
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(40)
  doc.setFontSize(Math.min(48, 40 * 620 / doc.getTextWidth(texte)))
  doc.setTextColor(...BLEU)
  // Centrage manuel : align 'center' ne se combine pas bien avec la rotation.
  const demi = doc.getTextWidth(texte) / 2
  const a = (50 * Math.PI) / 180
  doc.text(texte, largeur / 2 - demi * Math.cos(a), hauteur / 2 + demi * Math.sin(a), { angle: 50 })
  doc.restoreGraphicsState()
}

// Pied de page : PDF417 centré, puis mention de génération.
function dessinerPiedDePage(doc, page, largeur, dateGeneration) {
  const hauteur = doc.internal.pageSize.getHeight()
  const [{ pixs, pixx, pixy }] = bwipjs.raw('pdf417', contenuVerification(page), { columns: 8, eclevel: 2 })
  const w = 180
  const h = 22
  const x = (largeur - w) / 2
  const y = hauteur - 36
  const pasX = w / pixx
  const pasY = h / pixy
  doc.setFillColor(0, 0, 0)
  for (let l = 0; l < pixy; l++) {
    let debut = -1
    // Les modules noirs voisins sont fusionnés : PDF plus léger et sans liserés.
    for (let c = 0; c <= pixx; c++) {
      const noir = c < pixx && pixs[l * pixx + c]
      if (noir && debut < 0) debut = c
      if (!noir && debut >= 0) {
        doc.rect(x + debut * pasX, y + l * pasY, (c - debut) * pasX, pasY + 0.05, 'F')
        debut = -1
      }
    }
  }
  doc.setFont('helvetica', 'italic')
  doc.setFontSize(6)
  doc.setTextColor(...TEXTE)
  doc.text(`Bulletin généré par Auditron le ${dateGeneration}`, largeur / 2, hauteur - 7, { align: 'center' })
}

async function genererPages({ entete, pages }) {
  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  const largeur = doc.internal.pageSize.getWidth()
  const pagesPreparees = await preparerRessources(pages)
  const maintenant = new Date()
  const dateGeneration = entete.dateGeneration
    ?? `${maintenant.toLocaleDateString('fr-FR')} à ${maintenant.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}`

  pagesPreparees.forEach((page, index) => {
    if (index > 0) doc.addPage()
    const premierePage = doc.getNumberOfPages()

    let y = dessinerEntete(doc, entete, largeur)
    y = dessinerTitre(doc, page, largeur, y)
    y = dessinerIdentite(doc, page, largeur, y + 2) + 7
    y = dessinerTableau(doc, page, largeur, y)
    // Bas de page (synthèse, panneaux, légendes, visas) : on le garde groupé.
    if (y + 5 + 84 + 4 + 77 + 25 + 66 > doc.internal.pageSize.getHeight() - 40) {
      doc.addPage()
      y = 24
    }
    y = dessinerSynthese(doc, page, largeur, y + 5)
    const hautRangee = y + 4
    const basPanneaux = dessinerPanneaux(doc, page, largeur, hautRangee)
    const basRappel = dessinerRappel(doc, page, largeur, hautRangee)
    y = dessinerLegendes(doc, page, largeur, Math.max(basPanneaux, basRappel))
    dessinerVisas(doc, largeur, y)
    dessinerFiligrane(doc, page, entete, largeur)
    for (let numero = premierePage; numero <= doc.getNumberOfPages(); numero++) {
      doc.setPage(numero)
      dessinerPiedDePage(doc, page, largeur, dateGeneration)
    }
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
