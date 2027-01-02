
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title><?php echo e($titre); ?></title>
    <style>
        @page { margin: 9mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11.5px; line-height: 1.25; color: #111; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 2.6px 2.5px; word-wrap: break-word; }
        .grille th { background: #e4e8ee; font-size: 10.4px; }
        .stats th { background: #e4e8ee; text-align: left; width: 12%; }
        .stats td { width: 21.3%; font-weight: bold; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        .nue, .nue td { border: none; }
        h1 { font-size: 15.5px; text-align: center; margin: 2px 0; }
        h2 { font-size: 12px; margin: 7px 0 3px; }
        .sous-titre { text-align: center; font-size: 11.5px; margin-bottom: 6px; }
        .resume td { border: none; padding: 1px 6px 1px 0; font-size: 11px; }
        .signatures td { border: none; text-align: center; height: 40px; vertical-align: top; }
        .filigrane {
            position: fixed; top: 220px; left: 120px; width: 800px; text-align: center;
            font-size: 80px; font-weight: bold; color: #c8102e; opacity: 0.12; transform: rotate(-25deg);
        }
        <?php if($word ?? false): ?>
            /* Word : forcer l'orientation paysage (le PV est large). */
            @page Section1 { size: 29.7cm 21cm; margin: 1cm; mso-page-orientation: landscape; }
            div.Section1 { page: Section1; }
        <?php endif; ?>
    </style>
</head>

<body>
    <?php if($word ?? false): ?><div class="Section1"><?php endif; ?>
    <?php if($filigrane): ?>
        <div class="filigrane"><?php echo e($filigrane); ?></div>
    <?php endif; ?>

    <?php echo $__env->make('pdf.partials.entete', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <h1><?php echo e($titre); ?></h1>
    <div class="sous-titre">
        Classe : <span class="b"><?php echo e($classe['nom'] ?: $classe['code']); ?></span> —
        <?php echo e($periode); ?> — Année Scolaire : <?php echo e($annee); ?>

    </div>

    
    <table class="grille stats">
        <tr>
            <th>Effectif (F / G / Total)</th>
            <td><?php echo e($filles); ?> / <?php echo e($garcons); ?> / <?php echo e($effectif); ?></td>
            <th>Taux de participation</th>
            <td><?php echo e($taux_participation); ?></td>
            <th>Moyenne la plus forte</th>
            <td><?php echo e($moyenne_max); ?></td>
        </tr>
        <tr>
            <th>Élèves évalués</th>
            <td><?php echo e($evalues); ?></td>
            <th>Moyennes ≥ <?php echo e($seuil_moyenne); ?> / 100</th>
            <td><?php echo e($nb_moyennes_sup); ?> (<?php echo e($pct_moyennes_sup); ?>)</td>
            <th>Moyenne la plus faible</th>
            <td><?php echo e($moyenne_min); ?></td>
        </tr>
        <tr>
            <th>Moyenne générale</th>
            <td><?php echo e($moyenne_classe); ?></td>
            <th>Total heures d'absences</th>
            <td><?php echo e($total_heures_absences); ?> h</td>
            <th>Moyenne d'heures d'absences</th>
            <td><?php echo e($moyenne_heures_absences); ?> h</td>
        </tr>
    </table>

    
    <table class="nue">
        <tr class="nue">
            <td class="nue" style="width:49%;padding-right:6px;vertical-align:top">
                <h2>Les premiers de la classe</h2>
                <table class="grille">
                    <thead>
                        <tr><th style="width:12%">Rang</th><th>Nom et prénoms</th><th style="width:12%">Sexe</th><th style="width:16%">Moyenne</th></tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $premiers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr><td class="c"><?php echo e($p['rang']); ?></td><td><?php echo e($p['nom_complet']); ?></td><td class="c"><?php echo e($p['sexe']); ?></td><td class="c b"><?php echo e($p['moyenne']); ?></td></tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr><td colspan="4" class="c">—</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </td>
            <td class="nue" style="width:49%;vertical-align:top">
                <h2>Les derniers de la classe</h2>
                <table class="grille">
                    <thead>
                        <tr><th style="width:12%">Rang</th><th>Nom et prénoms</th><th style="width:12%">Sexe</th><th style="width:16%">Moyenne</th></tr>
                    </thead>
                    <tbody>
                        <?php $__empty_1 = true; $__currentLoopData = $derniers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr><td class="c"><?php echo e($p['rang']); ?></td><td><?php echo e($p['nom_complet']); ?></td><td class="c"><?php echo e($p['sexe']); ?></td><td class="c b"><?php echo e($p['moyenne']); ?></td></tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr><td colspan="4" class="c">—</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    
    <table class="resume" style="margin-top:6px">
        <tr>
            <td class="b" style="width:11%">Décisions :</td>
            <?php $__currentLoopData = $decisions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $libelle => $nombre): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <td><?php echo e($libelle); ?> : <span class="b"><?php echo e($nombre); ?></span></td>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </tr>
        <?php if(count($sanctions)): ?>
            <tr>
                <td class="b">Sanctions :</td>
                <?php $__currentLoopData = $sanctions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $s): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <td><?php echo e($s['libelle']); ?> : <span class="b"><?php echo e($s['nombre']); ?></span></td>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tr>
        <?php endif; ?>
        <?php if(count($distinctions)): ?>
            <tr>
                <td class="b">Distinctions :</td>
                <?php $__currentLoopData = $distinctions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $d): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <td><?php echo e($d['libelle']); ?> : <span class="b"><?php echo e($d['nombre']); ?></span></td>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tr>
        <?php endif; ?>
    </table>

    <h2>Résultats par élève</h2>
    <table class="grille">
        <thead>
            <tr>
                <th style="width:5%">Rang</th>
                <th style="width:10%">Matricule national</th>
                <th style="width:18%">Nom et prénoms</th>
                <th style="width:4%">Sexe</th>
                <th style="width:7%">Statut</th>
                <th style="width:6%">Moyenne</th>
                <th style="width:5%">Mention</th>
                <th style="width:5%">Crédits</th>
                <th style="width:6%">Comp. non val.</th>
                <th style="width:5%">Abs. NJ (h)</th>
                <th style="width:10%">Sanction</th>
                <th style="width:9%">Décision</th>
                <th style="width:10%">Observation</th>
            </tr>
        </thead>
        <tbody>
            <?php $__currentLoopData = $eleves; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $e): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <tr>
                    <td class="c"><?php echo e($e['rang']); ?></td>
                    <td><?php echo e($e['matricule']); ?></td>
                    <td><?php echo e($e['nom_complet']); ?></td>
                    <td class="c"><?php echo e($e['sexe']); ?></td>
                    <td class="c"><?php echo e($e['statut']); ?></td>
                    <td class="c b"><?php echo e($e['moyenne']); ?></td>
                    <td class="c"><?php echo e($e['mention']); ?></td>
                    <td class="c"><?php echo e($e['credits']); ?></td>
                    <td class="c"><?php echo e($e['non_validees']); ?></td>
                    <td class="c"><?php echo e($e['absences_non_justifiees']); ?></td>
                    <td><?php echo e($e['sanction']); ?></td>
                    <td class="b"><?php echo e($e['decision'] ?? '—'); ?><?php echo e($e['modifiee'] ? ' *' : ''); ?></td>
                    <td><?php echo e($e['observation']); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </tbody>
    </table>
    <div style="font-size:7px;margin-top:2px">* décision modifiée par le conseil de classe.</div>

    <h2>Compétences validées par module</h2>
    <table class="grille">
        <thead>
            <tr>
                <th style="width:56%">Module</th>
                <th style="width:10%">Élèves notés</th>
                <th style="width:12%">Élèves ayant validé</th>
                <th style="width:10%">Taux</th>
                <th style="width:12%">Moyenne du module</th>
            </tr>
        </thead>
        <tbody>
            <?php $__currentLoopData = $modules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $m): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <tr>
                    <td><?php echo e($m['intitule']); ?></td>
                    <td class="c"><?php echo e($m['notes']); ?></td>
                    <td class="c"><?php echo e($m['validees']); ?></td>
                    <td class="c b"><?php echo e($m['taux']); ?></td>
                    <td class="c"><?php echo e($m['moyenne']); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </tbody>
    </table>

    <h2>Liste des participants au conseil de classe</h2>
    <table class="grille">
        <thead>
            <tr><th style="width:5%">N°</th><th style="width:45%">Noms et prénoms</th><th style="width:25%">Fonction</th><th style="width:25%">Signature</th></tr>
        </thead>
        <tbody>
            <?php for($i = 1; $i <= 10; $i++): ?>
                <tr><td class="c"><?php echo e($i); ?></td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
            <?php endfor; ?>
        </tbody>
    </table>

    <table class="signatures" style="margin-top:10px">
        <tr>
            <td style="width:50%">Le Professeur principal</td>
            <td style="width:50%">
                Le Chef d'établissement, président du conseil
                <?php if($valide_le): ?>
                    <br><span style="font-size:7px">Conseil validé le <?php echo e($valide_le); ?></span>
                <?php endif; ?>
            </td>
        </tr>
    </table>
    <?php if($word ?? false): ?></div><?php endif; ?>
</body>

</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/pv-conseil.blade.php ENDPATH**/ ?>