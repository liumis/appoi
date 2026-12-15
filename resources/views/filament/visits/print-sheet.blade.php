<div
    class="visit-print-sheet"
    x-data
    x-init="requestAnimationFrame(() => {
        window.addEventListener('afterprint', () => $wire.finishPrint(), { once: true })
        window.print()
    })"
>
    <h1>Vizitai</h1>
    <p>{{ $meta }} · {{ $count }}</p>
    <table class="visit-print-table">
        <colgroup>
            @foreach ($columns as $column)
                <col style="width: {{ $column['width'] }}">
            @endforeach
        </colgroup>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th @class(['is-nowrap' => $column['nowrap']])>{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($row as $index => $cell)
                        <td @class(['is-nowrap' => $columns[$index]['nowrap']])>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
