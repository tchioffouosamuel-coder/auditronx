{{--
    Bas du bulletin, après le tableau des notes. Organisé comme les bulletins
    smapp : une synthèse en trois colonnes — Résultats de l'élève, Conduite
    (heures d'absences et sanctions, saisies au conseil), Profil de la classe —
    puis la position dans le groupe et la légende APC, et enfin la décision du
    conseil de classe et les signatures.

    Les choix s'impriment en « [X] / [ ] », comme sur le modèle : on voit aussi
    ce qui n'a pas été retenu. Le rang n'y figure pas : le modèle ne l'imprime
    pas, il reste au PV.
--}}
@php($s = $page['synthese'])
@php($p = $page['pied'])
@php($case = fn (bool $cochee) => $cochee ? '[X]' : '[ ]')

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
                <p><span class="k">Moyenne générale :</span> <span class="v">{{ $s['moyenne'] }} / 100</span></p>
                <p><span class="k">Crédits capitalisés :</span> <span class="v">{{ $p['credits'] }}</span></p>
                <p><span class="k">Mention :</span> <span class="v">{{ $p['mention'] }}</span></p>
                <p><span class="k">Compétences :</span> <span class="v">{{ $p['competences'] }}</span></p>
            </td>
            <td>
                <p><span class="k">Absences non justifiées :</span> <span class="v">{{ $s['absences_non_justifiees'] }} h</span></p>
                <p><span class="k">Absences justifiées :</span> <span class="v">{{ $s['absences_justifiees'] }} h</span></p>
                <p><span class="k">Sanction(s) :</span> <span class="v {{ $s['sanctions'] ? 'rouge' : '' }}">{{ $s['sanctions'] ?: 'Néant' }}</span></p>
            </td>
            <td>
                <p><span class="k">Effectif :</span> <span class="v">{{ $page['effectif'] }}</span></p>
                <p><span class="k">Moyenne de la classe :</span> <span class="v">{{ $s['moyenne_classe'] }} / 100</span></p>
                <p><span class="k">Moyenne la plus forte :</span> <span class="v">{{ $s['moyenne_max'] }} / 100</span></p>
                <p><span class="k">Moyenne la plus faible :</span> <span class="v">{{ $s['moyenne_min'] }} / 100</span></p>
            </td>
        </tr>
    </tbody>
</table>

<div class="ligne">
    <span class="b">Position par rapport au groupe :</span>
    @foreach ($s['positions'] as $valeur => $libelle)
        @if (! $loop->first) | @endif {{ $case($s['position'] === $valeur) }} {{ $libelle }}
    @endforeach
</div>
<table class="legende">
    <tr>
        <td class="b" style="width:11%">Légende APC :</td>
        <td>
            @foreach ($page['legende'] as $mention)
                <span style="margin-right:9px;white-space:nowrap">{{ $mention }}</span>
            @endforeach
        </td>
    </tr>
</table>

<h2>III. DÉCISION DU CONSEIL DE CLASSE</h2>
<div class="ligne">
    <span class="b">Validation des compétences professionnelles :</span>
    {{ $case($s['validation'] === \App\Services\BaremeApc::VALIDATION_OUI) }} OUI
    {{ $case($s['validation'] === \App\Services\BaremeApc::VALIDATION_NON_PARTIEL) }} NON / PARTIEL
</div>
<div class="ligne">
    <span class="b">DÉCISION GLOBALE :</span>
    @foreach ($s['decisions'] as $valeur => $libelle)
        {{ $case($s['decision'] === $valeur) }} <span class="rouge b">{{ $libelle }}</span>
    @endforeach
</div>
<div class="ligne"><span class="b">Observation du conseil :</span> {{ $s['observation'] }}</div>

<table class="signatures">
    <tr>
        <td style="width:25%">Le Parent</td>
        <td style="width:25%">Le Professeur principal</td>
        <td style="width:25%">Le Censeur</td>
        <td style="width:25%">
            Le Chef d'établissement
            @if ($page['valide_le'])
                <br><span style="font-size:7px">Conseil du {{ $page['valide_le'] }}</span>
            @endif
        </td>
    </tr>
</table>
