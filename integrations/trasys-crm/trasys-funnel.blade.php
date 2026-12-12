<!doctype html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Funnel Fotovoltaico Pro | Trasys CRM</title>
  <style>
    body { font: 1rem/1.5 system-ui, sans-serif; color: #172c25; background: #f5f8f6; margin: 0; }
    main { max-width: 72rem; margin: auto; padding: 1.25rem; }
    .table-region { overflow: auto; border: 1px solid #aebfb7; border-radius: .6rem; background: white; }
    .table-region:focus-visible { outline: 3px solid #1c664d; outline-offset: 3px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: .8rem; text-align: left; vertical-align: top; border-bottom: 1px solid #ccd7d2; }
    thead th { background: #e7f2eb; }
    caption { font-weight: 700; text-align: left; padding: .8rem; }
  </style>
</head>
<body>
  <main>
    <h1>Funnel Fotovoltaico Pro</h1>
    <p>Dal {{ $start->format('d/m/Y') }} al {{ $today->format('d/m/Y') }} (UTC)</p>
    <p>Richieste senza campagna riconosciuta: <strong>{{ $unknown }}</strong></p>
    <div class="table-region" tabindex="0" role="region" aria-labelledby="campaigns">
      <table>
        <caption id="campaigns">Acquisizione per campagna</caption>
        <thead><tr>
          <th scope="col">Campagna</th><th scope="col">Budget pianificato</th><th scope="col">Lead</th><th scope="col">Lead con appuntamento</th><th scope="col">Impression</th>
          <th scope="col">Clic</th><th scope="col">Spesa</th><th scope="col">Costo per lead</th>
          <th scope="col">Costo per appuntamento</th><th scope="col">Ultimo import (UTC)</th>
        </tr></thead>
        <tbody>
        @foreach($rows as $row)
          <tr>
            <th scope="row">{{ $row['label'] }}</th>
            <td>@if($row['budget'] !== null)
              {{ number_format($row['budget']->budget_cents / 100, 2, ',', '.') }} €<br>
              {{ $row['budget']->starts_on }} – {{ $row['budget']->ends_on }}
            @else — @endif</td>
            <td>{{ $row['leads'] }}</td><td>{{ $row['appointments'] }}</td>
            <td>{{ $row['impressions'] ?? '—' }}</td><td>{{ $row['clicks'] ?? '—' }}</td>
            <td>{{ $row['spend'] === null ? '—' : number_format($row['spend'] / 100, 2, ',', '.') . ' €' }}</td>
            <td>{{ $row['cpl'] === null ? '—' : number_format($row['cpl'] / 100, 2, ',', '.') . ' €' }}</td>
            <td>{{ $row['cost_per_appointment'] === null ? '—' : number_format($row['cost_per_appointment'] / 100, 2, ',', '.') . ' €' }}</td>
            <td>{{ $row['imported_at'] ?? '—' }}</td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
    <p>Il trattino indica un dato indisponibile o un costo non calcolabile. Le richieste sono attribuite alla data di compilazione. Ogni richiesta con almeno un’attività Appuntamento pianificata conta una volta.</p>
  </main>
</body>
</html>
