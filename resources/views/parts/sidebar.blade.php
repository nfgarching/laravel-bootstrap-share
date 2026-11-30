{{-- Abschnitt der Seitenleiste (SidebarNavigation, ShareServiceProvider) mit allen Seiten des Package --}}
@php($nfshareNeu = \Nfgarching\Share\Models\Upload::unseenCount())

<li class="btn-group nav-item w-100">
    <x-nav.link :href="route('nfshare.index')" :active="request()->routeIs('nfshare.*')">
        <i class="{{ config('nfshare.icon', 'bi bi-cloud-arrow-up-down') }}"></i> &nbsp {{ __('Download-Portal') }}
        @if ($nfshareNeu)
            <span class="badge rounded-pill text-bg-danger ms-1" title="neue Eingänge">{{ $nfshareNeu }}</span>
        @endif
    </x-nav.link>
    <a class="nav-link dropdown-toggle ms-auto" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"
        aria-label="Menü Download-Portal"></a>
    <ul class="dropdown-menu dropdown-menu-end">

        <li class="dropdown-item">
            <x-nav.link :href="route('nfshare.index')">
                <i class="bi bi-list-ul"></i> {{ __('Sendungen und Eingänge') }}
            </x-nav.link>
        </li>

        {{-- Seite nfshare.compose: Klick => iframe-Modal (xl), SHIFT => Popup, CTRL => Tab --}}
        @if (Route::has('nfshare.compose'))
            <li class="dropdown-item">
                <x-button.dispatch frame frameSize="xl" :href="route('nfshare.compose')" :data="['tab' => 'share']"
                    class="btn btn-link nav-link" type="" popup="width=1000,height=900"
                    tooltip="Dateien über das Download-Portal bereitstellen">
                    <i class="bi bi-cloud-arrow-up"></i> {{ __('Bereitstellen') }}
                </x-button.dispatch>
            </li>
            <li class="dropdown-item">
                <x-button.dispatch frame frameSize="xl" :href="route('nfshare.compose')" :data="['tab' => 'request']"
                    class="btn btn-link nav-link" type="" popup="width=1000,height=900"
                    tooltip="Unterlagen über das Download-Portal anfordern">
                    <i class="bi bi-cloud-arrow-down"></i> {{ __('Anfordern') }}
                </x-button.dispatch>
            </li>
        @endif

    </ul>
</li>
