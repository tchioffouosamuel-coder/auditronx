import { jsPDF } from 'jspdf'
import autoTable from 'jspdf-autotable'
import { formatDate } from '../datetime.js'
import { enTetePdf } from './entetePdf.js'

const BLEU = [31, 56, 100]
const BLEU_PALE = [238, 243, 250]
const GRIS = [238, 238, 238]
const TIRET = '—'

function texte(valeur, repli = TIRET) {
  return valeur === null || valeur === undefined || valeur === '' ? repli : String(valeur)
}

function nombre(valeur) {
  if (valeur === null || valeur === undefined || valeur === '') return TIRET
  return String(valeur).replace('.', ',')
}

function titre(doc, francais, anglais, y, largeur) {
  doc.setFont('helvetica', 'bold')
  doc.setFontSize(13)
  doc.setTextColor(...BLEU)
  doc.text(francais.toUpperCase(), largeur / 2, y, { align: 'center', maxWidth: largeur - 48 })
  doc.setFont('helvetica', 'bolditalic')
  doc.setFontSize(9)
  doc.setTextColor(70)
  doc.text(anglais, largeur / 2, y + 13, { align: 'center', maxWidth: largeur - 48 })
  return y + 22
}

function rang(valeur, exAequo = false) {
  if (valeur === null || valeur === undefined || valeur === '') return TIRET
  return `${valeur}${Number(valeur) === 1 ? 'er' : 'e'}${exAequo ? ' ex æquo' : ''}`
}

function piedSignature(doc, entete, y, largeur, marge) {
  const bas = Math.min(y + 20, doc.internal.pageSize.getHeight() - 32)
  const colonnes = [
    ['Signature du parent', 'Parent’s signature'],
    ['Professeur principal', 'Class master'],
    [entete.signataire || 'Chef d’établissement', 'Principal'],
  ]
  const centres = [marge + (largeur - 2 * marge) / 6, largeur / 2, largeur - marge - (largeur - 2 * marge) / 6]

  colonnes.forEach(([fr, en], i) => {
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(7.5)
    doc.setTextColor(35)
    doc.text(fr, centres[i], bas, { align: 'center' })
    doc.setFont('helvetica', 'italic')
    doc.setFontSize(7)
    doc.setTextColor(85)
    doc.text(en, centres[i], bas + 9, { align: 'center' })
  })
}

/** Bulletin classique : le serveur fournit les notes et statistiques déjà calculées. */
export function genererBulletinsClassiquesPdf({ entete, donnees }) {
  const doc = new jsPDF({ orientation: 'landscape', unit: 'pt', format: 'a4' })
  const largeur = doc.internal.pageSize.getWidth()
  const marge = 24
  const periode = donnees.periode === 'annuel' ? 'Bilan annuel' : `Trimestre ${donnees.periode}`
  const anglais = donnees.periode === 'annuel' ? 'ANNUAL REPORT CARD' : `TERM ${donnees.periode} REPORT CARD`
  const bulletins = donnees.bulletins ?? []

  bulletins.forEach((bulletin, index) => {
    if (index > 0) doc.addPage()

    let y = titre(doc, `Bulletin de notes — ${periode} ${donnees.annee_scolaire ?? ''}`, anglais, enTetePdf(doc, entete, largeur, marge), largeur)
    const classe = donnees.classe ?? {}
    const identite = [
      [
        { content: 'Élève / Student', styles: { fontStyle: 'bold', fillColor: GRIS } },
        { content: texte(bulletin.eleve?.nom_complet), colSpan: 3 },
        { content: 'Matricule / ID', styles: { fontStyle: 'bold', fillColor: GRIS } },
        { content: texte(bulletin.eleve?.matricule_national), colSpan: 2 },
      ],
      [
        { content: 'Né(e) le, à / Born on, at', styles: { fontStyle: 'bold', fillColor: GRIS } },
        { content: [bulletin.eleve?.date_naissance ? formatDate(bulletin.eleve.date_naissance) : '', bulletin.eleve?.lieu_naissance].filter(Boolean).join(' · ') || TIRET, colSpan: 3 },
        { content: 'Sexe / Gender', styles: { fontStyle: 'bold', fillColor: GRIS } },
        { content: texte(bulletin.eleve?.sexe), colSpan: 2 },
      ],
      [
        { content: 'Classe / Class', styles: { fontStyle: 'bold', fillColor: GRIS } },
        { content: [classe.code, classe.nom].filter(Boolean).join(' — ') || TIRET, colSpan: 3 },
        { content: 'Effectif / Enrolment', styles: { fontStyle: 'bold', fillColor: GRIS } },
        { content: texte(bulletin.effectif ?? donnees.effectif), colSpan: 2 },
      ],
    ]

    autoTable(doc, {
      body: identite,
      startY: y,
      theme: 'grid',
      margin: { left: marge, right: marge, bottom: 32 },
      styles: { fontSize: 7, cellPadding: 2, lineColor: [150, 150, 150], lineWidth: 0.4, textColor: 30 },
      columnStyles: { 0: { cellWidth: 82 }, 4: { cellWidth: 90 } },
    })
    y = doc.lastAutoTable.finalY + 8

    const annuel = donnees.periode === 'annuel'
    const evaluations = Number(donnees.bareme?.nombre_sequences) || 2
    const colonnes = annuel
      ? [
          'Matière / Subject',
          'Moy. T1',
          'Moy. T2',
          'Moy. T3',
          'Moyenne annuelle /20',
          'Coef.',
          'M × Coef',
          'Mention / Grade',
          'Rang / Pos.',
          'Min.',
          'Max.',
          'Enseignant / Teacher',
        ]
      : [
          'Matière / Subject',
          ...Array.from({ length: evaluations }, (_, i) => `Évaluation ${i + 1}\nEval. ${i + 1}`),
          'Moyenne /20',
          'Coef.',
          'M × Coef',
          'Mention / Grade',
          'Rang / Pos.',
          'Min.',
          'Max.',
          'Enseignant / Teacher',
        ]

    const lignes = (bulletin.lignes ?? []).map((ligne) => {
      const colonnesNotes = annuel
        ? [1, 2, 3].map((t) => nombre(ligne.moyennes_trimestres?.[t]))
        : Array.from({ length: evaluations }, (_, i) => nombre(ligne.evaluations?.[i]))
      return [
        texte(ligne.nom ?? ligne.code),
        ...colonnesNotes,
        nombre(ligne.moyenne),
        nombre(ligne.coefficient),
        nombre(ligne.total),
        texte(ligne.mention),
        rang(ligne.rang_matiere),
        nombre(ligne.min),
        nombre(ligne.max),
        texte(ligne.enseignant),
      ]
    })

    autoTable(doc, {
      head: [colonnes],
      body: lignes,
      startY: y,
      theme: 'grid',
      margin: { left: marge, right: marge, bottom: 32 },
      rowPageBreak: 'avoid',
      styles: { fontSize: 6, cellPadding: 1.7, overflow: 'linebreak', lineColor: [150, 150, 150], lineWidth: 0.4, textColor: 30 },
      headStyles: { fillColor: BLEU, textColor: 255, fontStyle: 'bold', halign: 'center', valign: 'middle' },
      alternateRowStyles: { fillColor: [248, 249, 251] },
      columnStyles: Object.fromEntries([
        [0, { cellWidth: annuel ? 126 : 120 }],
        ...Array.from({ length: colonnes.length - 2 }, (_, i) => [i + 1, { cellWidth: annuel ? 43 : 39, halign: 'center' }]),
        [colonnes.length - 1, { cellWidth: 'auto' }],
      ]),
    })
    y = doc.lastAutoTable.finalY + 7

    const seuil = donnees.bareme?.seuil_reussite
    const decisions = {
      admis: 'Admis(e)',
      insuffisant: 'Travail insuffisant',
      admis_classe_superieure: 'Admis(e) en classe supérieure',
      redoublement: 'Redouble',
    }
    const resumes = [
      [
        { content: 'Total points / Total marks', styles: { fontStyle: 'bold', fillColor: GRIS } },
        nombre(bulletin.total_points),
        { content: 'Total coefficients', styles: { fontStyle: 'bold', fillColor: GRIS } },
        nombre(bulletin.total_coefficients),
        { content: 'Moyenne générale / Average', styles: { fontStyle: 'bold', fillColor: GRIS } },
        `${nombre(bulletin.moyenne_generale)} / 20`,
      ],
      [
        { content: 'Rang / Position', styles: { fontStyle: 'bold', fillColor: GRIS } },
        `${rang(bulletin.rang, bulletin.ex_aequo)}${bulletin.effectif_classe ? ` / ${bulletin.effectif_classe}` : ''}`,
        { content: 'Mention / Grade', styles: { fontStyle: 'bold', fillColor: GRIS } },
        texte(bulletin.mention),
        { content: 'Décision / Decision', styles: { fontStyle: 'bold', fillColor: GRIS } },
        texte(decisions[bulletin.decision_proposee] ?? bulletin.decision_proposee),
      ],
      [
        { content: 'Moyenne classe / Class average', styles: { fontStyle: 'bold', fillColor: GRIS } },
        nombre(bulletin.moyenne_classe),
        { content: 'Meilleure / Highest', styles: { fontStyle: 'bold', fillColor: GRIS } },
        nombre(bulletin.moyenne_max),
        { content: 'Plus faible / Lowest', styles: { fontStyle: 'bold', fillColor: GRIS } },
        nombre(bulletin.moyenne_min),
      ],
    ]

    const conduiteRenseignee = [
      bulletin.absences_non_justifiees,
      bulletin.absences_justifiees,
      bulletin.sanctions,
    ].some((valeur) => valeur !== null && valeur !== undefined && valeur !== '')
    if (conduiteRenseignee) {
      resumes.push([
        { content: 'Absences non justifiées / Unjustified', styles: { fontStyle: 'bold', fillColor: GRIS } },
        bulletin.absences_non_justifiees == null ? TIRET : `${nombre(bulletin.absences_non_justifiees)} h`,
        { content: 'Absences justifiées / Justified', styles: { fontStyle: 'bold', fillColor: GRIS } },
        bulletin.absences_justifiees == null ? TIRET : `${nombre(bulletin.absences_justifiees)} h`,
        { content: 'Sanctions', styles: { fontStyle: 'bold', fillColor: GRIS } },
        texte(bulletin.sanctions),
      ])
    }

    if (bulletin.observation) {
      resumes.push([
        { content: 'Observation du conseil / Council remarks', styles: { fontStyle: 'bold', fillColor: GRIS } },
        { content: texte(bulletin.observation), colSpan: 5 },
      ])
    }

    if (seuil !== null && seuil !== undefined) {
      resumes.push([
        { content: 'Seuil de réussite / Passing mark', styles: { fontStyle: 'bold', fillColor: GRIS } },
        `${nombre(seuil)} / 20`,
        { content: '', colSpan: 4 },
      ])
    }

    autoTable(doc, {
      body: resumes,
      startY: y,
      theme: 'grid',
      margin: { left: marge, right: marge, bottom: 32 },
      styles: { fontSize: 6.5, cellPadding: 2, lineColor: [150, 150, 150], lineWidth: 0.4, textColor: 30 },
      columnStyles: { 0: { cellWidth: 120 }, 2: { cellWidth: 100 }, 4: { cellWidth: 150 } },
    })
    piedSignature(doc, entete, doc.lastAutoTable.finalY, largeur, marge)
  })

  return doc.output('blob')
}

function lignesSynthese(page) {
  const s = page.synthese
  const p = page.pied
  return [
    [
      `Moyenne générale : ${s.moyenne} / 100\nRang : ${s.rang}${s.effectif_classe ? ` / ${s.effectif_classe}` : ''}\nCrédits : ${p.credits}\nMention : ${p.mention}\nCompétences : ${p.competences}`,
      `Absences non justifiées : ${s.absences_non_justifiees} h\nAbsences justifiées : ${s.absences_justifiees} h\nSanctions : ${texte(s.sanctions)}`,
      `Effectif : ${page.effectif}\nMoyenne de classe : ${s.moyenne_classe} / 100\nMoyenne la plus forte : ${s.moyenne_max} / 100\nMoyenne la plus faible : ${s.moyenne_min} / 100\nTaux de réussite : ${s.taux_reussite}`,
    ],
  ]
}

/** Bulletin APC : imprime l'instantané déjà mis en forme par le service de bulletin. */
export function genererBulletinsApcPdf({ entete, pages }) {
  const doc = new jsPDF({ orientation: 'portrait', unit: 'pt', format: 'a4' })
  const largeur = doc.internal.pageSize.getWidth()
  const hauteur = doc.internal.pageSize.getHeight()
  const marge = 26

  pages.forEach((page, index) => {
    if (index > 0) doc.addPage()

    let y = titre(doc, page.titre, page.annuel ? 'ANNUAL SKILLS REPORT CARD' : `TERM ${page.trimestre} SKILLS REPORT CARD`, enTetePdf(doc, entete, largeur, marge), largeur)
    if (page.filigrane) {
      doc.setFont('helvetica', 'bold')
      doc.setFontSize(22)
      doc.setTextColor(220, 185, 185)
      doc.text(page.filigrane, largeur / 2, y + 4, { align: 'center' })
      y += 7
    }

    const c = page.classe
    const e = page.eleve
    const statut = page.statuts?.[page.statut] ?? TIRET
    autoTable(doc, {
      body: [
        [
          { content: 'Spécialité / Speciality', styles: { fontStyle: 'bold', fillColor: GRIS } },
          { content: texte(c.specialite), colSpan: 3 },
        ],
        [
          { content: 'Élève / Student', styles: { fontStyle: 'bold', fillColor: GRIS } },
          { content: texte(e.nom_complet), colSpan: 3 },
        ],
        [
          { content: 'Classe / Class', styles: { fontStyle: 'bold', fillColor: GRIS } },
          { content: [c.code, c.nom].filter(Boolean).join(' — ') || TIRET, colSpan: 3 },
        ],
        [
          { content: 'Niveau / Level', styles: { fontStyle: 'bold', fillColor: GRIS } },
          texte(c.niveau || c.code),
          { content: 'Année scolaire / School year', styles: { fontStyle: 'bold', fillColor: GRIS } },
          texte(page.annee),
        ],
        [
          { content: 'Matricule national / ID', styles: { fontStyle: 'bold', fillColor: GRIS } },
          texte(e.matricule),
          { content: 'Effectif / Class size', styles: { fontStyle: 'bold', fillColor: GRIS } },
          texte(page.effectif),
        ],
        [
          { content: 'Né(e) le, à / Born on, at', styles: { fontStyle: 'bold', fillColor: GRIS } },
          { content: [e.date_naissance, e.lieu_naissance].filter(Boolean).join(' · ') || TIRET, colSpan: 3 },
        ],
        [
          { content: 'Statut / Status', styles: { fontStyle: 'bold', fillColor: GRIS } },
          { content: statut, colSpan: 3 },
        ],
      ],
      startY: y,
      theme: 'grid',
      margin: { left: marge, right: marge, bottom: 44 },
      styles: { fontSize: 6.8, cellPadding: 2.3, lineColor: [130, 130, 130], lineWidth: 0.4, textColor: 30 },
      columnStyles: { 0: { cellWidth: 110 }, 1: { cellWidth: 190 }, 2: { cellWidth: 105 } },
    })
    y = doc.lastAutoTable.finalY + 6

    const annuel = page.annuel
    const colonnes = annuel
      ? [
          'Modules / Subjects',
          ...page.trimestres.map((t) => `T${t}`),
          'Note finale /100',
          'Crédit',
          'VH',
          'Mention',
          'Sanction',
          'Appréciation',
          'Sign.',
        ]
      : [
          'Modules / Subjects',
          `Moy. UEA /${page.bareme_uea}`,
          `Épreuve /${page.bareme_integratrice}`,
          'Note finale /100',
          'Crédit',
          'Mention',
          'Sanction',
          'Appréciation',
          'Sign.',
        ]

    const lignes = []
    page.blocs.forEach((bloc) => {
      lignes.push([{ content: bloc.libelle, colSpan: colonnes.length, styles: { fillColor: BLEU_PALE, fontStyle: 'bold', textColor: BLEU } }])
      if (bloc.lignes.length === 0) {
        lignes.push([{ content: 'Sans objet / Not applicable', colSpan: colonnes.length, styles: { fontStyle: 'italic', textColor: 90 } }])
      }
      bloc.lignes.forEach((ligne) => {
        const module = [ligne.intitule, ligne.enseignant].filter(Boolean).join('\n')
        const notes = annuel
          ? page.trimestres.map((t) => texte(ligne.notes?.[t], ''))
          : [ligne.moyenne_uea, ligne.note_integratrice]
        lignes.push([
          module,
          ...notes,
          ligne.note_finale,
          ligne.credit,
          ...(annuel ? [ligne.volume_horaire] : []),
          ligne.mention,
          ligne.sanction,
          ligne.appreciation,
          ligne.signataire,
        ])
      })
    })
    const indexNote = annuel ? page.trimestres.length + 1 : 3
    lignes.push([
      { content: 'Moyenne générale des notes pondérées', styles: { fontStyle: 'bold' } },
      ...Array.from({ length: indexNote - 1 }, () => ''),
      { content: page.pied.moyenne, styles: { fontStyle: 'bold' } },
      { content: page.pied.credits, styles: { fontStyle: 'bold' } },
      ...(annuel ? [page.pied.volume_horaire] : []),
      { content: page.pied.mention, styles: { fontStyle: 'bold' } },
      '',
      { content: page.pied.competences, colSpan: 2 },
    ])

    autoTable(doc, {
      head: [colonnes],
      body: lignes,
      startY: y,
      theme: 'grid',
      margin: { left: marge, right: marge, bottom: 48 },
      rowPageBreak: 'avoid',
      styles: { fontSize: annuel ? 5.8 : 6, cellPadding: 1.8, overflow: 'linebreak', lineColor: [90, 90, 90], lineWidth: 0.35, textColor: 25 },
      headStyles: { fillColor: BLEU, textColor: 255, fontStyle: 'bold', halign: 'center', valign: 'middle' },
      alternateRowStyles: { fillColor: [250, 250, 250] },
      didParseCell: (data) => {
        const ligne = data.row.raw
        if (Array.isArray(ligne) && ligne[0]?.content === 'Moyenne générale des notes pondérées') {
          data.cell.styles.fillColor = GRIS
        } else if (data.section === 'body' && data.column.index === indexNote && String(data.cell.raw ?? '').trim() === '') {
          data.cell.styles.textColor = [130, 130, 130]
        }
      },
    })
    y = doc.lastAutoTable.finalY + 5

    autoTable(doc, {
      head: [['Résultats / Results', 'Conduite / Conduct', 'Profil classe / Class profile']],
      body: lignesSynthese(page),
      startY: y,
      theme: 'grid',
      margin: { left: marge, right: marge, bottom: 48 },
      styles: { fontSize: 6.5, cellPadding: 3, valign: 'top', overflow: 'linebreak', lineColor: [90, 90, 90], lineWidth: 0.35, textColor: 30 },
      headStyles: { fillColor: BLEU_PALE, textColor: BLEU, fontStyle: 'bold', halign: 'center' },
    })
    y = doc.lastAutoTable.finalY + 4

    const position = Object.entries(page.synthese.positions ?? {})
      .map(([valeur, libelle]) => `${page.synthese.position === valeur ? '[X]' : '[ ]'} ${libelle}`)
      .join('   ')
    const decisions = Object.entries(page.synthese.decisions ?? {})
      .map(([valeur, libelle]) => `${page.synthese.decisions_cochees?.includes(valeur) ? '[X]' : '[ ]'} ${libelle}`)
      .join('   ')

    const validation = { oui: 'OUI', non_partiel: 'NON / PARTIEL' }
    autoTable(doc, {
      body: [
        [{ content: 'Position par rapport au groupe / Position in group', styles: { fontStyle: 'bold', fillColor: GRIS } }, position || TIRET],
        [{ content: 'Validation des compétences / Skills validation', styles: { fontStyle: 'bold', fillColor: GRIS } }, texte(validation[page.synthese.validation] ?? page.synthese.validation)],
        [{ content: 'Décision du conseil / Board decision', styles: { fontStyle: 'bold', fillColor: GRIS } }, decisions || TIRET],
        [{ content: 'Observation / Remarks', styles: { fontStyle: 'bold', fillColor: GRIS } }, texte(page.synthese.observation)],
        [{ content: 'Légende / Grade scale', styles: { fontStyle: 'bold', fillColor: GRIS } }, (page.legende ?? []).join(' · ')],
      ],
      startY: y,
      theme: 'grid',
      margin: { left: marge, right: marge, bottom: 42 },
      styles: { fontSize: 6.2, cellPadding: 2.3, overflow: 'linebreak', lineColor: [130, 130, 130], lineWidth: 0.35, textColor: 30 },
      columnStyles: { 0: { cellWidth: 175 } },
    })
    piedSignature(doc, entete, doc.lastAutoTable.finalY, largeur, marge)

    if (page.filigrane) {
      doc.setPage(doc.getNumberOfPages())
      doc.setFont('helvetica', 'bold')
      doc.setFontSize(28)
      doc.setTextColor(230, 205, 205)
      doc.text(page.filigrane, largeur / 2, hauteur / 2, { align: 'center', angle: -28 })
    }
  })

  return doc.output('blob')
}
