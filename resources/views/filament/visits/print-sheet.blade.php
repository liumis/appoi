<div
    class="visit-print-sheet"
    x-data
    x-init="requestAnimationFrame(() => {
        window.addEventListener('afterprint', () => $wire.finishPrint(), { once: true })
        window.print()
    })"
>
    <h1>Vizitai</h1>
    <p>{{ $meta }} · {{ $visits->count() }}</p>
    <table class="visit-print-table">
        <colgroup>
            <col class="col-when">
            <col class="col-when">
            <col class="col-patient">
            <col class="col-person">
            <col class="col-room">
            <col class="col-type">
            <col class="col-status">
            <col class="col-comment">
        </colgroup>
        <thead>
            <tr>
                <th>Pradžia</th>
                <th>Pabaiga</th>
                <th>Pacientas</th>
                <th>Gydytojas</th>
                <th>Kabinetas</th>
                <th>Tipas</th>
                <th>Patvirtinimas</th>
                <th>Komentaras</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($visits as $visit)
                <tr>
                    <td>{{ $visit->visit_starts?->format('Y-m-d H:i') }}</td>
                    <td>{{ $visit->visit_ends?->format('Y-m-d H:i') }}</td>
                    <td>{{ $visit->customer?->displayName() ?? '—' }}</td>
                    <td>{{ $visit->doctor?->listedName() ?? '—' }}</td>
                    <td>{{ $visit->cabinet?->listedName() ?? '—' }}</td>
                    <td>{{ $visit->visitType?->name ?? '—' }}</td>
                    <td>{{ $visit->customer_informed?->getLabel() ?? '—' }}</td>
                    <td>{{ $visit->comment }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
