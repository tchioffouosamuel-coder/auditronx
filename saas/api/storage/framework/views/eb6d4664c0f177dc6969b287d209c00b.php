
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Tableau d'honneur — certificats</title>
    <style>
        @page { margin: 6mm; }
        body { font-family: "DejaVu Sans", sans-serif; color: #1a2f42; }
        .certificat { position: relative; }
        .saut { page-break-after: always; }
        .cadre { border: 4px double #b8860b; padding: 3mm; }
        .cadre-int { border: 1px solid #c8a24a; padding: 7mm 16mm 5mm; text-align: center; height: 176mm; }
        .entete { width: 100%; }
        .entete td { border: none; font-size: 9px; vertical-align: top; }
        .ruban { margin-top: 2mm; font-size: 13px; letter-spacing: 6px; font-weight: bold; color: #b8860b; }
        .titre { font-size: 30px; letter-spacing: 3px; font-weight: bold; color: #1f3864; margin: 1mm 0 4mm; }
        .ligne { font-size: 13px; margin: 2mm 0; }
        .nom { font-size: 34px; font-weight: bold; color: #1a2f42; margin: 3mm 0; border-bottom: 1px solid #c8a24a; display: inline-block; padding: 0 14mm 2mm; }
        .distinction { display: inline-block; margin: 4mm 0; padding: 3mm 12mm; border: 2px solid #b8860b; border-radius: 6px; background: #fff7e6; color: #7a5c00; font-size: 20px; font-weight: bold; letter-spacing: 1px; }
        .chiffres { font-size: 14px; margin-top: 2mm; }
        .chiffres b { color: #1f3864; }
        .signatures { width: 100%; margin-top: 10mm; }
        .signatures td { border: none; text-align: center; font-size: 11px; height: 20mm; vertical-align: bottom; }
        .filigrane {
            position: absolute; top: 60mm; left: 40mm; right: 40mm; text-align: center;
            font-size: 90px; font-weight: bold; color: #c8102e; opacity: 0.10; transform: rotate(-18deg);
        }
    </style>
</head>

<body>
    <?php $__empty_1 = true; $__currentLoopData = $eleves; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $eleve): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
        <div class="certificat <?php echo e($loop->last ? '' : 'saut'); ?>">
            <?php if($filigrane): ?>
                <div class="filigrane"><?php echo e($filigrane); ?></div>
            <?php endif; ?>
            <div class="cadre">
                <div class="cadre-int">
                    <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

                    <div class="ruban">★ TABLEAU D'HONNEUR ★</div>
                    <div class="titre">CERTIFICAT DE DISTINCTION</div>

                    <div class="ligne">Le conseil de classe félicite chaleureusement</div>
                    <div class="nom"><?php echo e($eleve['nom_complet']); ?></div>
                    <div class="ligne">
                        élève de la classe de <span class="b"><b><?php echo e($classe['nom'] ?: $classe['code']); ?></b></span>,
                        pour ses résultats remarquables au <?php echo e($periode); ?> de l'année scolaire <b><?php echo e($annee); ?></b>.
                    </div>

                    <div class="distinction"><?php echo e(mb_strtoupper($eleve['distinction'], 'UTF-8')); ?></div>

                    <div class="chiffres">
                        Moyenne générale : <b><?php echo e($eleve['moyenne']); ?> / 100</b>
                        &nbsp;·&nbsp; Rang : <b><?php echo e($eleve['rang']); ?></b>
                        <?php if($eleve['mention']): ?> &nbsp;·&nbsp; Mention : <b><?php echo e($eleve['mention']); ?></b> <?php endif; ?>
                    </div>

                    <table class="signatures">
                        <tr>
                            <td style="width:50%">Le Professeur principal</td>
                            <td style="width:50%">
                                Le Chef d'établissement
                                <?php if($valide_le): ?>
                                    <br><span style="font-size:8px">Conseil du <?php echo e($valide_le); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
        <div class="certificat">
            <div class="cadre">
                <div class="cadre-int">
                    <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <div class="titre" style="margin-top:30mm">Aucun élève distingué</div>
                    <div class="ligne">Aucun élève ne remplit les conditions d'une distinction pour cette période.</div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</body>

</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/certificats.blade.php ENDPATH**/ ?>