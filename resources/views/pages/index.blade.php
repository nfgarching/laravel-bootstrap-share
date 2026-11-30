<x-main-layout>

    <x-slot name="header">
        <div class="d-flex align-items-center gap-2">
            <h2 class="me-auto mb-0">Download-Portal</h2>
            {{-- Unterlagen anfordern ohne Bezug (Seite nfshare.compose): Klick = iframe-Modal, SHIFT = Popup, CTRL = Tab --}}
            <x-button.dispatch frame frameSize="xl" :href="route('nfshare.compose')" :data="['tab' => 'request']"
                popup="width=1000,height=900" type="outline-primary" tooltip="Unterlagen anfordern">
                <i class="bi bi-cloud-arrow-down"></i> Anfordern
            </x-button.dispatch>
        </div>
        <hr>
    </x-slot>

    @livewire('nf-share-list')

</x-main-layout>
