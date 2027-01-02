<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 10mm; }
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111; }
        h1 { text-align: center; font-size: 17px; margin: 4px 0; text-transform: uppercase; }
        .sous-titre { text-align: center; font-size: 12px; margin-bottom: 10px; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td {
            border: 1px solid #333; padding: 6px 5px; text-align: center; vertical-align: middle;
        }
        .grille thead th { background: #e4e8ee; font-size: 11px; }
        .grille .creneau { background: #f4f6f9; font-weight: bold; white-space: nowrap; width: 90px; }
        .cours .l1 { font-weight: bold; }
        .cours .l2 { font-size: 11px; color: #333; }
        .cours .salle { font-size: 10px; color: #777; }
        .vide { color: #ccc; }
        .note { margin-top: 10px; font-size: 10px; color: #666; }
    </style>
</head>
<body>
    <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <h1>Emploi du temps</h1>
    <p class="sous-titre"><?php echo e($sousTitre); ?></p>
    <?php if(!empty($detail)): ?>
        <p class="sous-titre" style="margin-top:-6px"><?php echo e($detail); ?></p>
    <?php endif; ?>

    <?php if($creneaux->isEmpty()): ?>
        <p class="sous-titre">Aucun cours n’est programmé.</p>
    <?php else: ?>
        <table class="grille">
            <thead>
                <tr>
                    <th class="creneau">Horaire</th>
                    <?php $__currentLoopData = $jours; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $jour): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <th><?php echo e($jour['nom']); ?></th>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $creneaux; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $creneau): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr>
                        <td class="creneau"><?php echo e($creneau['debut']); ?><br><?php echo e($creneau['fin']); ?></td>
                        <?php $__currentLoopData = $jours; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $jour): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                        <td class="cours">
                                <?php $__empty_1 = true; $__currentLoopData = $grille[$jour['num']][$creneau['debut'].'-'.$creneau['fin']] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $case): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <div class="l1"><?php echo e($case['ligne1']); ?></div>
                                    <?php if($case['ligne2']): ?>
                                        <div class="l2"><?php echo e($case['ligne2']); ?></div>
                                    <?php endif; ?>
                                    <?php if($case['salle']): ?>
                                        <div class="salle"><?php echo e($case['salle']); ?></div>
                                    <?php endif; ?>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <span class="vide">—</span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
    <?php endif; ?>

    <p class="note">Généré le <?php echo e(now()->format('d/m/Y')); ?>.</p>
</body>
</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/emploi-du-temps.blade.php ENDPATH**/ ?>