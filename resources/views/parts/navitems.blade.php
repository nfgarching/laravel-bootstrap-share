{{-- Navbar-Eintrag (NavbarNavigation, ShareServiceProvider): Übersicht nfshare.index,
     Badge = neue Eingänge (share_uploads.seen_at leer). Klick = Seite, SHIFT = Popup, CTRL = Tab. --}}
@php($nfshareNeu = \Nfgarching\Share\Models\Upload::unseenCount())
<x-nav.link :href="route('nfshare.index')" class="nav-link position-relative"
    :tooltip="$nfshareNeu ? $nfshareNeu.' neue(r) Eingang/Eingänge im Download-Portal' : 'Download-Portal'">
    <i class="{{ config('nfshare.icon', 'bi bi-cloud-arrow-up-down') }}"></i>
    @if ($nfshareNeu)
        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger"
            style="font-size: .6rem">{{ $nfshareNeu > 99 ? '99+' : $nfshareNeu }}<span
                class="visually-hidden"> neue Eingänge</span></span>
    @endif
</x-nav.link>
