<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Journal des présences</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 13px;
            line-height: 1.3;
            margin: 24px;
        }

        h1 {
            text-align: center;
            font-size: 19px;
            margin-bottom: 4px;
        }

        .date {
            text-align: center;
            margin-bottom: 18px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #333;
            padding: 8px 8px;
            text-align: left;
        }

        th {
            background: #e8edf2;
        }

        .empty {
            text-align: center;
            padding: 20px;
        }
    </style>
</head>

<body>
    <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <h1>Journal des présences</h1>
    <div class="date"><?php echo e($date->locale('fr')->translatedFormat('l d F Y')); ?></div>
    <?php if($presences->isEmpty()): ?>
        <p class="empty">Aucune présence enregistrée pour cette date.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Enseignant</th>
                    <th>Section</th>
                    <th>Arrivée</th>
                    <th>Départ</th>
                    <th>Source</th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $presences; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $presence): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr>
                        <td><?php echo e($presence->enseignant?->nom ?? '—'); ?></td>
                        <td><?php echo e($presence->enseignant?->section ?? '—'); ?></td>
                        <td><?php echo e($presence->heure_arrivee?->format('H:i') ?? '—'); ?></td>
                        <td><?php echo e($presence->heure_depart?->format('H:i') ?? '—'); ?></td>
                        <td><?php echo e($presence->source ?? '—'); ?></td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>
        <p><?php echo e($presences->count()); ?> présence(s)</p>
    <?php endif; ?>
</body>

</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/journal-presences.blade.php ENDPATH**/ ?>