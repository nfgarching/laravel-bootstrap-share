<?php

namespace Nfgarching\Share\Livewire;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Nfgarching\Share\Client\PortalException;
use Nfgarching\Share\Services\ShareService;
use Nfgarching\Share\Support\AddressParser;
use Nfgarching\Share\Support\FileGuard;
use Nfgarching\Share\Support\MailText;
use Throwable;

/**
 * Seite „Download-Portal“ (Route nfshare.compose) mit zwei Tabs:
 *   share    Unterlagen bereitstellen (Dateien mit Vorschau, Betreff, Abrufe)
 *   request  Unterlagen anfordern (persönlicher Upload-Link je Empfänger)
 *
 * Öffnen wie die Mailer-Seite mit <x-button.dispatch frame :href="route('nfshare.compose')" :data="[...]">:
 * Klick = generisches iframe-Modal, SHIFT = Popup, CTRL = Tab. Die Optionen kommen als
 * Query-Parameter, Arrays JSON-kodiert.
 * Danach: Event 'nfshare-sent' mit { id } (lokale Sendungs-ID, bei reiner Anforderung null)
 * im Fenster der Seite und – weitergereicht – im aufrufenden Fenster.
 *
 * Optionen:
 *   tab              share | request (Standard: share, ohne Dateien oder mit request_upload request)
 *   context          ['akte' => 123] – wird gespeichert, an die Adressquellen des Mailers gereicht
 *   files            Liste aus ['disk','path','name'] – geprüft durch FileGuard
 *   file_ids         IDs der Dateiverwaltung (nfgarching/files)
 *   to               Liste aus "a@b.de", "Name <a@b.de>" oder ['email','name']
 *   subject          Betreff (sieht der Empfänger nach der Passworteingabe)
 *   message          Hinweistext für die Abrufseite
 *   reference        z. B. Aktenzeichen (nur intern und im Portal-Protokoll)
 *   expires_days     Frist in Tagen
 *   max_downloads    Abrufe je Empfänger und Datei
 *   password         Passwortschutz vorbelegen
 *   request_upload   öffnet den Tab „Anfordern“ (alte Option)
 *   upload_subject   Welche Unterlagen angefordert werden
 *   upload_max_files Höchstzahl der Dateien je Upload-Link
 */
#[Layout('layout::popup')]
#[Title('Download-Portal')]
class ShareComposer extends Component
{
    /** Query-Parameter, die mount() als Optionen übernimmt */
    public const OPTIONS = [
        'tab', 'context', 'files', 'file_ids', 'to', 'subject', 'message', 'reference', 'expires_days',
        'max_downloads', 'password', 'request_upload', 'upload_subject', 'upload_max_files',
    ];

    public const TABS = ['share', 'request'];

    #[Locked]
    public array $context = [];

    /** Geprüfte Dateien; 'active' = wird bereitgestellt */
    #[Locked]
    public array $files = [];

    /** share = Unterlagen bereitstellen, request = Unterlagen anfordern */
    public string $tab = 'share';

    /** @var list<array{email: string, name: ?string, password: bool}> */
    public array $recipients = [];

    public string $addressInput = '';

    public string $subject = '';

    public string $message = '';

    public string $reference = '';

    public string $expiresAt = '';

    public int $maxDownloads = 5;

    /** Passwortschutz für neu hinzugefügte Empfänger */
    public bool $password = true;

    public ?string $error = null;

    /** Was hochgeladen werden soll, z. B. „Lohnabrechnungen 2025“ */
    public string $uploadSubject = '';

    public int $uploadMaxFiles = 10;

    /** Ergebnis nach der Freigabe (Seite bleibt offen, damit Link und Passwort sichtbar sind) */
    #[Locked]
    public ?array $result = null;

    public function mount(): void
    {
        $options = collect(request()->only(self::OPTIONS))
            ->map(fn ($v) => is_string($v) && json_validate($v) && is_array($decoded = json_decode($v, true)) ? $decoded : $v)
            ->all();

        $this->open($options);
    }

    protected function open(array $options): void
    {
        $this->authorizeShare((array) ($options['context'] ?? []));

        $this->context = (array) ($options['context'] ?? []);
        $this->subject = (string) ($options['subject'] ?? '');
        $this->message = (string) ($options['message'] ?? '');
        $this->reference = (string) ($options['reference'] ?? '');
        $this->password = (bool) ($options['password'] ?? config('nfshare.defaults.password', true));
        $this->maxDownloads = (int) ($options['max_downloads'] ?? config('nfshare.defaults.max_downloads', 5));
        $this->uploadSubject = (string) ($options['upload_subject'] ?? '');
        $this->uploadMaxFiles = max(1, min(20, (int) ($options['upload_max_files'] ?? config('nfshare.uploads.max_files', 10))));

        $days = (int) ($options['expires_days'] ?? config('nfshare.defaults.expires_days', 14));
        $this->expiresAt = now()->addDays(max(1, min($days, 90)))->toDateString();

        $max = (int) config('nfshare.files.max_files', 20);
        $rejected = 0;

        // Dateien der Dateiverwaltung (nfgarching/files) per ID: Pfad aus der
        // Datenbank, daher ohne Prüfung der freigegebenen Verzeichnisse
        foreach (array_slice((array) ($options['file_ids'] ?? []), 0, $max) as $fileId) {
            $checked = FileGuard::fromFilesPackage((int) $fileId);

            if ($checked === null) {
                $rejected++;

                continue;
            }

            $this->files[] = [...$checked, 'active' => true];
        }

        foreach (array_slice((array) ($options['files'] ?? []), 0, $max) as $file) {
            $checked = is_array($file) ? FileGuard::check($file) : null;

            if ($checked === null) {
                $rejected++;

                continue;
            }

            $this->files[] = [...$checked, 'active' => true];
        }

        if ($rejected > 0) {
            $this->error = $rejected === 1
                ? 'Eine Datei ist nicht freigegeben oder nicht vorhanden und wurde nicht übernommen.'
                : "{$rejected} Dateien sind nicht freigegeben oder nicht vorhanden und wurden nicht übernommen.";
        }

        foreach ((array) ($options['to'] ?? []) as $value) {
            if ($address = AddressParser::one($value)) {
                $this->addRecipient($address['email'], $address['name']);
            }
        }

        $tab = (string) ($options['tab'] ?? '');
        $this->tab = match (true) {
            in_array($tab, self::TABS, true) => $tab,
            (bool) ($options['request_upload'] ?? false), $this->files === [] => 'request',
            default => 'share',
        };
    }

    public function updatedTab(string $value): void
    {
        if (! in_array($value, self::TABS, true)) {
            $this->tab = 'share';
        }

        $this->resetValidation();
    }

    // ------------------------------------------------------------------ Empfänger

    public function addFromInput(): void
    {
        $parsed = AddressParser::many($this->addressInput);

        foreach ($parsed['valid'] as $address) {
            $this->addRecipient($address['email'], $address['name']);
        }

        $this->addressInput = implode('; ', $parsed['invalid']);

        if ($parsed['invalid']) {
            $this->addError('addressInput', 'Keine gültige Adresse: '.implode(', ', $parsed['invalid']));
        } else {
            $this->resetErrorBag('addressInput');
        }
    }

    public function addRecipient(string $email, ?string $name = null): void
    {
        $address = AddressParser::one(['email' => $email, 'name' => $name]);

        if ($address === null || collect($this->recipients)->contains('email', $address['email'])) {
            return;
        }

        if (count($this->recipients) >= 50) {
            $this->addError('recipients', 'Höchstens 50 Empfänger je Sendung.');

            return;
        }

        $this->recipients[] = [...$address, 'password' => $this->password];
        $this->resetErrorBag('recipients');
    }

    public function removeRecipient(int $index): void
    {
        unset($this->recipients[$index]);
        $this->recipients = array_values($this->recipients);
    }

    public function toggleFile(int $index): void
    {
        if (isset($this->files[$index])) {
            $this->files[$index]['active'] = ! $this->files[$index]['active'];
        }
    }

    /**
     * Vorschläge aus den Adressquellen des Mailers (z. B. Beteiligte der Akte),
     * falls nfgarching/mailer installiert ist.
     *
     * @return array<string, list<array{email: string, name: ?string, hint: ?string}>>
     */
    #[Computed]
    public function suggestions(): array
    {
        $resolver = 'Nfgarching\\Mailer\\Sources\\RecipientResolver';

        if (! class_exists($resolver) || $this->context === []) {
            return [];
        }

        try {
            return app($resolver)->suggestions($this->context);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** Mailer-Seite für „E-Mail mit Link schreiben“ vorhanden */
    #[Computed]
    public function mailerAvailable(): bool
    {
        return Route::has('nfmailer.compose');
    }

    /** Dateivorschau wie in der Dateiverwaltung (x-button.filelink / x-storage.link aus nfgarching/files) */
    #[Computed]
    public function previewAvailable(): bool
    {
        return class_exists('Nfgarching\\Files\\Enums\\FileType') && Route::has('download');
    }

    /**
     * Datensätze der Dateiverwaltung zu den übergebenen file_ids (für x-button.filelink:
     * richtiger Name und generierte Vorschau).
     *
     * @return array<int, object>
     */
    #[Computed]
    public function fileModels(): array
    {
        $class = 'Nfgarching\\Files\\Models\\File';
        $ids = array_values(array_filter(array_column($this->files, 'file_id')));

        if ($ids === [] || ! class_exists($class)) {
            return [];
        }

        return $class::query()->whereKey($ids)->get()->keyBy('id')->all();
    }

    /** URL der Mailer-Seite, vorbelegt wie die Optionen von nfmailer.compose */
    public function mailUrl(array $mail): string
    {
        return url()->query(route('nfmailer.compose'), array_map(
            fn ($value) => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value,
            $mail,
        ));
    }

    // ------------------------------------------------------------------ Freigabe

    public function share(ShareService $service): void
    {
        $this->authorizeShare($this->context);
        $this->error = null;

        $request = $this->tab === 'request';

        // Noch nicht übernommene Eingabe im Adressfeld mitnehmen
        if (trim($this->addressInput) !== '') {
            $this->addFromInput();

            if ($this->getErrorBag()->has('addressInput')) {
                return;
            }
        }

        $this->validate([
            'message' => ['nullable', 'string', 'max:5000'],
            'reference' => ['nullable', 'string', 'max:100'],
            'expiresAt' => ['required', 'date', 'after:today', 'before_or_equal:'.now()->addDays(90)->toDateString()],
            'recipients' => ['required', 'array', 'min:1', 'max:50'],
            'recipients.*.email' => ['required', 'email:rfc', 'max:255'],
            'recipients.*.name' => ['nullable', 'string', 'max:255'],
            'recipients.*.password' => ['boolean'],
            ...($request ? [
                'uploadSubject' => ['required', 'string', 'max:200'],
                'uploadMaxFiles' => ['required', 'integer', 'min:1', 'max:20'],
            ] : [
                'subject' => ['required', 'string', 'max:200'],
                'maxDownloads' => ['required', 'integer', 'min:1', 'max:100'],
            ]),
        ], [
            'subject.required' => 'Bitte einen Betreff angeben.',
            'uploadSubject.required' => 'Bitte angeben, welche Unterlagen angefordert werden.',
            'recipients.required' => 'Bitte mindestens einen Empfänger hinzufügen.',
            'expiresAt.after' => 'Die Frist muss in der Zukunft liegen.',
            'expiresAt.before_or_equal' => 'Höchstens 90 Tage.',
        ]);

        $expiresAt = Carbon::parse($this->expiresAt)->endOfDay();

        try {
            $request ? $this->requestUploads($service, $expiresAt) : $this->shareFiles($service, $expiresAt);
        } catch (PortalException $e) {
            report($e);
            $this->error = $e->userMessage();
        } catch (Throwable $e) {
            report($e);
            $this->error = 'Der Vorgang ist fehlgeschlagen: '.$e->getMessage();
        }
    }

    private function shareFiles(ShareService $service, Carbon $expiresAt): void
    {
        $files = array_values(array_filter($this->files, fn ($file) => $file['active']));

        if ($files === []) {
            $this->addError('files', 'Bitte mindestens eine Datei auswählen.');

            return;
        }

        // Dateien erneut prüfen: zwischen Öffnen und Freigabe könnten sie verschwunden sein
        $checked = array_values(array_filter(array_map(
            fn ($file) => isset($file['file_id']) ? FileGuard::fromFilesPackage((int) $file['file_id']) : FileGuard::check($file),
            $files,
        )));

        if ($checked === []) {
            $this->addError('files', 'Die ausgewählten Dateien sind nicht mehr vorhanden.');

            return;
        }

        $result = $service->share([
            'context' => $this->context,
            'reference' => $this->reference ?: null,
            'subject' => $this->subject,
            'message' => $this->message ?: null,
            // Ende des gewählten Tages in der Zeitzone der Anwendung
            'expires_at' => $expiresAt,
            'max_downloads' => $this->maxDownloads,
            'recipients' => $this->recipients,
            'files' => $checked,
        ], auth()->id());

        $shipment = $result->shipment;
        $links = [];

        foreach ($shipment->recipients as $recipient) {
            $links[$recipient->email] = ['recipient' => $recipient, ...($result->links[$recipient->id] ?? [])];
        }

        $this->finish('share', $shipment->subject, $shipment->expires_at, $shipment->id, function (array $r) use ($links, $shipment) {
            $link = $links[$r['email']] ?? null;

            return [
                'url' => $link['url'] ?? null,
                'password' => $link['password'] ?? null,
                'mail' => $link && isset($link['url']) ? MailText::for($shipment, $link['recipient'], $link['url']) : null,
            ];
        });
    }

    private function requestUploads(ShareService $service, Carbon $expiresAt): void
    {
        $uploads = [];

        foreach ($this->recipients as $recipient) {
            $uploads[$recipient['email']] = $service->requestUpload([
                'context' => $this->context,
                'reference' => $this->reference ?: null,
                'subject' => $this->uploadSubject,
                'message' => $this->message ?: null,
                'email' => $recipient['email'],
                'name' => $recipient['name'],
                'expires_at' => $expiresAt,
                'max_files' => $this->uploadMaxFiles,
            ], auth()->id());
        }

        $this->finish('request', $this->uploadSubject, $expiresAt, null, function (array $r) use ($uploads) {
            $upload = $uploads[$r['email']] ?? null;

            return [
                'url' => $upload['url'] ?? null,
                'password' => $upload['password'] ?? null,
                'mail' => $upload ? MailText::forRequest($upload['request'], $upload['url']) : null,
            ];
        });
    }

    /** Ergebnis je Empfänger aufbauen; $links liefert url, password und mail (Betreff/Text) */
    private function finish(string $kind, string $subject, Carbon $expires, ?int $shipmentId, callable $links): void
    {
        $this->result = [
            'kind' => $kind,
            'id' => $shipmentId,
            'subject' => $subject,
            'expires' => $expires->timezone(config('app.timezone'))->format('d.m.Y H:i'),
            'stored' => (bool) config('nfshare.store_secrets', true),
            'recipients' => collect($this->recipients)->map(function ($r) use ($links) {
                $link = $links($r);

                return [
                    'email' => $r['email'],
                    'name' => $r['name'],
                    'url' => $link['url'],
                    'password' => $link['password'],
                    'mail' => $link['mail'] ? [
                        'context' => $this->context,
                        'to' => [['email' => $r['email'], 'name' => $r['name']]],
                        'links' => false,
                        ...$link['mail'],
                    ] : null,
                ];
            })->values()->all(),
        ];

        $this->dispatch('nfshare-sent', id: $shipmentId);
    }

    private function authorizeShare(array $context): void
    {
        abort_unless(auth()->check(), 403);

        if ($gate = config('nfshare.gate')) {
            Gate::authorize($gate, [$context]);
        }
    }

    public function render()
    {
        return view('nfshare::livewire.share-composer');
    }
}
