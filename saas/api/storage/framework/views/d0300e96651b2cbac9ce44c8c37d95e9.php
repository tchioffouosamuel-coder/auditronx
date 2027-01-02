
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Bulletins de compétences</title>
    <style>
        @page { margin: 9mm 9mm 8mm 9mm; }
        body { font-family: Arial, "Helvetica", sans-serif; font-size: 10.4px; line-height: 1.12; color: #111; }
        .page { position: relative; }
        .saut { page-break-after: always; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #222; padding: 1.2px 3px; }
        .grille th { font-weight: normal; font-size: 9.4px; text-align: center; vertical-align: top; }
        .grille th.g { text-align: left; }
        .c { text-align: center; }
        .r { text-align: right; }
        .b { font-weight: bold; }
        .i { font-style: italic; }
        .ens { display: block; font-size: 8px; color: #555; font-weight: normal; }
        .bloc td { background: #d9d9d9; font-weight: bold; }
        .total td { background: #d9d9d9; font-weight: bold; }
        .total td.normal { font-weight: normal; }
        .rouge { color: #c00000; }
        /* Modules à remédier : note finale sous le seuil de réussite. La ligne
           est teintée pour que l'élève et le parent repèrent d'un coup d'œil ce
           qu'il reste à reprendre. */
        .remedier td { background: #f4cccc; }
        .decision { margin: 2px 0 4px; }
        .grille td.lbl { background: #efefef; font-weight: bold; }
        h1 { font-size: 15px; text-align: center; color: #1f3864; margin: 2px 0 5px; }
        h2 { font-size: 11.2px; color: #1f3864; margin: 4px 0 2px; }
        .identite td { border: none; padding: 1.4px 0; font-size: 10px; }
        .ligne { font-size: 10px; margin: 1px 0; }
        /* Synthèse en trois colonnes (Résultats · Conduite · Profil), à la
           manière des bulletins smapp : chaque case empile « libellé : valeur ». */
        .synth { margin-top: 2px; }
        .synth th, .synth td { border: 0.6px solid #222; padding: 1.5px 5px; vertical-align: top; font-size: 9.4px; }
        .synth th { background: #d9d9d9; text-align: center; font-weight: bold; }
        .synth td p { margin: 0 0 1px; }
        .synth .k { color: #333; }
        .synth .v { font-weight: bold; }
        .legende td { border: none; padding: 1px 0; font-size: 8.4px; vertical-align: top; }
        .signatures { margin-top: 5px; }
        .signatures td { border: none; text-align: center; font-size: 9.4px; height: 38px; vertical-align: top; }
        .filigrane {
            position: absolute; top: 330px; left: 40px; width: 620px;
            text-align: center; font-size: 64px; font-weight: bold;
            color: #c8102e; opacity: 0.13; transform: rotate(-35deg);
        }
    </style>
</head>

<body>
    <?php $__currentLoopData = $pages; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $page): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
        <div class="page <?php echo e($loop->last ? '' : 'saut'); ?>">
            <?php if($page['filigrane']): ?>
                <div class="filigrane"><?php echo e($page['filigrane']); ?></div>
            <?php endif; ?>

            <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php echo $__env->make('pdf.partials.bulletin-identite', ['page' => $page], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

            <?php if($page['annuel']): ?>
                <?php echo $__env->make('pdf.bulletin-annuel', ['page' => $page], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php else: ?>
                <?php echo $__env->make('pdf.bulletin-trimestre', ['page' => $page], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php endif; ?>

            <?php echo $__env->make('pdf.partials.bulletin-synthese', ['page' => $page], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</body>

</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/bulletins.blade.php ENDPATH**/ ?>