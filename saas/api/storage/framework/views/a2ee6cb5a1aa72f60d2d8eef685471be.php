
<?php ($s = $page['synthese']); ?>
<?php ($p = $page['pied']); ?>
<?php ($case = fn (bool $cochee) => $cochee ? '[X]' : '[ ]'); ?>

<h2>II. SYNTHÈSE DES RÉSULTATS ET CONDUITE</h2>
<table class="synth">
    <thead>
        <tr>
            <th style="width:34%">RÉSULTATS DE L'ÉLÈVE</th>
            <th style="width:33%">CONDUITE</th>
            <th style="width:33%">PROFIL DE LA CLASSE</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>
                <p><span class="k">Moyenne générale :</span> <span class="v"><?php echo e($s['moyenne']); ?> / 100</span></p>
                <p><span class="k">Rang :</span> <span class="v"><?php echo e($s['rang']); ?><?php if($s['effectif_classe']): ?> / <?php echo e($s['effectif_classe']); ?><?php endif; ?></span></p>
                <p><span class="k">Crédits capitalisés :</span> <span class="v"><?php echo e($p['credits']); ?></span></p>
                <p><span class="k">Mention :</span> <span class="v"><?php echo e($p['mention']); ?></span></p>
                <p><span class="k">Compétences :</span> <span class="v"><?php echo e($p['competences']); ?></span></p>
            </td>
            <td>
                <p><span class="k">Absences non justifiées :</span> <span class="v"><?php echo e($s['absences_non_justifiees']); ?> h</span></p>
                <p><span class="k">Absences justifiées :</span> <span class="v"><?php echo e($s['absences_justifiees']); ?> h</span></p>
                <p><span class="k">Sanction(s) :</span> <span class="v <?php echo e($s['sanctions'] ? 'rouge' : ''); ?>"><?php echo e($s['sanctions'] ?: '—'); ?></span></p>
            </td>
            <td>
                <p><span class="k">Effectif :</span> <span class="v"><?php echo e($page['effectif']); ?></span></p>
                <p><span class="k">Moyenne de la classe :</span> <span class="v"><?php echo e($s['moyenne_classe']); ?> / 100</span></p>
                <p><span class="k">Moyenne la plus forte :</span> <span class="v"><?php echo e($s['moyenne_max']); ?> / 100</span></p>
                <p><span class="k">Moyenne la plus faible :</span> <span class="v"><?php echo e($s['moyenne_min']); ?> / 100</span></p>
                <p><span class="k">Taux de réussite :</span> <span class="v"><?php echo e($s['taux_reussite']); ?></span></p>
            </td>
        </tr>
    </tbody>
</table>

<table class="grille decision">
    <tr>
        <td class="lbl" style="width:36%">Position par rapport au groupe</td>
        <td>
            <?php $__currentLoopData = $s['positions']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $valeur => $libelle): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php if(! $loop->first): ?> &nbsp;&nbsp; <?php endif; ?> <?php echo e($case($s['position'] === $valeur)); ?> <?php echo e($libelle); ?>

            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </td>
    </tr>
</table>
<table class="legende">
    <tr>
        <td class="b" style="width:11%">Légende APC :</td>
        <td>
            <?php $__currentLoopData = $page['legende']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $mention): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <span style="margin-right:9px;white-space:nowrap"><?php echo e($mention); ?></span>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </td>
    </tr>
</table>

<h2>III. DÉCISION DU CONSEIL DE CLASSE</h2>
<table class="grille decision">
    <tr>
        <td class="lbl" style="width:36%">Validation des compétences professionnelles</td>
        <td>
            <?php echo e($case($s['validation'] === \App\Services\BaremeApc::VALIDATION_OUI)); ?> OUI
            &nbsp;&nbsp; <?php echo e($case($s['validation'] === \App\Services\BaremeApc::VALIDATION_NON_PARTIEL)); ?> NON / PARTIEL
        </td>
    </tr>
    <tr>
        <td class="lbl">Décision globale</td>
        <td>
            <?php $__currentLoopData = $s['decisions']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $valeur => $libelle): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php if(! $loop->first): ?> &nbsp;&nbsp; <?php endif; ?> <?php echo e($case(in_array($valeur, $s['decisions_cochees'], true))); ?> <span class="rouge b"><?php echo e($libelle); ?></span>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </td>
    </tr>
    <tr>
        <td class="lbl">Observation du conseil</td>
        <td><?php echo e($s['observation']); ?></td>
    </tr>
</table>

<table class="signatures">
    <tr>
        <td style="width:33%">Le Parent</td>
        <td style="width:33%">Le Professeur principal</td>
        <td style="width:34%">
            Le Chef d'établissement
            <?php if($page['valide_le']): ?>
                <br><span style="font-size:7px">Conseil du <?php echo e($page['valide_le']); ?></span>
            <?php endif; ?>
        </td>
    </tr>
</table>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/partials/bulletin-synthese.blade.php ENDPATH**/ ?>