
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title><?php echo e($titre); ?></title>
    <style>
        @page { margin: 9mm 9mm 11mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.4px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 2px 3px; }
        .grille th { background: #e4e8ee; font-size: 7.6px; }
        .grille td { height: <?php echo e($vierge ? '15px' : '12px'); ?>; }
        .grille .seq { background: #f4f6f9; }
        .grille .trim { background: #fdf3dc; font-weight: bold; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        .rouge { color: #c8102e; }
        h1 { font-size: 13px; text-align: center; margin: 2px 0 4px; text-transform: uppercase; }
        .identite td { border: none; padding: 1px 6px 1px 0; font-size: 8.8px; }
        .bareme { font-size: 7.6px; margin: 4px 0; }
        .resume td { border: none; padding: 1px 8px 1px 0; font-size: 8.4px; }
        .signatures td { border: none; text-align: center; vertical-align: top; height: 48px; font-size: 8.6px; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
    </style>
</head>

<body>
    <?php $__currentLoopData = $pages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $page): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <div class="page">
            <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <h1><?php echo e($titre); ?></h1>

            <table class="identite">
                <tr>
                    <td>Classe : <span class="b"><?php echo e($classe['nom'] ?: $classe['code']); ?></span></td>
                    <td>Spécialité : <span class="b"><?php echo e($classe['specialite'] ?: '—'); ?></span></td>
                    <td>Niveau : <span class="b"><?php echo e($classe['niveau'] ?: '—'); ?></span></td>
                    <td>Année scolaire : <span class="b"><?php echo e($annee); ?></span></td>
                </tr>
                <tr>
                    <td colspan="2">Module : <span class="b"><?php echo e($page['code']); ?> — <?php echo e($page['intitule']); ?></span></td>
                    <td>Crédit : <span class="b"><?php echo e($page['credit'] ?? '—'); ?></span></td>
                    <td>Effectif : <span class="b"><?php echo e($effectif); ?></span></td>
                </tr>
                <tr>
                    <td colspan="4">Enseignant : <span class="b"><?php echo e($page['enseignant'] ?: '…………………………………………'); ?></span></td>
                </tr>
            </table>

            <div class="bareme">
                Chaque séquence : moyenne des UEA sur <?php echo e($bareme['uea']); ?> + épreuve intégratrice sur
                <?php echo e($bareme['integratrice']); ?> = note sur 100. Note trimestrielle = moyenne des deux séquences.
                Seuil de réussite : <?php echo e($bareme['seuil']); ?> / 100.
            </div>

            <table class="grille">
                <thead>
                    <tr>
                        <th rowspan="2" style="width:4%">N°</th>
                        <th rowspan="2" style="width:13%">Matricule</th>
                        <th rowspan="2">Noms et prénoms</th>
                        <th colspan="3" class="seq">Séquence 1</th>
                        <th colspan="3" class="seq">Séquence 2</th>
                        <th rowspan="2" class="trim" style="width:9%">Note trim.<br>/ 100</th>
                    </tr>
                    <tr>
                        <th class="seq" style="width:6.5%">UEA<br>/ <?php echo e($bareme['uea']); ?></th>
                        <th class="seq" style="width:6.5%">Intég.<br>/ <?php echo e($bareme['integratrice']); ?></th>
                        <th class="seq" style="width:6.5%">Note<br>/ 100</th>
                        <th class="seq" style="width:6.5%">UEA<br>/ <?php echo e($bareme['uea']); ?></th>
                        <th class="seq" style="width:6.5%">Intég.<br>/ <?php echo e($bareme['integratrice']); ?></th>
                        <th class="seq" style="width:6.5%">Note<br>/ 100</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $page['eleves']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $eleve): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td class="c"><?php echo e($eleve['numero']); ?></td>
                            <td><?php echo e($eleve['matricule']); ?></td>
                            <td><?php echo e($eleve['nom']); ?></td>
                            <td class="c"><?php echo e($eleve['seq1_uea']); ?></td>
                            <td class="c"><?php echo e($eleve['seq1_integratrice']); ?></td>
                            <td class="c b"><?php echo e($eleve['seq1_note']); ?></td>
                            <td class="c"><?php echo e($eleve['seq2_uea']); ?></td>
                            <td class="c"><?php echo e($eleve['seq2_integratrice']); ?></td>
                            <td class="c b"><?php echo e($eleve['seq2_note']); ?></td>
                            <td class="c trim <?php echo e($eleve['sous_seuil'] ? 'rouge' : ''); ?>"><?php echo e($eleve['note_trimestre']); ?></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="10" class="c">Aucun élève inscrit dans la classe pour cette année.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if($page['statistiques']): ?>
                <table class="resume" style="margin-top:5px">
                    <tr>
                        <td>Notes trimestrielles complètes : <span class="b"><?php echo e($page['statistiques']['notes']); ?> / <?php echo e($effectif); ?></span></td>
                        <td>Moyenne du module : <span class="b"><?php echo e($page['statistiques']['moyenne'] ?: '—'); ?></span></td>
                        <td>Compétences validées : <span class="b"><?php echo e($page['statistiques']['validees']); ?></span></td>
                        <td>Plus haute : <?php echo e($page['statistiques']['plus_haute'] ?: '—'); ?></td>
                        <td>Plus basse : <?php echo e($page['statistiques']['plus_basse'] ?: '—'); ?></td>
                    </tr>
                </table>
            <?php endif; ?>

            <table class="signatures" style="margin-top:10px">
                <tr>
                    <td>L'enseignant<br><span style="font-size:7.4px">(nom, date et signature)</span></td>
                    <td>Le chef de département</td>
                    <td>Le censeur</td>
                </tr>
            </table>
            <div style="font-size:7px;text-align:right">
                <?php echo e($vierge ? 'Relevé vierge' : 'Relevé des notes saisies'); ?> — édité le <?php echo e($edite_le); ?>

            </div>
        </div>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</body>

</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/releve-notes.blade.php ENDPATH**/ ?>