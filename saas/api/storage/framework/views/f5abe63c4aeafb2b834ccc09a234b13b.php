<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Statistiques des résultats</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 9px; margin: 14px; }
        h1 { text-align: center; font-size: 15px; margin: 0 0 2px; }
        h2 { font-size: 11px; margin: 12px 0 3px; }
        .sous { text-align: center; margin-bottom: 8px; color: #444; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        th, td { border: 1px solid #999; padding: 2px 4px; text-align: center; }
        th { background: #e8f1ed; }
        td.g, th.g { text-align: left; }
        .nd { color: #999; }
    </style>
</head>

<?php
    $cell = fn ($v) => $v === null ? '<span class="nd">—</span>' : $v;
    $bloc = function ($nom, $b) use ($cell) {
        return '<tr><td class="g">'.e($nom).'</td>'
            .'<td>'.$b['effectif']['t'].'</td>'
            .'<td>'.$b['evalues']['t'].'</td>'
            .'<td>'.$cell($b['participation']['t']).'</td>'
            .'<td>'.$b['moy_sup']['t'].'</td>'
            .'<td>'.$cell($b['reussite']['t']).'</td>'
            .'<td>'.$cell($b['min']['t']).'</td>'
            .'<td>'.$cell($b['max']['t']).'</td>'
            .'<td>'.$cell($b['moyenne']['t']).'</td></tr>';
    };
    $entete = '<tr><th class="g">Groupe</th><th>Effectif</th><th>Évalués</th><th>Part. %</th><th>Moy ≥ seuil</th><th>Réussite %</th><th>Min /20</th><th>Max /20</th><th>Moy. gén. /20</th></tr>';
?>

<body>
    <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <h1>Statistiques des résultats</h1>
    <div class="sous">Trimestre <?php echo e($trimestre); ?> · <?php echo e($annee); ?></div>

    <h2>Résultats globaux</h2>
    <table><?php echo $entete; ?><?php echo $bloc('Total', $bilan['global']); ?></table>

    <h2>Par cycle</h2>
    <table><?php echo $entete; ?><?php $__currentLoopData = $bilan['par_cycle']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $g): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php echo $bloc($g['groupe'], $g); ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></table>

    <h2>Par niveau</h2>
    <table><?php echo $entete; ?><?php $__currentLoopData = $bilan['par_niveau']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $g): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php echo $bloc($g['groupe'], $g); ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></table>

    <h2>Par classe</h2>
    <table><?php echo $entete; ?><?php $__currentLoopData = $bilan['par_classe']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $g): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><?php echo $bloc($g['groupe'], $g); ?><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></table>

    <h2>Classement des classes</h2>
    <table>
        <tr><th>Rang</th><th class="g">Classe</th><th>Réussite % (T)</th><th>Moy. gén. /20 (T)</th></tr>
        <?php $__currentLoopData = $bilan['classement']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <tr><td><?php echo e($c['rang']); ?></td><td class="g"><?php echo e($c['classe']); ?></td>
                <td><?php echo $cell($c['reussite']['t']); ?></td><td><?php echo $cell($c['moyenne']['t']); ?></td></tr>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </table>

    <?php $__currentLoopData = $bilan['palmares']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <div style="clear:both;">&nbsp;</div>
        <table style="width:49%; float:left; margin-right:2%;">
            <tr><th colspan="5" class="g">Les 10 meilleurs élèves — <?php echo e($p['label']); ?></th></tr>
            <tr><th>N°</th><th class="g">Élève</th><th>Classe</th><th>Moy. /20</th><th>Moy. /100</th></tr>
            <?php $__currentLoopData = $p['meilleurs']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $i => $e): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <tr><td><?php echo e($i + 1); ?></td><td class="g"><?php echo e($e['eleve']); ?></td><td><?php echo e($e['classe']); ?></td><td><?php echo e($e['moyenne']); ?></td><td><?php echo e($e['moyenne_sur_100'] ?? ''); ?></td></tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </table>
        <table style="width:49%; float:left;">
            <tr><th colspan="5" class="g">Les 10 plus faibles élèves — <?php echo e($p['label']); ?></th></tr>
            <tr><th>N°</th><th class="g">Élève</th><th>Classe</th><th>Moy. /20</th><th>Moy. /100</th></tr>
            <?php $__currentLoopData = $p['faibles']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $i => $e): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <tr><td><?php echo e($i + 1); ?></td><td class="g"><?php echo e($e['eleve']); ?></td><td><?php echo e($e['classe']); ?></td><td><?php echo e($e['moyenne']); ?></td><td><?php echo e($e['moyenne_sur_100'] ?? ''); ?></td></tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </table>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</body>

</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/stats-resultats.blade.php ENDPATH**/ ?>