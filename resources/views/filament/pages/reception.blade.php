<x-filament-panels::page>
    @php($board = $this->board())

    <div class="reception">
        <div class="reception-toolbar">
            <button type="button" wire:click="previousDay">Atgal</button>
            <button type="button" wire:click="goToday">Šiandien</button>
            <button type="button" wire:click="nextDay">Pirmyn</button>
            <h2>{{ $board['label'] }}</h2>
            <button type="button" class="reception-note-add" wire:click="openNote('{{ $board['date'] }}')">+ Pranešimas</button>
        </div>

        @if ($board['notes']->isNotEmpty())
            <div class="reception-notes" wire:key="reception-notes-{{ $board['date'] }}">
                <div class="reception-notes-heading">Dienos pranešimai ({{ $board['notes']->count() }})</div>
                @include('filament.pages.day-notes', ['notes' => $board['notes']])
            </div>
        @endif

        <div class="arrived-reception">
            <livewire:arrived-queue layout="cabinets" :date="$board['date']" wire:key="arrived-reception-{{ $board['date'] }}" />
        </div>

        @if ($board['columns'] === [])
            <p>Nėra aktyvių kabinetų.</p>
        @else
            <div
                class="reception-scroll"
                wire:key="reception-{{ $board['date'] }}"
                data-date="{{ $board['date'] }}"
                wire:poll.60s="refreshBoard"
                x-data
                x-init="$nextTick(() => {
                    const line = $el.querySelector('[data-now-line]');
                    $el.scrollTop = line ? Math.max(0, line.offsetTop - $el.clientHeight * 0.3) : 0;
                })"
            >
                <div class="reception-grid" style="--cabinets: {{ count($board['columns']) }}">
                    <div class="reception-head-row">
                        <div class="reception-corner"></div>
                        @foreach ($board['columns'] as $column)
                            <div class="reception-head">{{ $column['name'] }}</div>
                        @endforeach
                    </div>

                    <div class="reception-body">
                        <div class="reception-times">
                            @foreach ($board['hours'] as $hour)
                                <div class="reception-time" style="top: {{ $hour['top'] }}%">{{ $hour['label'] }}</div>
                            @endforeach
                        </div>

                        @foreach ($board['columns'] as $column)
                            <div class="reception-column">
                                @foreach ($board['slots'] as $slot)
                                    <button
                                        type="button"
                                        class="reception-slot"
                                        style="top: {{ $slot['top'] }}%; height: {{ $slot['height'] }}%"
                                        aria-label="{{ $column['name'] }} {{ $slot['label'] }}"
                                        wire:click="openSlot({{ $column['id'] }}, '{{ $board['date'] }}', {{ $slot['minute'] }})"
                                    ></button>
                                @endforeach

                                @foreach ($column['visits'] as $visit)
                                    <button
                                        type="button"
                                        class="reception-visit {{ $visit['past'] ? 'is-past' : '' }} {{ $visit['current'] ? 'is-current' : '' }} {{ $visit['firstVisit'] ? 'is-first' : '' }}"
                                        style="top: {{ $visit['top'] }}%; height: {{ $visit['height'] }}%; left: {{ $visit['left'] }}%; width: calc({{ $visit['width'] }}% - 2px); background: {{ $visit['color'] }}; color: {{ $visit['text'] }};"
                                        @unless ($visit['locked'])
                                            data-visit="{{ $visit['id'] }}"
                                            data-start="{{ (int) $visit['startMin'] }}"
                                            data-end="{{ (int) $visit['endMin'] }}"
                                        @endunless
                                        x-on:click.stop="const dragged = window.receptionVisitWasDragged; window.receptionVisitWasDragged = false; if ($event.ctrlKey || $event.metaKey) { $wire.toggleInformed({{ $visit['id'] }}) } else if ($event.shiftKey) { $wire.toggleArrived({{ $visit['id'] }}) } else if (! dragged) { $wire.openVisit({{ $visit['id'] }}) }"
                                    >
                                        @if ($visit['informed'])
                                            <span class="reception-mark reception-mark-{{ $visit['informed'] }}"></span>
                                        @endif
                                        @if ($visit['accepted'])
                                            <span class="reception-arrived is-accepted" title="Priimtas"></span>
                                        @elseif ($visit['arrived'])
                                            <span class="reception-arrived" title="Atvyko"></span>
                                        @endif
                                        <span class="reception-visit-time">{{ $visit['time'] }}</span>
                                        <span class="reception-visit-title">{{ $visit['title'] }}</span>
                                        @if ($visit['doctor'])
                                            <span class="reception-visit-doctor">{{ $visit['doctor'] }}</span>
                                        @endif
                                        <template class="reception-tooltip">
                                            @foreach ($visit['tooltip'] as $line)
                                                @if ($line['bold'] ?? false)
                                                    <div><strong>{{ $line['text'] }}</strong></div>
                                                @else
                                                    <div>{{ $line['text'] }}</div>
                                                @endif
                                            @endforeach
                                        </template>
                                    </button>
                                @endforeach
                            </div>
                        @endforeach

                        @if ($board['now'] !== null)
                            <div class="reception-now" data-now-line data-start="{{ 7 * 60 }}" data-span="{{ 14 * 60 }}" style="top: {{ $board['now'] }}%">
                                <span>{{ $board['nowLabel'] }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>

    @script
        <script>
            window.receptionVisitWasDragged = false

            if (! window.receptionDragInstalled) {
                window.receptionDragInstalled = true
                const span = 14 * 60
                const snap = 15
                const dayStart = 7 * 60
                let drag = null

                const clock = (minutes) => {
                    const absolute = dayStart + minutes
                    const hour = String(Math.floor(absolute / 60)).padStart(2, '0')
                    const minute = String(absolute % 60).padStart(2, '0')

                    return `${hour}:${minute}`
                }

                document.addEventListener('pointerdown', (event) => {
                    const visit = event.target.closest?.('.reception-visit[data-visit]')

                    if (! visit || event.button !== 0 || event.ctrlKey || event.metaKey) {
                        return
                    }

                    const column = visit.closest('.reception-column')

                    if (! column) {
                        return
                    }

                    const rect = visit.getBoundingClientRect()
                    const y = event.clientY - rect.top
                    drag = {
                        visit,
                        mode: y <= 8 ? 'start' : (rect.height - y <= 8 ? 'end' : 'move'),
                        originY: event.clientY,
                        originStart: Number(visit.dataset.start),
                        originEnd: Number(visit.dataset.end),
                        start: Number(visit.dataset.start),
                        end: Number(visit.dataset.end),
                        height: column.getBoundingClientRect().height || 1,
                        moved: false,
                    }
                    window.receptionVisitWasDragged = false
                    visit.setPointerCapture(event.pointerId)
                })

                document.addEventListener('pointermove', (event) => {
                    const visit = event.target.closest?.('.reception-visit[data-visit]')

                    if (! drag && visit) {
                        const rect = visit.getBoundingClientRect()
                        const y = event.clientY - rect.top
                        visit.style.cursor = y <= 8 || rect.height - y <= 8 ? 'ns-resize' : 'grab'

                        return
                    }

                    if (! drag) {
                        return
                    }

                    const deltaPx = event.clientY - drag.originY

                    if (Math.abs(deltaPx) > 4) {
                        drag.moved = true
                        window.receptionVisitWasDragged = true
                        drag.visit.classList.add('is-dragging')
                    }

                    const delta = Math.round(((deltaPx / drag.height) * span) / snap) * snap
                    let start = drag.originStart
                    let end = drag.originEnd
                    const duration = end - start

                    if (drag.mode === 'move') {
                        start = Math.min(Math.max(0, drag.originStart + delta), span - duration)
                        end = start + duration
                    } else if (drag.mode === 'start') {
                        start = Math.min(Math.max(0, drag.originStart + delta), drag.originEnd - snap)
                        end = drag.originEnd
                    } else {
                        start = drag.originStart
                        end = Math.max(Math.min(span, drag.originEnd + delta), drag.originStart + snap)
                    }

                    drag.start = start
                    drag.end = end
                    drag.visit.style.top = `${(start / span) * 100}%`
                    drag.visit.style.height = `${((end - start) / span) * 100}%`
                    const label = drag.visit.querySelector('.reception-visit-time')

                    if (label) {
                        label.textContent = `${clock(start)}–${clock(end)}`
                    }
                })

                const finish = () => {
                    if (! drag) {
                        return
                    }

                    const current = drag
                    drag = null
                    current.visit.classList.remove('is-dragging')

                    if (! current.moved || (current.start === current.originStart && current.end === current.originEnd)) {
                        return
                    }

                    const root = current.visit.closest('[wire\\:id]')
                    const date = current.visit.closest('[data-date]')?.dataset.date
                    const component = root && window.Livewire ? window.Livewire.find(root.getAttribute('wire:id')) : null

                    component?.call('moveWithinColumn', current.visit.dataset.visit, date, current.start + dayStart, current.end + dayStart)
                }

                document.addEventListener('pointerup', finish)
                document.addEventListener('pointercancel', finish)
            }

            if (! window.receptionTooltipInstalled) {
                window.receptionTooltipInstalled = true
                const tooltip = document.createElement('div')
                tooltip.className = 'visit-tooltip'
                tooltip.hidden = true
                document.body.appendChild(tooltip)

                const place = (event) => {
                    const gap = 14
                    const left = Math.min(event.clientX + gap, window.innerWidth - tooltip.offsetWidth - 4)
                    const top = event.clientY + gap + tooltip.offsetHeight > window.innerHeight
                        ? event.clientY - tooltip.offsetHeight - gap
                        : event.clientY + gap

                    tooltip.style.left = `${Math.max(4, left)}px`
                    tooltip.style.top = `${Math.max(4, top)}px`
                }

                const hide = () => {
                    tooltip.hidden = true
                }

                document.addEventListener('mouseover', (event) => {
                    const visit = event.target.closest?.('.reception-visit')
                    const content = visit?.querySelector('template.reception-tooltip')

                    if (! content || visit.classList.contains('is-dragging')) {
                        return hide()
                    }

                    tooltip.innerHTML = content.innerHTML
                    tooltip.hidden = false
                    place(event)
                })

                document.addEventListener('mousemove', (event) => {
                    if (tooltip.hidden) {
                        return
                    }

                    if (event.target.closest?.('.reception-visit.is-dragging')) {
                        return hide()
                    }

                    place(event)
                })

                document.addEventListener('mouseout', (event) => {
                    if (event.target.closest?.('.reception-visit') && ! event.relatedTarget?.closest?.('.reception-visit')) {
                        hide()
                    }
                })

                document.addEventListener('pointerdown', hide)
                document.addEventListener('livewire:navigating', hide)
            }

            if (! window.receptionNowLine) {
                const tick = () => {
                    const line = document.querySelector('[data-now-line]')

                    if (! line) {
                        return
                    }

                    const start = Number(line.dataset.start)
                    const span = Number(line.dataset.span)
                    const now = new Date()
                    const minutes = now.getHours() * 60 + now.getMinutes() + now.getSeconds() / 60 - start

                    if (minutes < 0 || minutes > span) {
                        line.hidden = true

                        return
                    }

                    line.hidden = false
                    line.style.top = `${(minutes / span) * 100}%`
                    const label = line.querySelector('span')

                    if (label) {
                        label.textContent = now.toLocaleTimeString('lt-LT', { hour: '2-digit', minute: '2-digit', hour12: false })
                    }
                }

                tick()
                window.receptionNowLine = setInterval(tick, 15000)
            }
        </script>
    @endscript
</x-filament-panels::page>
