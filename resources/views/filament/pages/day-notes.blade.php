<div style="display: flex; flex-direction: column; gap: 0.75rem;">
    @forelse ($notes as $note)
        @php
            $displayName = trim(($note->name ?? '').' '.($note->surname ?? ''));

            if ($displayName === '') {
                $displayName = $note->user?->displayName() ?: '';
            }
        @endphp
        <div
            wire:key="day-note-{{ $note->id }}"
            x-data="{
                editing: false,
                name: @js($displayName),
                message: @js($note->message ?? ''),
                originalName: @js($displayName),
                originalMessage: @js($note->message ?? ''),
                open() {
                    if (this.editing) {
                        return
                    }

                    this.editing = true
                    this.$nextTick(() => this.$refs.name?.focus())
                },
                cancel() {
                    this.name = this.originalName
                    this.message = this.originalMessage
                    this.editing = false
                },
                async save() {
                    const name = this.name.trim()
                    const message = this.message.trim()

                    if (name === '' || message === '') {
                        this.cancel()
                        return
                    }

                    if (name === this.originalName && message === this.originalMessage) {
                        this.editing = false
                        return
                    }

                    try {
                        const ok = await $wire.updateNote(@js($note->id), name, message)

                        if (! ok) {
                            this.cancel()
                            return
                        }

                        this.originalName = name
                        this.originalMessage = message
                        this.editing = false
                    } catch (error) {
                        this.cancel()
                    }
                },
                leave(event) {
                    if (! this.editing || this.$refs.editor.contains(event.relatedTarget)) {
                        return
                    }

                    this.save()
                },
            }"
            style="display: flex; align-items: flex-start; gap: 0.75rem; border: 1px solid #c9c9c9; background: #ffffff; padding: 0.6rem 0.75rem;"
        >
            <div x-ref="editor" style="flex: 1; min-width: 0;" @dblclick="open()" @focusout="leave($event)">
                <div x-show="!editing" title="Dukart spustelėkite, kad pakeistumėte" style="font-weight: 600;">
                    {{ $displayName !== '' ? $displayName : '—' }}
                </div>
                <input
                    x-show="editing"
                    x-cloak
                    x-ref="name"
                    x-model="name"
                    maxlength="255"
                    aria-label="Vardas"
                    @keydown.enter.prevent="$refs.message.focus()"
                    @keydown.escape.prevent="cancel()"
                    style="width: 100%; border: 1px solid #c9c9c9; padding: 0.25rem 0.4rem; font: inherit; font-weight: 600;"
                />
                <div x-show="!editing" title="Dukart spustelėkite, kad pakeistumėte" style="margin-top: 0.35rem; white-space: pre-wrap;">{{ $note->message }}</div>
                <textarea
                    x-show="editing"
                    x-cloak
                    x-ref="message"
                    x-model="message"
                    rows="3"
                    maxlength="5000"
                    aria-label="Aprašymas"
                    @keydown.escape.prevent="cancel()"
                    @keydown.ctrl.enter.prevent="save()"
                    @keydown.meta.enter.prevent="save()"
                    style="width: 100%; margin-top: 0.35rem; border: 1px solid #c9c9c9; padding: 0.25rem 0.4rem; font: inherit; resize: vertical;"
                ></textarea>
            </div>
            <button
                type="button"
                wire:click="deleteNote({{ $note->id }})"
                wire:confirm="Ištrinti pranešimą?"
                title="Ištrinti"
                aria-label="Ištrinti"
                style="flex: none; border: 0; background: transparent; color: #9b1c1c; cursor: pointer; padding: 0; line-height: 0;"
            >
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" width="18" height="18" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                </svg>
            </button>
        </div>
    @empty
        <p>Pranešimų nėra.</p>
    @endforelse
</div>
