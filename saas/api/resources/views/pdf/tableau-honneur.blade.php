{{--
|--------------------------------------------------------------------------
| Tableau d'honneur — certificat A4 paysage, bilingue FR/EN (une page/élève)
|--------------------------------------------------------------------------
| Adapté pour dompdf (moteur du projet) : pas de clip-path, de linear-gradient,
| de CSS grid ni de flexbox — tout est en tables et positions absolues, avec
| des aplats pleins. Les polices DejaVu (fournies par dompdf) gèrent les
| accents FR et l'anglais ; le rendu reste élégant sans accès réseau.
|
| Variables : $eleves (liste de fiches) OU $eleve (une fiche) ; chaque fiche
| expose nom, classe, trimestre, moyenne, annee_scolaire, date. $etablissement
| surcharge les libellés d'en-tête. Un champ null → ligne pointillée.
--}}
@php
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
@endphp
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Tableau d'honneur — {{ $cfg['ecole_fr'] }}</title>
<style>
    @page { margin: 0; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body { font-family: 'DejaVu Sans', sans-serif; color: {{ $nuit }}; }
    .serif { font-family: 'DejaVu Serif', serif; }
    /* A4 paysage à 96 dpi = 1122,5 × 793,7 px. On reste juste en dessous pour
       qu'un certificat tienne exactement sur une page (sinon dompdf déborde). */
    .page { position: relative; width: 1122px; height: 792px; background: {{ $ivoire }}; page-break-after: always; }
    .page.last { page-break-after: auto; }
    .entete { font-size: 11.5px; font-weight: bold; letter-spacing: 0.06em; color: {{ $nuit }}; }
    .devise { font-size: 14px; font-style: italic; color: #3A4A63; }
    .min { font-size: 10px; font-weight: bold; color: #3A4A63; margin-top: 2px; }
    .ecole { font-size: 11.5px; font-weight: bold; letter-spacing: 0.08em; color: {{ $orFonce }}; margin-top: 5px; }
    .label { font-size: 9px; font-weight: bold; letter-spacing: 0.12em; color: {{ $ardoise }}; margin-top: 5px; }
    .champ { font-size: 21px; height: 30px; line-height: 30px; border-bottom: 1.2px solid {{ $or }}; }
    .vide { height: 30px; border-bottom: 1.2px dotted {{ $or }}; }
</style>
</head>
<body>
@foreach($liste as $i => $fiche)
@php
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
@endphp
<div class="page @if($loop->last) last @endif">

    {{-- Bandes d'angle (aplats dompdf-safe) --}}
    <div style="position:absolute;top:0;right:0;width:230px;height:14px;background:{{ $or }}"></div>
    <div style="position:absolute;top:0;right:0;width:14px;height:230px;background:{{ $nuit }}"></div>
    <div style="position:absolute;bottom:0;left:0;width:230px;height:14px;background:{{ $or }}"></div>
    <div style="position:absolute;bottom:0;left:0;width:14px;height:230px;background:{{ $nuit }}"></div>

    {{-- Cartouche + double filet --}}
    <div style="position:absolute;top:30px;left:30px;right:30px;bottom:30px;background:{{ $ivoire }}"></div>
    <div style="position:absolute;top:22px;left:22px;right:22px;bottom:22px;border:1px solid {{ $or }}"></div>
    <div style="position:absolute;top:30px;left:30px;right:30px;bottom:30px;border:2.5px solid {{ $nuit }}"></div>

    {{-- En-tête bilingue --}}
    <table style="position:absolute;top:56px;left:78px;right:78px;border-collapse:collapse;width:auto">
        <tr>
            <td style="width:330px;text-align:center;vertical-align:top;line-height:1.4">
                @foreach($cfg['entete_gauche'] as $k => $ligne)
                    @if($ligne !== '')<div class="{{ $k === 0 ? 'entete' : ($k === 1 ? 'devise serif' : 'min') }}">{{ $ligne }}</div>@endif
                @endforeach
                @if($ecoleFr)<div class="ecole">{{ mb_strtoupper($ecoleFr, 'UTF-8') }}</div>@endif
            </td>
            <td style="text-align:center;vertical-align:top;padding-top:6px">
                <div style="font-size:18px;color:{{ $or }};line-height:1.1">&#9830;</div>
            </td>
            <td style="width:330px;text-align:center;vertical-align:top;line-height:1.4">
                @foreach($cfg['entete_droite'] as $k => $ligne)
                    @if($ligne !== '')<div class="{{ $k === 0 ? 'entete' : ($k === 1 ? 'devise serif' : 'min') }}">{{ $ligne }}</div>@endif
                @endforeach
                @if($ecoleEn)<div class="ecole">{{ mb_strtoupper($ecoleEn, 'UTF-8') }}</div>@endif
            </td>
        </tr>
    </table>

    {{-- Titre --}}
    <div style="position:absolute;top:198px;left:60px;right:60px;text-align:center">
        <div class="serif" style="font-size:54px;font-weight:bold;letter-spacing:0.05em;color:{{ $nuit }}">TABLEAU D'HONNEUR</div>
        <div style="font-size:16px;font-weight:bold;letter-spacing:0.3em;color:{{ $orFonce }};margin-top:8px">— HONOR ROLL —</div>
        <div class="serif" style="font-size:21px;color:{{ $nuit }};margin-top:16px">Le {{ $ecoleFr ?: '…' }} félicite</div>
        <div class="serif" style="font-size:14px;font-style:italic;color:{{ $ardoise }}">The {{ $ecoleEn ?: '…' }} congratulates</div>
    </div>

    {{-- Nom de l'élève --}}
    <div style="position:absolute;top:358px;left:150px;right:150px;text-align:center">
        @if($nom)
            <div class="serif" style="font-size:38px;font-weight:bold;height:50px;line-height:50px;border-bottom:1.2px solid {{ $or }}">{{ $nom }}</div>
        @else
            <div style="height:50px;border-bottom:1.5px dotted {{ $or }}"></div>
        @endif
        <div class="label" style="letter-spacing:0.14em;font-size:9.5px">NOM ET PRÉNOM DE L'ÉLÈVE · STUDENT'S FULL NAME</div>
    </div>

    {{-- Classe / Trimestre / Moyenne / Année --}}
    <table style="position:absolute;top:452px;left:90px;right:90px;border-collapse:collapse;width:auto">
        <tr>
            @foreach($champs as $c)
                <td style="width:25%;text-align:center;padding:0 13px;vertical-align:top">
                    <div class="serif {{ $c['v'] !== null && $c['v'] !== '' ? 'champ' : 'vide' }}">{{ $c['v'] }}</div>
                    <div class="label">{{ $c['l'] }}</div>
                </td>
            @endforeach
        </tr>
    </table>

    {{-- Mention du conseil de classe --}}
    <div style="position:absolute;top:560px;left:130px;right:130px;text-align:center">
        <div class="serif" style="font-size:19px;line-height:1.5;color:{{ $nuit }}">Pour ses efforts remarquables, son travail régulier et son attitude positive, le Conseil de Classe l'encourage à franchir une nouvelle étape vers l'Excellence.</div>
        <div style="font-size:12px;font-style:italic;line-height:1.45;color:{{ $ardoise }};margin-top:6px">For noticeable efforts, consistent work and positive attitude, the Class Council encourages further efforts to reach higher levels of success.</div>
    </div>

    {{-- Pied de page : date · sceau · signataire --}}
    <table style="position:absolute;bottom:58px;left:78px;right:78px;border-collapse:collapse;width:auto">
        <tr>
            <td style="width:280px;vertical-align:bottom">
                @if($dateDoc)
                    <div class="serif" style="font-size:18px;height:22px;line-height:22px;border-bottom:1.2px solid {{ $or }}">{{ $dateDoc }}</div>
                @else
                    <div style="height:22px;border-bottom:1.2px dotted {{ $or }}"></div>
                @endif
                <div style="font-size:11px;color:{{ $nuit }};margin-top:6px">Fait à {{ $cfg['ville'] ?: '…' }}, le</div>
                <div style="font-size:10px;font-style:italic;color:{{ $ardoise }}">Done at {{ $cfg['ville'] ?: '…' }}, on</div>
            </td>
            <td style="text-align:center;vertical-align:bottom">
                {{-- Sceau en HTML (dompdf gère border-radius) --}}
                <div style="width:88px;height:88px;border:1px solid {{ $or }};border-radius:50%;margin:0 auto;padding:4px">
                    <div style="width:78px;height:78px;border:2.5px solid {{ $or }};border-radius:50%;background:#FBF4E2">
                        <div style="font-size:34px;color:{{ $or }};line-height:72px">&#9733;</div>
                    </div>
                </div>
            </td>
            <td style="width:280px;text-align:center;vertical-align:bottom">
                <div style="height:22px;border-bottom:1.2px dotted {{ $or }}"></div>
                <div style="font-size:11.5px;font-weight:bold;letter-spacing:0.08em;color:{{ $nuit }};margin-top:6px">{{ $cfg['signataire'] }}</div>
                <div style="font-size:10px;font-style:italic;color:{{ $ardoise }}">{{ $cfg['signataire_en'] }}</div>
            </td>
        </tr>
    </table>

</div>
@endforeach
</body>
</html>
