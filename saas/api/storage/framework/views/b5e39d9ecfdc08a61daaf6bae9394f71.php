<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Palmarès</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 11px; margin: 20px; }
        h1 { text-align: center; font-size: 16px; margin: 0 0 2px; }
        .sous { text-align: center; margin-bottom: 12px; color: #444; }
        h2 { font-size: 13px; margin: 14px 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { border: 1px solid #999; padding: 3px 6px; }
        th { background: #e8f1ed; }
        td.c { text-align: center; }
    </style>
</head>

<body>
    <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <h1>Palmarès — <?php echo e($data['critere']); ?></h1>
    <div class="sous">Trimestre <?php echo e($data['trimestre']); ?> · <?php echo e($data['annee_scolaire']); ?> · Top <?php echo e($data['top']); ?></div>

    <?php $__currentLoopData = $data['groupes']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $groupe): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <h2><?php echo e($groupe['titre']); ?></h2>
        <table>
            <tr><th class="c">Rang</th><th>Élève</th><th>Classe</th><th class="c">Sexe</th><th class="c">Moyenne /20</th><th class="c">Moyenne /100</th></tr>
            <?php $__empty_1 = true; $__currentLoopData = $groupe['eleves']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $e): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <tr>
                    <td class="c"><?php echo e($e['rang']); ?></td>
                    <td><?php echo e($e['eleve']); ?></td>
                    <td><?php echo e($e['classe']); ?></td>
                    <td class="c"><?php echo e($e['sexe']); ?></td>
                    <td class="c"><?php echo e(number_format($e['moyenne'], 2, ',', ' ')); ?></td>
                    <td class="c"><?php echo e(number_format($e['moyenne_sur_100'] ?? $e['moyenne'] * 5, 2, ',', ' ')); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <tr><td colspan="6" class="c">Aucun élève évalué.</td></tr>
            <?php endif; ?>
        </table>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</body>

</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/palmares-stats.blade.php ENDPATH**/ ?>