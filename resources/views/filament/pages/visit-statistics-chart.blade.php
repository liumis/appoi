@if ($this->emptyMessage)
    <p style="margin-top: 1rem;">{{ $this->emptyMessage }}</p>
@endif

@if ($this->report)
    <section class="visit-report" wire:key="visit-report-{{ $this->chartKey }}">
        <h2>{{ $this->report['title'] }}</h2>

        <div class="visit-report-summary">
            <div>
                <strong>{{ $this->report['summary']['count'] }}</strong>
                <span>Vizitai</span>
            </div>
            <div>
                <strong>{{ $this->report['summary']['hours_label'] }}</strong>
                <span>Valandos</span>
            </div>
            <div>
                <strong>{{ $this->report['summary']['days'] }}</strong>
                <span>Dienos su vizitais</span>
            </div>
            <div>
                <strong>{{ $this->report['summary']['average_label'] }}</strong>
                <span>Vidutiniškai val. per dieną</span>
            </div>
        </div>

        <div class="visit-report-grid">
            <div>
                <h3>Dienos</h3>
                <div
                    wire:key="visit-days-{{ $this->chartKey }}"
                    x-data="{
                        async draw() {
                            const { default: Chart } = await import('https://cdn.jsdelivr.net/npm/chart.js@4.4.7/auto/+esm')
                            const existing = Chart.getChart(this.$refs.canvas)
                            if (existing) {
                                existing.destroy()
                            }
                            const chart = JSON.parse(this.$refs.canvas.dataset.chart)
                            new Chart(this.$refs.canvas, {
                                type: 'bar',
                                data: {
                                    labels: chart.labels,
                                    datasets: [
                                        { label: 'Vizitai', data: chart.counts, backgroundColor: '#6B6B6B', borderWidth: 0 },
                                        { label: 'Valandos', data: chart.hours, backgroundColor: '#222222', borderWidth: 0 },
                                    ],
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    scales: {
                                        y: { beginAtZero: true },
                                        x: { ticks: { maxRotation: 0, autoSkip: true } },
                                    },
                                },
                            })
                        },
                    }"
                    x-init="draw()"
                    class="visit-chart visit-chart-days"
                >
                    <canvas x-ref="canvas" data-chart='@json($this->report['days'])'></canvas>
                </div>
                <table class="visit-report-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Vizitai</th>
                            <th>Valandos</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->report['days']['rows'] as $row)
                            <tr>
                                <td>{{ $row['date'] }}</td>
                                <td>{{ $row['count'] }}</td>
                                <td>{{ $row['hours_label'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div>
                <h3>Tipai</h3>
                <div
                    wire:key="visit-types-{{ $this->chartKey }}"
                    x-data="{
                        async draw() {
                            const { default: Chart } = await import('https://cdn.jsdelivr.net/npm/chart.js@4.4.7/auto/+esm')
                            const existing = Chart.getChart(this.$refs.canvas)
                            if (existing) {
                                existing.destroy()
                            }
                            const chart = JSON.parse(this.$refs.canvas.dataset.chart)
                            const values = chart.hours.some((value) => value > 0) ? chart.hours : chart.counts
                            new Chart(this.$refs.canvas, {
                                type: 'pie',
                                data: {
                                    labels: chart.labels,
                                    datasets: [{
                                        data: values,
                                        backgroundColor: chart.colors,
                                        borderColor: '#ffffff',
                                        borderWidth: 1,
                                    }],
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    plugins: {
                                        legend: { display: false },
                                        tooltip: {
                                            callbacks: {
                                                label(item) {
                                                    const count = chart.counts[item.dataIndex]
                                                    return ` ${item.formattedValue} val. · ${count} viz.`
                                                },
                                            },
                                        },
                                    },
                                },
                            })
                        },
                    }"
                    x-init="draw()"
                    class="visit-chart visit-chart-pie"
                >
                    <canvas
                        x-ref="canvas"
                        data-chart='@json($this->report['type_chart'])'
                    ></canvas>
                </div>
                <table class="visit-report-table">
                    <thead>
                        <tr>
                            <th>Tipas</th>
                            <th>Vizitai</th>
                            <th>Valandos</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->report['types'] as $row)
                            <tr>
                                <td>
                                    <span class="visit-type-swatch" style="background: {{ $row['color'] }}"></span>
                                    {{ $row['name'] }}
                                </td>
                                <td>{{ $row['count'] }}</td>
                                <td>{{ $row['hours_label'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($this->report['doctors'] !== [])
            <h3>Gydytojai</h3>
            <p class="visit-report-note">Palyginimas</p>
            <table class="visit-report-table">
                <thead>
                    <tr>
                        <th>Gydytojas</th>
                        <th>Vizitai</th>
                        <th>Valandos</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->report['doctors'] as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['count'] }}</td>
                            <td>{{ $row['hours_label'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <style>
        .visit-report h2 { margin: 1.5rem 0 0; font-size: 1.15rem; }
        .visit-report h3 { margin: 1.25rem 0 0.25rem; font-size: 1rem; }
        .visit-report-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.75rem; margin-top: 1rem; }
        .visit-report-summary div { border: 1px solid #222222; padding: 0.75rem 1rem; }
        .visit-report-summary strong { display: block; font-size: 1.6rem; line-height: 1.2; }
        .visit-report-summary span, .visit-report-note { color: #555555; font-size: 0.85rem; }
        .visit-report-grid { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(16rem, 0.8fr); gap: 1.5rem; align-items: start; }
        .visit-chart-days { height: 16rem; }
        .visit-chart-pie { height: 16rem; margin-top: 0.5rem; }
        .visit-type-swatch { display: inline-block; width: 0.7rem; height: 0.7rem; margin-right: 0.4rem; vertical-align: -0.05rem; background: #222222; }
        .visit-report-table { width: 100%; border-collapse: collapse; margin-top: 0.75rem; }
        .visit-report-table th, .visit-report-table td { border-bottom: 1px solid #C9C9C9; padding: 0.35rem 0.5rem; text-align: left; }
        .visit-report-table th:not(:first-child), .visit-report-table td:not(:first-child) { text-align: right; font-variant-numeric: tabular-nums; }
        @media (max-width: 900px) {
            .visit-report-summary, .visit-report-grid { grid-template-columns: 1fr; }
        }
    </style>
@endif
