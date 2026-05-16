<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2937; background: #fff; }

  /* ── Header ── */
  .header {
    background: #1e1b4b; color: #fff;
    padding: 10px 14px; margin-bottom: 10px;
    border-bottom: 3px solid #fbbf24;
  }
  .header h1 { font-size: 15px; font-weight: bold; letter-spacing: 0.5px; }
  .header p  { font-size: 9px; color: #c7d2fe; margin-top: 3px; }

  /* ── Table ── */
  table { width: 100%; border-collapse: collapse; table-layout: auto; }

  th, td {
    border: 1px solid #a5b4fc;
    padding: 5px 6px;
    text-align: center;
    vertical-align: middle;
  }

  /* En-têtes UE */
  .th-ue {
    background: #1e1b4b; color: #fff;
    font-size: 9px; font-weight: bold;
    padding: 6px 8px;
  }
  .credits-badge {
    background: #fbbf24; color: #78350f;
    font-size: 8px; font-weight: 900;
    padding: 2px 7px; border-radius: 10px;
    display: inline-block; margin-top: 3px;
  }

  /* En-têtes Cours */
  .th-cours { background: #312e81; color: #fff; font-size: 8px; padding: 5px 6px; }

  /* En-têtes crédit cours */
  .th-credit-cours { background: #3730a3; }
  .credit-badge {
    background: #4338ca; color: #fde68a;
    font-size: 8px; font-weight: bold;
    padding: 2px 5px; border-radius: 8px;
    display: inline-block;
  }

  /* Sous-colonnes CC/Exam/Moy */
  .th-sub { background: #4338ca; color: #c7d2fe; font-size: 8px; text-transform: uppercase; padding: 4px 5px; }
  .th-sub-credit { background: #4338ca; color: #fde68a; font-size: 8px; text-transform: uppercase; padding: 4px 5px; }
  .th-sub-moy    { background: #4338ca; color: #fde68a; font-size: 8px; text-transform: uppercase; padding: 4px 5px; }

  /* Moy UE */
  .th-moy-ue { background: #3730a3; color: #fde68a; font-weight: bold; font-size: 9px; padding: 5px 6px; }

  /* Moy Générale + Rang */
  .th-final { background: #312e81; color: #fff; font-weight: bold; font-size: 9px; padding: 5px 6px; min-width: 60px; }

  /* Colonne Nom */
  .th-nom {
    background: #1e1b4b; color: #fff;
    text-align: left; padding: 5px 8px;
    font-size: 9px; min-width: 130px;
  }

  /* Lignes données */
  .row-even { background: #ffffff; }
  .row-odd  { background: #f5f3ff; }

  .td-nom { text-align: left; padding: 5px 8px; min-width: 130px; }
  .td-nom .name { font-weight: bold; font-size: 9px; color: #1f2937; }
  .td-nom .mat  { font-size: 7px; color: #9ca3af; margin-top: 1px; }

  .td-credit-val { background: #eef2ff; color: #4338ca; font-weight: bold; font-size: 9px; }
  .td-plain { font-size: 9px; color: #374151; }

  /* Couleurs notes */
  .n-tb   { background: #dcfce7; color: #166534; font-weight: bold; }
  .n-bien { background: #dbeafe; color: #1e40af; font-weight: bold; }
  .n-pass { background: #fef9c3; color: #92400e; font-weight: bold; }
  .n-fail { background: #fee2e2; color: #991b1b; font-weight: bold; }
  .n-null { color: #9ca3af; }

  .td-moy-ue  { border: 2px solid #818cf8 !important; font-weight: bold; font-size: 10px; }
  .td-moy-gen { border: 2px solid #4f46e5 !important; font-weight: bold; font-size: 11px; }
  .td-rang    { font-weight: bold; font-size: 9px; color: #374151; }
</style>
</head>
<body>

{{-- ── Header ── --}}
<div class="header">
    <h1>BARBILLARD — RELEVÉ DE NOTES &nbsp;|&nbsp; {{ strtoupper($specialite?->name ?? '—') }} &nbsp;|&nbsp; {{ strtoupper($examen?->titre ?? '—') }}</h1>
    <p>Généré le {{ now()->format('d/m/Y à H:i') }} &nbsp;·&nbsp; Formule : 0.4 × CC + 0.6 × Exam &nbsp;·&nbsp; Moyenne pondérée par crédits UE</p>
</div>

{{-- ── Tableau ── --}}
<table>
    <thead>

        {{-- Ligne 1 : Nom + UEs + Finales --}}
        <tr>
            <th rowspan="4" class="th-nom">Nom &amp; Prénom<br><span style="font-weight:normal;font-size:7px;color:#c7d2fe;">Matricule</span></th>
            @foreach($ues as $ue)
                <th colspan="{{ $ue->cours->count() * 4 + 1 }}" class="th-ue">
                    {{ $ue->code }}@if($ue->name) — {{ $ue->name }}@endif
                    <div><span class="credits-badge">★ {{ $ue->credits ?? '?' }} cr.</span></div>
                </th>
            @endforeach
            <th rowspan="4" class="th-final">Moy.<br>Générale</th>
            <th rowspan="4" class="th-final">Rang</th>
        </tr>

        {{-- Ligne 2 : Cours + Moy UE --}}
        <tr>
            @foreach($ues as $ue)
                @foreach($ue->cours as $cours)
                    <th colspan="4" class="th-cours">{{ $cours->name }}</th>
                @endforeach
                <th rowspan="3" class="th-moy-ue">Moy<br>UE</th>
            @endforeach
        </tr>

        {{-- Ligne 3 : Crédits cours --}}
        <tr>
            @foreach($ues as $ue)
                @foreach($ue->cours as $cours)
                    <th colspan="4" class="th-credit-cours">
                        <span class="credit-badge">{{ $cours->credit ?? '?' }} cr.</span>
                    </th>
                @endforeach
            @endforeach
        </tr>

        {{-- Ligne 4 : Crédit | CC | Exam | Moy --}}
        <tr>
            @foreach($ues as $ue)
                @foreach($ue->cours as $cours)
                    <th class="th-sub-credit">Cr.</th>
                    <th class="th-sub">CC</th>
                    <th class="th-sub">Exam</th>
                    <th class="th-sub-moy">Moy</th>
                @endforeach
            @endforeach
        </tr>

    </thead>
    <tbody>
        @foreach($etudiants as $i => $etudiant)
            @php
                $mg      = $moyGen[$etudiant->id] ?? null;
                $rowCls  = $i % 2 === 0 ? 'row-even' : 'row-odd';
                $noteCls = function($n) {
                    if ($n === null) return 'n-null';
                    if ($n >= 16)   return 'n-tb';
                    if ($n >= 12)   return 'n-bien';
                    if ($n >= 10)   return 'n-pass';
                    return 'n-fail';
                };
            @endphp
            <tr class="{{ $rowCls }}">

                <td class="td-nom">
                    <div class="name">{{ strtoupper($etudiant->name) }}, {{ $etudiant->lastname }}</div>
                    <div class="mat">{{ $etudiant->matricule }}</div>
                </td>

                @foreach($ues as $ue)
                    @foreach($ue->cours as $cours)
                        @php $n = $notes[$etudiant->id][$cours->id] ?? ['cc'=>null,'exam'=>null,'moy'=>null]; @endphp
                        <td class="td-credit-val">{{ $cours->credit ?? '?' }}</td>
                        <td class="td-plain">{{ $n['cc']   !== null ? number_format($n['cc'],2)   : '—' }}</td>
                        <td class="td-plain">{{ $n['exam'] !== null ? number_format($n['exam'],2) : '—' }}</td>
                        <td class="{{ $noteCls($n['moy']) }}">{{ $n['moy'] !== null ? number_format($n['moy'],2) : '—' }}</td>
                    @endforeach
                    @php $mUE = $moyUE[$etudiant->id][$ue->id] ?? null; @endphp
                    <td class="td-moy-ue {{ $noteCls($mUE) }}">{{ $mUE !== null ? number_format($mUE,2) : '—' }}</td>
                @endforeach

                <td class="td-moy-gen {{ $noteCls($mg) }}">{{ $mg !== null ? number_format($mg,2) : '—' }}</td>
                <td class="td-rang">{{ $rangs[$etudiant->id] ?? '—' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

</body>
</html>