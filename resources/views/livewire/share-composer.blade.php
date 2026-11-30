{{--
    Seite „Download-Portal“ (Route nfshare.compose, Layout layout::popup) – geöffnet im
    generischen iframe-Modal (x-button.dispatch frame), per SHIFT als Popup, per CTRL als Tab.

    Partials unter share-composer/:
      form    Empfänger, Tabs „Bereitstellen“ (Dateien mit Vorschau) / „Anfordern“, Frist
      result  Link und Passwort je Empfänger, „E-Mail mit Link schreiben“ (Mailer-Seite im selben Fenster)

    Nach der Freigabe wird 'nfshare-sent' an das aufrufende Fenster weitergereicht
    (iframe-Modal: window.parent, Popup: window.opener), damit z. B. nf-share-list neu lädt.

    Dateivorschau: x-button.filelink / x-storage.link (nfgarching/files) öffnen ein Bootstrap-Modal
    in dieser Seite. Im iframe-Modal ist die Seite nur so hoch wie ihr Inhalt; solange eine
    Vorschau offen ist, setzt die Seite data-frame-fill, und das iframe nimmt die volle Höhe ein.
--}}
<div class="container-fluid px-2 py-2"
    x-data="{ copied: null }"
    x-on:nfshare-sent.window="
        try {
            const target = window.self !== window.top ? window.parent : window.opener;
            target?.Livewire?.dispatch('nfshare-sent', { id: $event.detail?.id ?? null });
        } catch (e) {}
    "
    x-on:show-bs-modal.dot="if (window.self !== window.top) { document.body.setAttribute('data-frame-fill', ''); window.parent.dispatchEvent(new Event('resize')) }"
    x-on:hidden-bs-modal.dot="if (window.self !== window.top) { document.body.removeAttribute('data-frame-fill'); window.parent.dispatchEvent(new Event('resize')) }">

    <div class="frame-hide"><br></div>

    <h5 class="mb-3 pe-4">
        <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>
        @if ($result)
            {{ $result['kind'] === 'request' ? 'Unterlagen angefordert' : 'Bereitgestellt' }}
        @else
            Download-Portal
        @endif
    </h5>

    @if ($result)
        @include('nfshare::livewire.share-composer.result')
    @else
        @include('nfshare::livewire.share-composer.form')
    @endif
</div>
