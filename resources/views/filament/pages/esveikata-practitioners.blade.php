<div class="space-y-3">
    <p>Aplinka: {{ $environment }}. Rasta: {{ count($rows) }}.</p>

    @if (in_array($environment, ['PUB', 'Mokymai'], true))
        <p>Šioje aplinkoje rodomi bandomieji ESPBI specialistai. Tikri klinikos numeriai yra Gamyboje.</p>
    @endif

    @if ($error !== '')
        <p style="color: #b91c1c">{{ $error }}</p>
    @elseif ($rows === [])
        <p>Šioje aplinkoje gydytojų nerasta.</p>
    @else
        <div style="overflow-x: auto">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem">
                <thead>
                    <tr>
                        <th style="text-align: left; padding: 0.4rem 0.5rem; border-bottom: 1px solid #e5e7eb">ESPBI numeris</th>
                        <th style="text-align: left; padding: 0.4rem 0.5rem; border-bottom: 1px solid #e5e7eb">Vardas</th>
                        <th style="text-align: left; padding: 0.4rem 0.5rem; border-bottom: 1px solid #e5e7eb">Kvalifikacija</th>
                        <th style="text-align: left; padding: 0.4rem 0.5rem; border-bottom: 1px solid #e5e7eb">Vietinis vartotojas</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td style="padding: 0.4rem 0.5rem; border-bottom: 1px solid #f3f4f6">{{ $row['id'] }}</td>
                            <td style="padding: 0.4rem 0.5rem; border-bottom: 1px solid #f3f4f6">{{ $row['name'] !== '' ? $row['name'] : '—' }}</td>
                            <td style="padding: 0.4rem 0.5rem; border-bottom: 1px solid #f3f4f6">{{ $row['qualificationName'] !== '' ? $row['qualificationName'] : '—' }}</td>
                            <td style="padding: 0.4rem 0.5rem; border-bottom: 1px solid #f3f4f6">{{ $row['local'] !== '' ? $row['local'] : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
