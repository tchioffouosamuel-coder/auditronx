{{--
    Bas du bulletin, après le tableau des notes. Organisé comme les bulletins
    smapp : une synthèse en trois colonnes — Résultats de l'élève, Conduite
    (heures d'absences et sanctions, saisies au conseil), Profil de la classe —
    puis la position dans le groupe et la légende APC, et enfin la décision du
    conseil de classe et les signatures.

    Les choix s'impriment en « [X] / [ ] », comme sur le modèle : on voit aussi
    ce qui n'a pas été retenu. Le rang (par ordre de mérite) figure dans les
    résultats de l'élève, et c'est aussi dans cet ordre que les bulletins
    s'impriment.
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
                <p><span class="k">Rang :</span> <span class="v">{{ $s['rang'] }}@if ($s['effectif_classe']) / {{ $s['effectif_classe'] }}@endif</span></p>
                <p><span class="k">Crédits capitalisés :</span> <span class="v">{{ $p['credits'] }}</span></p>
                <p><span class="k">Mention :</span> <span class="v">{{ $p['mention'] }}</span></p>
                <p><span class="k">Compétences :</span> <span class="v">{{ $p['competences'] }}</span></p>
            </td>
            <td>
                <p><span class="k">Absences non justifiées :</span> <span class="v">{{ $s['absences_non_justifiees'] }} h</span></p>
                <p><span class="k">Absences justifiées :</span> <span class="v">{{ $s['absences_justifiees'] }} h</span></p>
                <p><span class="k">Sanction(s) :</span> <span class="v {{ $s['sanctions'] ? 'rouge' : '' }}">{{ $s['sanctions'] ?: '—' }}</span></p>
            </td>
            <td>
                <p><span class="k">Effectif :</span> <span class="v">{{ $page['effectif'] }}</span></p>
                <p><span class="k">Moyenne de la classe :</span> <span class="v">{{ $s['moyenne_classe'] }} / 100</span></p>
                <p><span class="k">Moyenne la plus forte :</span> <span class="v">{{ $s['moyenne_max'] }} / 100</span></p>
                <p><span class="k">Moyenne la plus faible :</span> <span class="v">{{ $s['moyenne_min'] }} / 100</span></p>
                <p><span class="k">Taux de réussite :</span> <span class="v">{{ $s['taux_reussite'] }}</span></p>
            </td>
        </tr>
    </tbody>
</table>

<table class="grille decision">
    <tr>
        <td class="lbl" style="width:36%">Position par rapport au groupe</td>
        <td>
            @foreach ($s['positions'] as $valeur => $libelle)
                @if (! $loop->first) &nbsp;&nbsp; @endif {{ $case($s['position'] === $valeur) }} {{ $libelle }}
            @endforeach
        </td>
    </tr>
</table>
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
<table class="grille decision">
    <tr>
        <td class="lbl" style="width:36%">Validation des compétences professionnelles</td>
        <td>
            {{ $case($s['validation'] === \App\Services\BaremeApc::VALIDATION_OUI) }} OUI
            &nbsp;&nbsp; {{ $case($s['validation'] === \App\Services\BaremeApc::VALIDATION_NON_PARTIEL) }} NON / PARTIEL
        </td>
    </tr>
    <tr>
        <td class="lbl">Décision globale</td>
        <td>
            @foreach ($s['decisions'] as $valeur => $libelle)
                @if (! $loop->first) &nbsp;&nbsp; @endif {{ $case(in_array($valeur, $s['decisions_cochees'], true)) }} <span class="rouge b">{{ $libelle }}</span>
            @endforeach
        </td>
    </tr>
    <tr>
        <td class="lbl">Observation du conseil</td>
        <td>{{ $s['observation'] }}</td>
    </tr>
</table>

<table class="signatures">
    <tr>
        <td style="width:33%">Le Parent</td>
        <td style="width:33%">Le Professeur principal</td>
        <td style="width:34%">
            Le Chef d'établissement
            @if ($page['valide_le'])
                <br><span style="font-size:7px">Conseil du {{ $page['valide_le'] }}</span>
            @endif
        </td>
    </tr>
</table>
