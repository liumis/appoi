<div @class([
    'fi-ta-ctn free-slots-results',
    'fi-ta-ctn-with-header' => filled($this->emptyMessage),
])>
    @if ($this->emptyMessage)
        <div class="fi-ta-header">
            <p class="fi-ta-header-description">{{ $this->emptyMessage }}</p>
        </div>
    @endif

    @if ($this->openings !== [])
        <div class="fi-ta-content-ctn">
            <table class="fi-ta-table">
                <thead>
                    <tr>
                        <th class="fi-ta-header-cell" scope="col">Data</th>
                        <th class="fi-ta-header-cell" scope="col">Diena</th>
                        <th class="fi-ta-header-cell" scope="col">Laikas</th>
                        <th class="fi-ta-actions-header-cell fi-ta-empty-header-cell" scope="col">
                            <span class="fi-sr-only">Veiksmas</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->openings as $opening)
                        <tr @class(['fi-ta-row', 'fi-striped' => $loop->even])>
                            <td class="fi-ta-cell">
                                <div class="fi-ta-text">
                                    <span class="fi-ta-text-item">{{ $opening['date'] }}</span>
                                </div>
                            </td>
                            <td class="fi-ta-cell">
                                <div class="fi-ta-text">
                                    <span class="fi-ta-text-item">{{ $opening['weekday'] }}</span>
                                </div>
                            </td>
                            <td class="fi-ta-cell">
                                <div class="fi-ta-text fi-numeric">
                                    <span class="fi-ta-text-item">{{ $opening['time'] }}</span>
                                </div>
                            </td>
                            <td class="fi-ta-cell">
                                <div class="fi-ta-actions">
                                    <button
                                        type="button"
                                        class="fi-btn fi-size-sm fi-color-primary"
                                        wire:click="openCreate(@js($opening['starts']), @js($opening['ends']))"
                                    >
                                        Kurti vizitą
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<style>
    .free-slots-results {
        flex-direction: column;
    }

    .free-slots-results .fi-ta-row.fi-striped {
        background-color: #F4F4F4;
    }

    .free-slots-results .fi-ta-row:hover {
        background-color: #EAEAEA;
    }
</style>
