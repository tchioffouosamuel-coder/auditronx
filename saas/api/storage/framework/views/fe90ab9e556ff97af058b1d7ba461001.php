
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title><?php echo e($titre); ?></title>
    <style>
        @page { margin: 9mm 9mm 11mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.4px; line-height: 1.3; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 2px 3px; }
        .grille th { background: #e4e8ee; font-size: 8.6px; }
        .grille td { height: 4.8mm; line-height: 3.8mm; padding: 0 2px; }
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
                    <td colspan="2">Module : <span class="b"><?php echo e($sans_module ? '……………………………………………………………' : $page['code'].' — '.$page['intitule']); ?></span></td>
                    <td>Crédit : <span class="b"><?php echo e($sans_module ? '…………' : ($page['credit'] ?? '—')); ?></span></td>
                    <td>Effectif : <span class="b"><?php echo e($effectif); ?></span></td>
                </tr>
                <tr>
                    <td colspan="4">Enseignant : <span class="b"><?php echo e($page['enseignant'] ?: '…………………………………………'); ?></span></td>
                </tr>
            </table>

            <div class="bareme">
                Deux évaluations par trimestre : moyenne des UEA sur <?php echo e($bareme['uea']); ?> +
                épreuve intégratrice sur <?php echo e($bareme['integratrice']); ?> = note sur 100. Moyenne annuelle =
                moyenne des trimestres complets.
                Seuil de réussite : <?php echo e($bareme['seuil']); ?> / 100.
            </div>

            <table class="grille">
                <thead>
                    <tr>
                        <th rowspan="2" style="width:4%">N°</th>
                        <th rowspan="2" style="width:13%">Matricule national</th>
                        <th rowspan="2" style="width:24%">Noms et prénoms</th>
                        <?php $__currentLoopData = $trimestres; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $trimestre): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <th class="seq" colspan="3" style="width:17.5%">Trimestre <?php echo e($trimestre); ?></th>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        <th class="trim" rowspan="2" style="width:6.5%">Moyenne annuelle<br>/ 100</th>
                    </tr>
                    <tr>
                        <?php $__currentLoopData = $trimestres; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $trimestre): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <th class="seq">UEA<br>/ <?php echo e($bareme['uea']); ?></th>
                            <th>Intég.<br>/ <?php echo e($bareme['integratrice']); ?></th>
                            <th class="trim">Note<br>/ 100</th>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $page['eleves']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $eleve): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td class="c"><?php echo e($eleve['numero']); ?></td>
                            <td><?php echo e($eleve['matricule']); ?></td>
                            <td><?php echo e($eleve['nom']); ?></td>
                            <?php $__currentLoopData = $eleve['evaluations']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $evaluation): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <td class="c seq"><?php echo e($evaluation['uea']); ?></td>
                                <td class="c"><?php echo e($evaluation['integratrice']); ?></td>
                                <td class="c trim <?php echo e($evaluation['sous_seuil'] ? 'rouge' : ''); ?>"><?php echo e($evaluation['note']); ?></td>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            <td class="c trim <?php echo e($eleve['sous_seuil'] ? 'rouge' : ''); ?>"><?php echo e($eleve['moyenne_annuelle']); ?></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="<?php echo e(4 + 3 * count($trimestres)); ?>" class="c">Aucun élève inscrit dans la classe pour cette année.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if($page['statistiques']): ?>
                <table class="resume" style="margin-top:5px">
                    <tr>
                        <td>Moyennes annuelles calculées : <span class="b"><?php echo e($page['statistiques']['notes']); ?> / <?php echo e($effectif); ?></span></td>
                        <td>Moyenne du module : <span class="b"><?php echo e($page['statistiques']['moyenne'] ?: '—'); ?></span></td>
                        <td>Élèves ayant atteint le seuil : <span class="b"><?php echo e($page['statistiques']['validees']); ?></span></td>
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
                <?php echo e($sans_module ? 'Relevé annuel — modèle vierge à compléter' : ($vierge ? 'Relevé annuel vierge' : 'Relevé annuel des notes saisies')); ?> — édité le <?php echo e($edite_le); ?>

            </div>
        </div>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</body>

</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/releve-notes.blade.php ENDPATH**/ ?>