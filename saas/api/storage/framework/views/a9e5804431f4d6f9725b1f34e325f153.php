
<?php
    $cfg = array_merge([
        // Lignes officielles de l'en-tête (hiérarchie géographique) ; le nom de
        // l'école vient à part (ecole_fr/ecole_en) pour la phrase « Le … félicite ».
        'entete_gauche' => ['RÉPUBLIQUE DU CAMEROUN', 'Paix — Travail — Patrie', "MINISTÈRE DE L'ENSEIGNEMENT SECONDAIRE"],
        'entete_droite' => ['REPUBLIC OF CAMEROON', 'Peace — Work — Fatherland', 'MINISTRY OF SECONDARY EDUCATION'],
        'ecole_fr' => '',
        'ecole_en' => '',
        'ville' => '',
        'signataire' => "LE CHEF D'ÉTABLISSEMENT",
        'signataire_en' => 'The Principal',
    ], array_filter($etablissement ?? [], fn ($v) => $v !== null && $v !== '' && $v !== []));

    $liste = isset($eleves) ? $eleves : [$eleve ?? null];
    $ecoleFr = (string) $cfg['ecole_fr'];
    $ecoleEn = (string) ($cfg['ecole_en'] ?: $cfg['ecole_fr']);

    $or = '#C9A227'; $orFonce = '#8A5F16'; $nuit = '#10233F'; $ardoise = '#5A6B84'; $ivoire = '#FCFAF4';
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Tableau d'honneur — <?php echo e($cfg['ecole_fr']); ?></title>
<style>
    @page { margin: 0; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body { font-family: 'DejaVu Sans', sans-serif; color: <?php echo e($nuit); ?>; }
    .serif { font-family: 'DejaVu Serif', serif; }
    /* A4 paysage à 96 dpi = 1122,5 × 793,7 px. On reste juste en dessous pour
       qu'un certificat tienne exactement sur une page (sinon dompdf déborde). */
    .page { position: relative; width: 1122px; height: 792px; background: <?php echo e($ivoire); ?>; page-break-after: always; }
    .page.last { page-break-after: auto; }
    .entete { font-size: 11.5px; font-weight: bold; letter-spacing: 0.06em; color: <?php echo e($nuit); ?>; }
    .devise { font-size: 14px; font-style: italic; color: #3A4A63; }
    .min { font-size: 10px; font-weight: bold; color: #3A4A63; margin-top: 2px; }
    .ecole { font-size: 11.5px; font-weight: bold; letter-spacing: 0.08em; color: <?php echo e($orFonce); ?>; margin-top: 5px; }
    .label { font-size: 9px; font-weight: bold; letter-spacing: 0.12em; color: <?php echo e($ardoise); ?>; margin-top: 5px; }
    .champ { font-size: 21px; height: 30px; line-height: 30px; border-bottom: 1.2px solid <?php echo e($or); ?>; }
    .vide { height: 30px; border-bottom: 1.2px dotted <?php echo e($or); ?>; }
</style>
</head>
<body>
<?php $__currentLoopData = $liste; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $i => $fiche): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<?php
    $nom = data_get($fiche, 'nom');
    $classe = data_get($fiche, 'classe');
    $trim = data_get($fiche, 'trimestre');
    $moyenne = data_get($fiche, 'moyenne');
    $annee = data_get($fiche, 'annee_scolaire');
    $dateDoc = data_get($fiche, 'date');
    $champs = [
        ['v' => $classe,  'l' => 'CLASSE · CLASS'],
        ['v' => $trim,    'l' => 'TRIMESTRE · TERM'],
        ['v' => $moyenne, 'l' => 'MOYENNE · AVERAGE'],
        ['v' => $annee,   'l' => 'ANNÉE SCOLAIRE · SCHOOL YEAR'],
    ];
?>
<div class="page <?php if($loop->last): ?> last <?php endif; ?>">

    
    <div style="position:absolute;top:0;right:0;width:230px;height:14px;background:<?php echo e($or); ?>"></div>
    <div style="position:absolute;top:0;right:0;width:14px;height:230px;background:<?php echo e($nuit); ?>"></div>
    <div style="position:absolute;bottom:0;left:0;width:230px;height:14px;background:<?php echo e($or); ?>"></div>
    <div style="position:absolute;bottom:0;left:0;width:14px;height:230px;background:<?php echo e($nuit); ?>"></div>

    
    <div style="position:absolute;top:30px;left:30px;right:30px;bottom:30px;background:<?php echo e($ivoire); ?>"></div>
    <div style="position:absolute;top:22px;left:22px;right:22px;bottom:22px;border:1px solid <?php echo e($or); ?>"></div>
    <div style="position:absolute;top:30px;left:30px;right:30px;bottom:30px;border:2.5px solid <?php echo e($nuit); ?>"></div>

    
    <table style="position:absolute;top:56px;left:78px;right:78px;border-collapse:collapse;width:auto">
        <tr>
            <td style="width:330px;text-align:center;vertical-align:top;line-height:1.4">
                <?php $__currentLoopData = $cfg['entete_gauche']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $k => $ligne): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if($ligne !== ''): ?><div class="<?php echo e($k === 0 ? 'entete' : ($k === 1 ? 'devise serif' : 'min')); ?>"><?php echo e($ligne); ?></div><?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php if($ecoleFr): ?><div class="ecole"><?php echo e(mb_strtoupper($ecoleFr, 'UTF-8')); ?></div><?php endif; ?>
            </td>
            <td style="text-align:center;vertical-align:top;padding-top:6px">
                <div style="font-size:18px;color:<?php echo e($or); ?>;line-height:1.1">&#9830;</div>
            </td>
            <td style="width:330px;text-align:center;vertical-align:top;line-height:1.4">
                <?php $__currentLoopData = $cfg['entete_droite']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $k => $ligne): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if($ligne !== ''): ?><div class="<?php echo e($k === 0 ? 'entete' : ($k === 1 ? 'devise serif' : 'min')); ?>"><?php echo e($ligne); ?></div><?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php if($ecoleEn): ?><div class="ecole"><?php echo e(mb_strtoupper($ecoleEn, 'UTF-8')); ?></div><?php endif; ?>
            </td>
        </tr>
    </table>

    
    <div style="position:absolute;top:198px;left:60px;right:60px;text-align:center">
        <div class="serif" style="font-size:54px;font-weight:bold;letter-spacing:0.05em;color:<?php echo e($nuit); ?>">TABLEAU D'HONNEUR</div>
        <div style="font-size:16px;font-weight:bold;letter-spacing:0.3em;color:<?php echo e($orFonce); ?>;margin-top:8px">— HONOR ROLL —</div>
        <div class="serif" style="font-size:21px;color:<?php echo e($nuit); ?>;margin-top:16px">Le <?php echo e($ecoleFr ?: '…'); ?> félicite</div>
        <div class="serif" style="font-size:14px;font-style:italic;color:<?php echo e($ardoise); ?>">The <?php echo e($ecoleEn ?: '…'); ?> congratulates</div>
    </div>

    
    <div style="position:absolute;top:358px;left:150px;right:150px;text-align:center">
        <?php if($nom): ?>
            <div class="serif" style="font-size:38px;font-weight:bold;height:50px;line-height:50px;border-bottom:1.2px solid <?php echo e($or); ?>"><?php echo e($nom); ?></div>
        <?php else: ?>
            <div style="height:50px;border-bottom:1.5px dotted <?php echo e($or); ?>"></div>
        <?php endif; ?>
        <div class="label" style="letter-spacing:0.14em;font-size:9.5px">NOM ET PRÉNOM DE L'ÉLÈVE · STUDENT'S FULL NAME</div>
    </div>

    
    <table style="position:absolute;top:452px;left:90px;right:90px;border-collapse:collapse;width:auto">
        <tr>
            <?php $__currentLoopData = $champs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <td style="width:25%;text-align:center;padding:0 13px;vertical-align:top">
                    <div class="serif <?php echo e($c['v'] !== null && $c['v'] !== '' ? 'champ' : 'vide'); ?>"><?php echo e($c['v']); ?></div>
                    <div class="label"><?php echo e($c['l']); ?></div>
                </td>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </tr>
    </table>

    
    <div style="position:absolute;top:560px;left:130px;right:130px;text-align:center">
        <div class="serif" style="font-size:19px;line-height:1.5;color:<?php echo e($nuit); ?>">Pour ses efforts remarquables, son travail régulier et son attitude positive, le Conseil de Classe l'encourage à franchir une nouvelle étape vers l'Excellence.</div>
        <div style="font-size:12px;font-style:italic;line-height:1.45;color:<?php echo e($ardoise); ?>;margin-top:6px">For noticeable efforts, consistent work and positive attitude, the Class Council encourages further efforts to reach higher levels of success.</div>
    </div>

    
    <table style="position:absolute;bottom:58px;left:78px;right:78px;border-collapse:collapse;width:auto">
        <tr>
            <td style="width:280px;vertical-align:bottom">
                <?php if($dateDoc): ?>
                    <div class="serif" style="font-size:18px;height:22px;line-height:22px;border-bottom:1.2px solid <?php echo e($or); ?>"><?php echo e($dateDoc); ?></div>
                <?php else: ?>
                    <div style="height:22px;border-bottom:1.2px dotted <?php echo e($or); ?>"></div>
                <?php endif; ?>
                <div style="font-size:11px;color:<?php echo e($nuit); ?>;margin-top:6px">Fait à <?php echo e($cfg['ville'] ?: '…'); ?>, le</div>
                <div style="font-size:10px;font-style:italic;color:<?php echo e($ardoise); ?>">Done at <?php echo e($cfg['ville'] ?: '…'); ?>, on</div>
            </td>
            <td style="text-align:center;vertical-align:bottom">
                
                <div style="width:88px;height:88px;border:1px solid <?php echo e($or); ?>;border-radius:50%;margin:0 auto;padding:4px">
                    <div style="width:78px;height:78px;border:2.5px solid <?php echo e($or); ?>;border-radius:50%;background:#FBF4E2">
                        <div style="font-size:34px;color:<?php echo e($or); ?>;line-height:72px">&#9733;</div>
                    </div>
                </div>
            </td>
            <td style="width:280px;text-align:center;vertical-align:bottom">
                <div style="height:22px;border-bottom:1.2px dotted <?php echo e($or); ?>"></div>
                <div style="font-size:11.5px;font-weight:bold;letter-spacing:0.08em;color:<?php echo e($nuit); ?>;margin-top:6px"><?php echo e($cfg['signataire']); ?></div>
                <div style="font-size:10px;font-style:italic;color:<?php echo e($ardoise); ?>"><?php echo e($cfg['signataire_en']); ?></div>
            </td>
        </tr>
    </table>

</div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</body>
</html>
<?php /**PATH C:\laragon\www\auditron-qr\saas\api\resources\views/pdf/tableau-honneur.blade.php ENDPATH**/ ?>