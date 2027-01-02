
<?php
    $note = fn ($v) => $v === null ? \App\Services\BaremeClassique::TIRET : number_format((float) $v, 2, ',', ' ');
    $coef = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ' '), '0'), ',');
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { font-size: 11px; color: #111; margin: 0; }
        .page { page-break-after: always; padding: 4px 2px; }
        .page:last-child { page-break-after: auto; }
        h1 { font-size: 15px; text-align: center; margin: 6px 0 2px; }
        .sous-titre { text-align: center; font-size: 11px; color: #444; margin-bottom: 8px; }
        .identite { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 11px; }
        .identite td { border: 1px solid #999; padding: 3px 6px; }
        .identite .cle { color: #555; width: 18%; }
        table.notes { width: 100%; border-collapse: collapse; }
        table.notes th, table.notes td { border: 1px solid #999; padding: 3px 5px; }
        table.notes th { background: #eef; font-size: 10px; text-transform: uppercase; letter-spacing: .3px; }
        table.notes td.c { text-align: center; }
        table.notes td.l { text-align: left; }
        table.notes tr.insuffisant td.moy { color: #b91c1c; font-weight: bold; }
        .synthese { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 11px; }
        .synthese td { border: 1px solid #999; padding: 4px 6px; }
        .synthese .cle { color: #555; }
        .synthese .grand { font-size: 14px; font-weight: bold; }
        .pied { margin-top: 10px; font-size: 10px; color: #555; display: flex; justify-content: space-between; }
    </style>
</head>
<body>
<?php $__currentLoopData = $donnees['bulletins']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bulletin): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <?php ($classe = $donnees['classe']); ?>
    <div class="page">
        <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <h1>Bulletin de notes — <?php echo e($donnees['periode_libelle']); ?></h1>
        <div class="sous-titre">Année scolaire <?php echo e($donnees['annee_scolaire']); ?></div>

        <table class="identite">
            <tr>
                <td class="cle">Élève</td>
                <td><strong><?php echo e($bulletin['eleve']['nom_complet']); ?></strong></td>
                <td class="cle">Matricule</td>
                <td><?php echo e($bulletin['eleve']['matricule_national'] ?? '—'); ?></td>
            </tr>
            <tr>
                <td class="cle">Classe</td>
                <td><?php echo e($classe['code']); ?><?php echo e($classe['nom'] ? ' — '.$classe['nom'] : ''); ?></td>
                <td class="cle">Effectif</td>
                <td><?php echo e($bulletin['effectif']); ?></td>
            </tr>
        </table>

        <table class="notes">
            <thead>
                <tr>
                    <th class="l">Matière</th>
                    <th>Coef.</th>
                    <th>Moyenne /20</th>
                    <th>M × Coef</th>
                    <th>Rang</th>
                    <th>Min</th>
                    <th>Max</th>
                    <th class="l">Mention</th>
                    <th class="l">Enseignant</th>
                </tr>
            </thead>
            <tbody>
                <?php $__currentLoopData = $bulletin['lignes']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ligne): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr class="<?php echo e($ligne['moyenne'] !== null && $ligne['moyenne'] < $donnees['bareme']['seuil_reussite'] ? 'insuffisant' : ''); ?>">
                        <td class="l"><?php echo e($ligne['nom'] ?? $ligne['code']); ?></td>
                        <td class="c"><?php echo e($coef($ligne['coefficient'])); ?></td>
                        <td class="c moy"><?php echo e($note($ligne['moyenne'])); ?></td>
                        <td class="c"><?php echo e($note($ligne['total'])); ?></td>
                        <td class="c"><?php echo e($ligne['rang_matiere'] ?? '—'); ?></td>
                        <td class="c"><?php echo e($note($ligne['min'])); ?></td>
                        <td class="c"><?php echo e($note($ligne['max'])); ?></td>
                        <td class="l"><?php echo e($ligne['mention'] ?? '—'); ?></td>
                        <td class="l"><?php echo e($ligne['enseignant'] ?? '—'); ?></td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>

        <table class="synthese">
            <tr>
                <td class="cle">Total des points</td>
                <td><?php echo e($note($bulletin['total_points'])); ?></td>
                <td class="cle">Total des coefficients</td>
                <td><?php echo e($bulletin['total_coefficients'] !== null ? $coef($bulletin['total_coefficients']) : '—'); ?></td>
            </tr>
            <tr>
                <td class="cle">Moyenne générale</td>
                <td class="grand"><?php echo e($note($bulletin['moyenne_generale'])); ?> / 20</td>
                <td class="cle">Rang</td>
                <td class="grand">
                    <?php echo e($bulletin['rang'] ?? '—'); ?><?php echo e($bulletin['ex_aequo'] ? ' ex æquo' : ''); ?>

                    <?php if($bulletin['rang']): ?> <span style="font-weight:normal;font-size:11px">/ <?php echo e($bulletin['effectif_classe']); ?></span> <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td class="cle">Mention</td>
                <td><?php echo e($bulletin['mention'] ?? '—'); ?></td>
                <td class="cle">Décision</td>
                <td><?php echo e(\App\Services\BaremeClassique::libelleDecision($bulletin['decision_proposee']) ?? '—'); ?></td>
            </tr>
            <tr>
                <td class="cle">Moyenne de la classe</td>
                <td><?php echo e($note($bulletin['moyenne_classe'])); ?></td>
                <td class="cle">Plus forte / plus faible</td>
                <td><?php echo e($note($bulletin['moyenne_max'])); ?> / <?php echo e($note($bulletin['moyenne_min'])); ?></td>
            </tr>
            <?php if(($bulletin['absences_non_justifiees'] ?? null) !== null || ($bulletin['absences_justifiees'] ?? null) !== null || ($bulletin['sanctions'] ?? null)): ?>
                <tr>
                    <td class="cle">Absences (nj / j)</td>
                    <td><?php echo e($bulletin['absences_non_justifiees'] ?? 0); ?> h / <?php echo e($bulletin['absences_justifiees'] ?? 0); ?> h</td>
                    <td class="cle">Sanctions</td>
                    <td><?php echo e($bulletin['sanctions'] ?? '—'); ?></td>
                </tr>
            <?php endif; ?>
            <?php if(!empty($bulletin['observation'])): ?>
                <tr>
                    <td class="cle">Observation du conseil</td>
                    <td colspan="3"><?php echo e($bulletin['observation']); ?></td>
                </tr>
            <?php endif; ?>
        </table>

        <div class="pied">
            <span>Document établi le <?php echo e(now()->format('d/m/Y')); ?>.</span>
            <span>Ce qui est imprimé est ce qui est calculé — moyennes pondérées par coefficient.</span>
        </div>
    </div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</body>
</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/bulletin-classique.blade.php ENDPATH**/ ?>