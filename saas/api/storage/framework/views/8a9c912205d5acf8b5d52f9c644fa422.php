
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title><?php echo e($titre); ?></title>
    <style>
        @page { margin: 10mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.3; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 3px 4px; }
        .grille th { background: #e4e8ee; font-size: 9px; }
        .nue, .nue td { border: none; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        h1 { font-size: 15px; text-align: center; letter-spacing: 1px; margin: 4px 0 2px; color: #1f3864; }
        h2 { font-size: 11px; margin: 12px 0 5px; color: #1f3864; border-bottom: 0.6px solid #c8a24a; padding-bottom: 2px; }
        h3 { font-size: 10px; margin: 0 0 3px; color: #1f3864; }
        .sous-titre { text-align: center; font-size: 10px; margin-bottom: 6px; }
        .or { background: #fef3c7; color: #92400e; font-weight: bold; }
        .argent { background: #f1f5f9; font-weight: bold; }
        .bronze { background: #fdf4e7; font-weight: bold; }
        .bloc { page-break-inside: avoid; }
        .signatures td { border: none; text-align: center; height: 44px; vertical-align: top; padding-top: 12px; }
    </style>
</head>

<body>
    <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <h1><?php echo e($titre); ?></h1>
    <div class="sous-titre"><?php echo e($periode); ?> — Année Scolaire : <?php echo e($annee); ?></div>

    <h2>I. Les dix meilleures moyennes de l'établissement</h2>
    <table class="grille">
        <thead>
            <tr>
                <th style="width:8%">Rang</th>
                <th style="width:46%">Nom et prénoms</th>
                <th style="width:20%">Classe</th>
                <th style="width:14%">Moyenne</th>
                <th style="width:12%">Rang classe</th>
            </tr>
        </thead>
        <tbody>
            <?php $__empty_1 = true; $__currentLoopData = $top; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $t): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <tr>
                    <td class="c <?php echo e($t['position'] === 1 ? 'or' : ($t['position'] === 2 ? 'argent' : ($t['position'] === 3 ? 'bronze' : ''))); ?>"><?php echo e($t['position']); ?></td>
                    <td><?php echo e($t['nom_complet']); ?></td>
                    <td class="c"><?php echo e($t['classe']); ?></td>
                    <td class="c b"><?php echo e($t['moyenne']); ?> / 100</td>
                    <td class="c"><?php echo e($t['rang_classe']); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <tr><td colspan="5" class="c">Aucun élève classé pour cette période.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <h2>II. Podium par classe</h2>
    <?php ($medaille = ['or', 'argent', 'bronze']); ?>
    <table class="nue">
        <?php $__currentLoopData = array_chunk($classes, 2); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $paire): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <tr class="nue">
                <?php $__currentLoopData = $paire; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $classe): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <td class="nue bloc" style="width:50%;vertical-align:top;padding:4px 6px 4px 0">
                        <h3><?php echo e($classe['code']); ?><?php echo e($classe['nom'] && $classe['nom'] !== $classe['code'] ? ' — '.$classe['nom'] : ''); ?></h3>
                        <table class="grille">
                            <thead>
                                <tr><th style="width:16%">Rang</th><th>Nom et prénoms</th><th style="width:24%">Moyenne</th></tr>
                            </thead>
                            <tbody>
                                <?php $__currentLoopData = $classe['podium']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $i => $e): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <tr>
                                        <td class="c <?php echo e($medaille[$i] ?? ''); ?>"><?php echo e($e['rang']); ?></td>
                                        <td><?php echo e($e['nom_complet']); ?></td>
                                        <td class="c b"><?php echo e($e['moyenne']); ?> / 100</td>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </tbody>
                        </table>
                    </td>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php if(count($paire) === 1): ?>
                    <td class="nue" style="width:50%"></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </table>

    <table class="signatures" style="margin-top:14px">
        <tr>
            <td>Le Chef d'établissement</td>
        </tr>
    </table>
</body>

</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/palmares.blade.php ENDPATH**/ ?>