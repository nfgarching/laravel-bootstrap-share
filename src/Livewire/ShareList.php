<?php

namespace Nfgarching\Share\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use Nfgarching\Share\Client\PortalException;
use Nfgarching\Share\Models\Recipient;
use Nfgarching\Share\Models\Shipment;
use Nfgarching\Share\Models\Upload;
use Nfgarching\Share\Models\UploadRequest;
use Nfgarching\Share\Services\ShareService;
use Throwable;

/**
 * Übersicht der Sendungen, wahlweise für einen Kontext (z. B. eine Akte):
 *
 *     <livewire:nf-share-list :context="['akte' => $akte->id]" />
 *     <livewire:nf-share-list />    alle Sendungen (Seite nfshare.index)
 *
 * Aktionen: Status aus dem Portal laden, Frist verlängern, widerrufen,
 * gesperrten Empfänger freigeben, gespeicherten Link/Passwort anzeigen.
 */
class ShareList extends Component
{
    use WithPagination;

    #[Locked]
    public array $context = [];

    /** Nur eigene Sendungen (Seite ohne Kontext) */
    public bool $mine = false;

    public bool $onlyActive = false;

    #[Locked]
    public ?int $expanded = null;

    /** Aufgedeckte Zugangsdaten: [Empfänger-ID => true] */
    #[Locked]
    public array $revealed = [];

    /** Beim Öffnen noch ungesehene Eingänge (IDs), solange die Liste offen ist als „neu“ markiert */
    #[Locked]
    public array $newUploads = [];

    public ?string $notice = null;

    public ?string $error = null;

    public function mount(array $context = []): void
    {
        $this->context = $context;
        $this->authorizeList();
        $this->markUploadsSeen();
    }

    /** Angezeigte neue Eingänge gelten als gesehen (Badge in Navbar/Seitenleiste verschwindet). */
    private function markUploadsSeen(): void
    {
        // nur die tatsächlich angezeigten (die neuesten 30), nicht ältere ungesehene
        $this->newUploads = $this->uploadsQuery()->get(['id', 'seen_at'])
            ->whereNull('seen_at')->pluck('id')->all();

        if ($this->newUploads !== []) {
            Upload::whereKey($this->newUploads)->update(['seen_at' => now()]);
        }
    }

    /** @return Builder<Upload> */
    private function uploadsQuery(): Builder
    {
        return Upload::query()->latest('id')
            ->when($this->context !== [], fn ($q) => $q->where('context_key', Shipment::contextKey($this->context)))
            ->limit(30);
    }

    #[On('nfshare-sent')]
    public function refreshList(): void
    {
        $this->resetPage();
    }

    public function toggle(int $id): void
    {
        $this->authorizeShipment(Shipment::findOrFail($id));

        $this->expanded = $this->expanded === $id ? null : $id;
        $this->revealed = [];
    }

    public function reveal(int $recipientId): void
    {
        $recipient = Recipient::findOrFail($recipientId);
        $this->authorizeShipment($recipient->shipment);

        $this->revealed[$recipientId] = true;
    }

    public function refreshShipment(int $id, ShareService $service): void
    {
        $this->run($id, fn (Shipment $s) => $service->refresh($s), 'Status aus dem Portal geladen.');
    }

    public function extend(int $id, int $days, ShareService $service): void
    {
        $days = max(1, min($days, 90));

        $this->run($id, function (Shipment $s) use ($service, $days) {
            $base = $s->expires_at && $s->expires_at->isFuture() ? $s->expires_at->copy() : now();

            return $service->extend($s, Carbon::parse($base)->addDays($days));
        }, "Frist um {$days} Tage verlängert.");
    }

    public function revoke(int $id, ShareService $service): void
    {
        $this->run($id, fn (Shipment $s) => $service->revoke($s), 'Sendung widerrufen. Die Links sind ungültig, die Dateien im Portal gelöscht.');
    }

    public function unlock(int $recipientId, ShareService $service): void
    {
        $recipient = Recipient::findOrFail($recipientId);

        $this->run($recipient->share_shipment_id, fn () => $service->unlock($recipient), 'Empfänger wieder freigegeben.');
    }

    public function closeRequest(int $id, ShareService $service): void
    {
        $this->notice = $this->error = null;

        $request = UploadRequest::findOrFail($id);
        $this->authorizeList();

        if ($this->context !== []) {
            abort_unless($request->context_key === Shipment::contextKey($this->context), 404);
        }

        try {
            $service->closeUploadRequest($request);
            $this->notice = 'Anforderung beendet. Der Upload-Link ist ungültig.';
        } catch (PortalException $e) {
            report($e);
            $this->error = $e->userMessage();
        }
    }

    /**
     * @param  callable(Shipment): mixed  $action
     */
    private function run(int $id, callable $action, string $success): void
    {
        $this->notice = $this->error = null;

        $shipment = Shipment::findOrFail($id);
        $this->authorizeShipment($shipment);

        try {
            $action($shipment);
            $this->notice = $success;
        } catch (PortalException $e) {
            report($e);
            $this->error = $e->userMessage();
        } catch (Throwable $e) {
            report($e);
            $this->error = $e->getMessage();
        }
    }

    private function authorizeList(): void
    {
        abort_unless(auth()->check(), 403);

        if ($gate = config('nfshare.gate')) {
            Gate::authorize($gate, [$this->context]);
        }
    }

    /** Eine Aktion darf nur Sendungen betreffen, die diese Liste auch zeigt. */
    private function authorizeShipment(Shipment $shipment): void
    {
        $this->authorizeList();

        if ($this->context !== []) {
            abort_unless($shipment->context_key === Shipment::contextKey($this->context), 404);
        }
    }

    /**
     * Dateien der Dateiverwaltung zu den abgelegten Eingängen (Status filed), nach ID.
     * Leer, wenn nfgarching/files fehlt oder seine Routen nicht registriert sind.
     *
     * @param  Collection<int, Upload>  $uploads
     * @return array<int, object>
     */
    private function filedFiles(Collection $uploads): array
    {
        $class = 'Nfgarching\\Files\\Models\\File';

        if (! class_exists($class) || ! Route::has('files.show') || ! Route::has('download')) {
            return [];
        }

        $ids = $uploads->where('status', Upload::STATUS_FILED)->pluck('file_id')->filter()->unique()->values()->all();

        return $ids === [] ? [] : $class::query()->whereKey($ids)->get()->keyBy('id')->all();
    }

    public function render()
    {
        $query = Shipment::query()
            ->with(['recipients', 'files'])
            ->latest('id');

        if ($this->context !== []) {
            $query->forContext($this->context);
        }

        if ($this->mine) {
            $query->where('user_id', auth()->id());
        }

        if ($this->onlyActive) {
            $query->where('status', Shipment::STATUS_RELEASED)->where('expires_at', '>', now());
        }

        $shipments = $query->paginate(15);

        $events = $this->expanded
            ? Shipment::find($this->expanded)?->events()->orderByDesc('portal_event_id')->limit(50)->get()
            : null;

        $requests = UploadRequest::query()->withCount('uploads')->latest('id')
            ->when($this->context !== [], fn ($q) => $q->where('context_key', Shipment::contextKey($this->context)))
            ->when($this->mine, fn ($q) => $q->where('user_id', auth()->id()))
            ->when($this->onlyActive, fn ($q) => $q->where('status', 'open')->where('expires_at', '>', now()))
            ->limit(20)->get();

        $uploads = $this->uploadsQuery()->get();

        return view('nfshare::livewire.share-list', [
            'requests' => $requests,
            'uploads' => $uploads,
            'filedFiles' => $this->filedFiles($uploads),
            'shipments' => $shipments,
            'events' => $events,
            'recipientsByPortalId' => $this->expanded
                ? Recipient::where('share_shipment_id', $this->expanded)->get()->keyBy('portal_id')
                : collect(),
        ]);
    }
}
