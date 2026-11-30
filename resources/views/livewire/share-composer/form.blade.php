@php
    $activeFiles = count(array_filter($files, fn ($f) => $f['active']));
@endphp

<form wire:submit="share">
    @if ($error)
        <div class="alert alert-danger d-flex gap-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <div>{{ $error }}</div>
        </div>
    @endif

    {{-- ------------------------------------------------------------ Empfänger (beide Tabs) --}}
    <h6 class="text-body-secondary text-uppercase small mb-2">Empfänger</h6>

    @if ($recipients)
        <ul class="list-group mb-2">
            @foreach ($recipients as $i => $recipient)
                <li class="list-group-item d-flex align-items-center gap-2" wire:key="nfshare-r-{{ $recipient['email'] }}">
                    <div class="flex-grow-1 text-break">
                        @if ($recipient['name'])
                            {{ $recipient['name'] }} <span class="text-body-secondary small">&lt;{{ $recipient['email'] }}&gt;</span>
                        @else
                            {{ $recipient['email'] }}
                        @endif
                    </div>
                    @if ($tab === 'share')
                        <div class="form-check form-switch mb-0" title="Mit Passwort schützen">
                            <input class="form-check-input" type="checkbox" role="switch" id="nfshare-pw-{{ $i }}"
                                wire:model="recipients.{{ $i }}.password">
                            <label class="form-check-label small" for="nfshare-pw-{{ $i }}">
                                <i class="bi bi-key" aria-hidden="true"></i><span class="d-none d-sm-inline"> Passwort</span>
                            </label>
                        </div>
                    @endif
                    <button type="button" class="btn btn-sm btn-link text-danger p-0" wire:click="removeRecipient({{ $i }})"
                        aria-label="{{ $recipient['email'] }} entfernen">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    <div class="input-group">
        <input type="text" class="form-control @error('addressInput') is-invalid @enderror"
            placeholder="E-Mail-Adresse, z. B. Erika Muster <erika@example.de>"
            wire:model="addressInput" wire:keydown.enter.prevent="addFromInput" autocomplete="off"
            aria-label="Empfänger hinzufügen">
        <button type="button" class="btn btn-outline-secondary" wire:click="addFromInput">
            <i class="bi bi-plus-lg" aria-hidden="true"></i> Hinzufügen
        </button>
        @error('addressInput')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
    @error('recipients')
        <div class="text-danger small mt-1">{{ $message }}</div>
    @enderror

    @if ($this->suggestions)
        <div class="mt-2">
            @foreach ($this->suggestions as $label => $items)
                <div class="small text-body-secondary mt-1">{{ $label }}</div>
                <div class="d-flex flex-wrap gap-1">
                    @foreach ($items as $item)
                        @php($added = collect($recipients)->contains('email', $item['email']))
                        <button type="button" class="btn btn-sm {{ $added ? 'btn-secondary' : 'btn-outline-secondary' }}"
                            wire:click="addRecipient(@js($item['email']), @js($item['name']))" @disabled($added)
                            title="{{ $item['email'] }}{{ $item['hint'] ? ' · '.$item['hint'] : '' }}">
                            <i class="bi bi-person-plus" aria-hidden="true"></i>
                            {{ $item['name'] ?: $item['email'] }}
                            @if ($item['hint'])
                                <span class="opacity-75">· {{ $item['hint'] }}</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif

    {{-- ------------------------------------------------------------ Tabs --}}
    <ul class="nav nav-tabs mt-4" role="tablist">
        <li class="nav-item" role="presentation">
            <button type="button" role="tab" @class(['nav-link', 'active' => $tab === 'share'])
                aria-selected="{{ $tab === 'share' ? 'true' : 'false' }}" wire:click="$set('tab', 'share')">
                <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Unterlagen bereitstellen
                <span class="badge rounded-pill text-bg-secondary ms-1">{{ $activeFiles }}/{{ count($files) }}</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button type="button" role="tab" @class(['nav-link', 'active' => $tab === 'request'])
                aria-selected="{{ $tab === 'request' ? 'true' : 'false' }}" wire:click="$set('tab', 'request')">
                <i class="bi bi-cloud-arrow-down me-1" aria-hidden="true"></i>Unterlagen anfordern
            </button>
        </li>
    </ul>

    <div class="border border-top-0 rounded-bottom p-3">
        @if ($tab === 'share')
            {{-- Dateien mit Vorschau: Klick = Modal, SHIFT = Popup, CTRL = Tab (wie in der Dateiverwaltung) --}}
            <h6 class="text-body-secondary text-uppercase small mb-2">Dateien</h6>

            @if ($files)
                <div class="list-group mb-1">
                    @foreach ($files as $i => $file)
                        <div class="list-group-item d-flex align-items-center gap-2 px-2"
                            wire:key="nfshare-file-{{ $i }}-{{ md5($file['disk'].'|'.$file['path']) }}">
                            <input class="form-check-input mt-0" type="checkbox" id="nfshare-file-{{ $i }}"
                                @checked($file['active']) wire:click="toggleFile({{ $i }})">
                            <label @class(['flex-grow-1 text-break mb-0', 'text-body-secondary' => ! $file['active']])
                                for="nfshare-file-{{ $i }}">
                                {{ $file['name'] }}
                                <span class="text-body-secondary small">({{ \Nfgarching\Share\Support\FileGuard::humanSize($file['size']) }})</span>
                            </label>
                            @if ($this->previewAvailable)
                                @if (isset($file['file_id'], $this->fileModels[$file['file_id']]))
                                    <x-button.filelink :file="$this->fileModels[$file['file_id']]" class="btn-sm" />
                                @else
                                    <x-storage.link :disk="$file['disk']" :file="$file['path']" class="btn-sm" />
                                @endif
                            @endif
                        </div>
                    @endforeach
                </div>
                @if ($this->previewAvailable)
                    <div class="form-text mt-0 mb-2">Vorschau: Klick öffnet sie hier, SHIFT im Popup, CTRL im neuen Tab.</div>
                @endif
            @else
                <p class="text-body-secondary small">Keine Datei übergeben. Die Seite wird aus dem Dokument oder der Dateiverwaltung
                    mit Dateien geöffnet – oder im Tab „Unterlagen anfordern“ ohne Dateien verwendet.</p>
            @endif
            @error('files')
                <div class="text-danger small mb-2">{{ $message }}</div>
            @enderror

            <div class="row g-2 mt-1">
                <div class="col-sm-9">
                    <label for="nfshare-subject" class="form-label small mb-1">Betreff</label>
                    <input id="nfshare-subject" type="text" class="form-control @error('subject') is-invalid @enderror"
                        wire:model="subject" maxlength="200">
                    @error('subject')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-sm-3">
                    <label for="nfshare-max" class="form-label small mb-1">Abrufe je Datei</label>
                    <input id="nfshare-max" type="number" class="form-control @error('maxDownloads') is-invalid @enderror"
                        wire:model="maxDownloads" min="1" max="100">
                    @error('maxDownloads')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            <div class="form-text">Den Betreff sieht der Empfänger erst nach der Passworteingabe. Bei S/MIME-Mails steht er
                unverschlüsselt im Kopf – nichts Vertrauliches eintragen.</div>
        @else
            <div class="row g-2">
                <div class="col-sm-9">
                    <label for="nfshare-upload-subject" class="form-label small mb-1">Welche Unterlagen?</label>
                    <input id="nfshare-upload-subject" type="text" class="form-control @error('uploadSubject') is-invalid @enderror"
                        wire:model="uploadSubject" maxlength="200" placeholder="z. B. Lohnabrechnungen 2025, unterschriebene Vereinbarung">
                    @error('uploadSubject')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-sm-3">
                    <label for="nfshare-upload-max" class="form-label small mb-1">Höchstens Dateien</label>
                    <input id="nfshare-upload-max" type="number" class="form-control @error('uploadMaxFiles') is-invalid @enderror"
                        wire:model="uploadMaxFiles" min="1" max="20">
                    @error('uploadMaxFiles')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
            <div class="form-text">Jeder Empfänger bekommt einen persönlichen Upload-Link. Eingänge erscheinen nach dem nächsten Abgleich
                {{ class_exists('Nfgarching\Files\Models\File') && config('nfshare.uploads.files', true) ? 'im Posteingang der Dateiverwaltung' : 'in der Übersicht' }}.</div>
        @endif
    </div>

    {{-- ------------------------------------------------------------ Gemeinsame Angaben --}}
    <div class="mt-3">
        <label for="nfshare-message" class="form-label small mb-1">
            Hinweis auf der {{ $tab === 'request' ? 'Upload-Seite' : 'Abrufseite' }} <span class="text-body-secondary">(optional)</span>
        </label>
        <textarea id="nfshare-message" class="form-control" rows="2" wire:model="message" maxlength="5000"></textarea>
    </div>

    <div class="row g-2 mt-1">
        <div class="col-sm-6">
            <label for="nfshare-expires" class="form-label small mb-1">{{ $tab === 'request' ? 'Upload möglich bis' : 'Abrufbar bis' }}</label>
            <input id="nfshare-expires" type="date" class="form-control @error('expiresAt') is-invalid @enderror"
                wire:model="expiresAt" min="{{ now()->addDay()->toDateString() }}" max="{{ now()->addDays(90)->toDateString() }}">
            @error('expiresAt')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-sm-6">
            <label for="nfshare-ref" class="form-label small mb-1">Referenz <span class="text-body-secondary">(intern)</span></label>
            <input id="nfshare-ref" type="text" class="form-control" wire:model="reference" maxlength="100"
                placeholder="z. B. Aktenzeichen">
        </div>
    </div>

    {{-- ------------------------------------------------------------ Abschluss --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mt-4">
        <span class="me-auto small text-body-secondary">
            @if ($tab === 'request')
                Anforderung · {{ count($recipients) }} Empfänger
            @else
                {{ $activeFiles }} Datei(en) · {{ count($recipients) }} Empfänger
            @endif
        </span>
        <a href="{{ route('nfshare.index') }}" class="btn btn-outline-secondary" data-frame-close>Abbrechen</a>
        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="share">
            <span wire:loading.remove wire:target="share">
                @if ($tab === 'request')
                    <i class="bi bi-cloud-arrow-down" aria-hidden="true"></i> Anfordern
                @else
                    <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i> Bereitstellen
                @endif
            </span>
            <span wire:loading wire:target="share"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Wird übertragen …</span>
        </button>
    </div>
</form>
