<div class="arrived-rows">
    @forelse ($rows as $row)
        <div class="arrived-row {{ $row['accepted'] ? 'is-accepted' : 'is-waiting' }}">
            <button
                type="button"
                class="arrived-open"
                wire:click="$parent.openVisit({{ $row['id'] }})"
            >
                @if ($row['accepted'])
                    <span class="arrived-status">Priimtas</span>
                @endif
                <span class="arrived-name">{{ $row['name'] }}</span>
                <span class="arrived-meta">
                    {{ $row['time'] }}
                    @if ($showCabinet && $row['cabinet'])
                        · {{ $row['cabinet'] }}
                    @endif
                    @if ($row['doctor'])
                        · {{ $row['doctor'] }}
                    @endif
                </span>
            </button>
            @unless ($row['accepted'])
                <button
                    type="button"
                    class="arrived-accept"
                    wire:click="accept({{ $row['id'] }})"
                    wire:confirm="Pažymėti, kad pacientas priimtas?"
                >Priimtas</button>
            @endunless
        </div>
    @empty
        <p class="arrived-empty">Nėra atvykusių</p>
    @endforelse
</div>
