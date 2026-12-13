<div>
    @if ($visible)
        <div class="arrived-board" wire:poll.5s.visible>
            @if ($layout === 'cabinets')
                <div class="arrived-cabinets" style="--cabinets: {{ max(count($columns), 1) }}">
                    @forelse ($columns as $column)
                        <section class="arrived-column" data-cabinet="{{ $column['id'] }}">
                            <h3>{{ $column['name'] }}</h3>
                            @include('livewire.partials.arrived-rows', ['rows' => $column['rows'], 'showCabinet' => false])
                        </section>
                    @empty
                        <p class="arrived-empty">Nėra aktyvių kabinetų.</p>
                    @endforelse
                </div>
            @else
                <h3>Atvykę</h3>
                @include('livewire.partials.arrived-rows', ['rows' => $rows, 'showCabinet' => true])
            @endif
        </div>
    @endif
</div>
