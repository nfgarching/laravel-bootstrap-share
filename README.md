# nfgarching/share

Dateien über das Download-Portal ([laravel-bootstrap-download-app](https://github.com/nfgarching/laravel-bootstrap-download-app))
bereitstellen statt sie als E-Mail-Anhang zu verschicken.

- **Seite „Download-Portal“** (Livewire 4, Bootstrap 5.3, im iframe-Modal): Tabs **„Unterlagen bereitstellen“** (Dateien mit Vorschau, Frist, Abruflimit, Passwort je Empfänger) und **„Unterlagen anfordern“**
- Nach der Freigabe **Link und Passwort je Empfänger**; mit dem Mailer-Package ein Klick zur fertig vorbereiteten **E-Mail mit dem Link** (ohne Passwort)
- **Übersicht der Sendungen** je Akte oder gesamt: Status, geöffnet, Abrufe, Protokoll; Frist verlängern, widerrufen, gesperrte Empfänger freigeben
- **Abrufprotokoll** wird alle fünf Minuten aus dem Portal geholt; der Absender bekommt beim ersten Abruf eine E-Mail
- **Rückkanal:** Unterlagen anfordern (Upload-Link je Empfänger, auch ohne bereitgestellte Dateien); Eingänge werden alle fünf Minuten abgeholt, entschlüsselt, geprüft und abgelegt – mit `nfgarching/files` direkt im Posteingang der Dateiverwaltung (`/files?zuordnung=offen`)
- **Mailer:** Mit `nfgarching/mailer` gehen „Download-Links“ automatisch über das Portal
- Laravel-Events für eigene Aktenvermerke
- Betreff, Adressen, Links und Passwörter liegen **verschlüsselt** in der Datenbank (`APP_KEY`)

> **Stand:** Versand (Phase 2) läuft im Testbetrieb. Rückkanal und Einbindung in Mailer
> und Dateiverwaltung (Phase 4/5) sind geschrieben, aber noch nicht in einer
> Laravel-Installation gelaufen; geprüft sind Syntax sowie Schlüssel und
> Entschlüsselung gegen den Vault des Portals. Vor dem Einsatz `composer test` ausführen.

---

## 1. Installation

`composer.json` der App (wie die übrigen nfgarching-Packages):

```json
"repositories": [
    { "type": "path", "url": "packages/nfgarching/share" }
],
"require": {
    "nfgarching/share": "*"
}
```

```bash
composer update nfgarching/share
php artisan vendor:publish --tag=nfshare-config     # optional: config/nfshare.php
php artisan migrate
```

Auf dem Portal einen API-Client anlegen (Werte werden nur einmal angezeigt):

```bash
docker compose exec app php artisan portal:client:create "Kanzlei intern"
```

`.env` der internen App:

```env
NFSHARE_URL=https://download.froehler-kollegen.de
NFSHARE_TOKEN=pk_…
NFSHARE_SECRET=sk_…
```

Verbindung prüfen:

```bash
php artisan share:check
```

`share:check` zeigt die Einstellungen und ruft das Protokoll des Portals ab. Bei
„Anmeldung abgelehnt“: Token und Schlüssel prüfen und die Uhrzeit beider Server –
das Portal lässt höchstens fünf Minuten Abweichung zu und jede Signatur nur einmal.

### Abgleich

Das Package trägt `share:sync` selbst in den Scheduler ein (alle fünf Minuten).
Es muss also nur der Scheduler der App laufen (`php artisan schedule:work` bzw.
der Cron-Eintrag). Abschalten mit `NFSHARE_SCHEDULE=false` und dann selbst in
`routes/console.php` eintragen.

## 2. Seite öffnen

Bereitstellen und Anfordern laufen über die Seite `nfshare.compose` (`GET /nfshare/compose`,
Layout `layout::popup`). Mit `nfgarching/core` öffnet `x-button.dispatch frame` sie wie die
Mailer-Seite: **Klick** = generisches iframe-Modal, **SHIFT** = Popup, **CTRL** = Tab. Die
Optionen kommen als Query-Parameter, Arrays JSON-kodiert (macht `x-button.dispatch`).

```blade
<x-button.dispatch frame frameSize="xl" :href="route('nfshare.compose')" :data="[
        'context'   => ['akte' => $akte->NR],
        'reference' => $akte->Aktenzeichen,
        'subject'   => 'Unterlagen zu Ihrer Angelegenheit',
        'files'     => [['disk' => 'local', 'path' => $pfad, 'name' => 'Bescheid.pdf']],
    ]" popup="width=1000,height=900" type="outline-dark" tooltip="Über Portal senden">
    <i class="bi bi-cloud-arrow-up"></i>
</x-button.dispatch>
```

Ohne Core: auf `route('nfshare.compose', [...])` verlinken.

Die Seite hat zwei Tabs; die Empfänger, der Hinweis, die Frist und die Referenz gelten für beide:

- **Unterlagen bereitstellen** – Dateien (abwählbar, Vorschau wie in der Dateiverwaltung über
  `x-button.filelink`/`x-storage.link` aus `nfgarching/files`: Klick = Modal, SHIFT = Popup,
  CTRL = Tab), Betreff, Abrufe je Datei, Passwort je Empfänger
- **Unterlagen anfordern** – welche Unterlagen, höchstens n Dateien; je Empfänger ein Upload-Link

Der Knopf unten führt die Aktion des offenen Tabs aus. Ohne Dateien (oder mit
`tab=request`) öffnet die Seite im Tab „Anfordern“.

Im iframe-Modal ist die Seite nur so hoch wie ihr Inhalt; solange eine Vorschau offen ist,
setzt sie `data-frame-fill`, damit das iframe die volle Höhe bekommt.

## 3. Optionen

| Option             | Typ                                       | Bedeutung |
|--------------------|-------------------------------------------|-----------|
| `tab`              | `share` \| `request`                      | Tab beim Öffnen (Standard: `share`, ohne Dateien `request`) |
| `context`          | array                                     | Wird gespeichert (Übersicht je Akte) und an die Adressquellen des Mailers gereicht |
| `files`            | Liste aus `['disk','path','name']`        | Nur Disks/Pfade aus `config('nfshare.files')` |
| `file_ids`         | Liste von IDs                             | Dateien der Dateiverwaltung (`nfgarching/files`) |
| `to`               | Liste aus `"a@b.de"`, `"Name <a@b.de>"` oder `['email','name']` | Vorbelegung |
| `subject`          | string                                    | Betreff; sieht der Empfänger erst nach der Passworteingabe |
| `message`          | string                                    | Hinweis auf der Abruf- bzw. Upload-Seite |
| `reference`        | string                                    | Intern, z. B. Aktenzeichen; steht auch im Portal |
| `expires_days`     | int                                       | Frist (Standard 14, höchstens 90) |
| `max_downloads`    | int                                       | Abrufe je Empfänger und Datei (Standard 5) |
| `password`         | bool                                      | Passwortschutz vorbelegen (Standard: an) |
| `upload_subject`   | string                                    | Angeforderte Unterlagen |
| `upload_max_files` | int                                       | Höchstzahl Dateien je Upload-Link (1–20) |
| `request_upload`   | bool                                      | Alte Form von `tab=request` |

Nach der Freigabe feuert die Seite `nfshare-sent` mit der lokalen Sendungs-ID (bei reiner
Anforderung `null`) und reicht es an das aufrufende Fenster weiter (iframe-Modal:
`window.parent`, Popup: `window.opener`) – `nf-share-list` lädt dort neu.

**Empfänger:** Ist `nfgarching/mailer` installiert und ein `context` übergeben, zeigt die
Seite die Vorschläge der Mailer-Adressquellen (Beteiligte der Akte, Favoriten …) zum
Anklicken. Freie Eingabe geht immer, auch mehrere Adressen auf einmal.

**E-Mail:** Mit dem Mailer öffnet „E-Mail mit Link schreiben“ die Mailer-Seite
(`nfmailer.compose`) im selben Fenster mit Empfänger, Betreff und Text (Vorlage in
`nfshare.mail`). Das Passwort steht nie in der E-Mail; es wird angezeigt und soll per
Telefon oder SMS mitgeteilt werden. Ohne Mailer zeigt die Seite den Text zum Kopieren.

## 4. Übersicht

```blade
{{-- in der Akte --}}
<livewire:nf-share-list :context="['akte' => $akte->id]" />
```

Gesamtübersicht: Route `nfshare.index` (`/nfshare`).

### Navbar und Seitenleiste

Mit `nfgarching/core` trägt der ServiceProvider über die Registries `NavbarNavigation` und
`SidebarNavigation` (order 96) bei:

- **Navbar** (`nfshare::parts.navitems`): Icon zur Übersicht mit Badge für **neue Eingänge**
  (`share_uploads.seen_at` leer, `Upload::unseenCount()`).
- **Seitenleiste** (`nfshare::parts.sidebar`): „Download-Portal“ mit Menü Sendungen und Eingänge,
  Bereitstellen und Anfordern (`nfshare.compose`, Tab `share`/`request`, iframe-Modal).

Ein Eingang gilt als gesehen, sobald `nf-share-list` ihn anzeigt (Gesamtübersicht oder in der
Akte, dort nur die Eingänge dieses Kontexts). Der Zustand gilt für die ganze Kanzlei, nicht je
Benutzer. Bis die Liste geschlossen wird, tragen die Einträge das Badge „neu“. Abschalten mit
`NFSHARE_NAVIGATION=false`, Icon über `nfshare.icon`.

### Anderer APP_KEY

Wurden Sendungen, Empfänger, Anforderungen oder Eingänge mit einem anderen `APP_KEY`
verschlüsselt, liefern die betroffenen Felder `null` (`Models\Concerns\TolerantEncryption`)
statt „The MAC is invalid.“. Die Liste zeigt sie mit dem Badge „nicht lesbar“. Wieder lesbar
werden sie, wenn der alte Schlüssel in `APP_PREVIOUS_KEYS` steht.

## 5. Im Code verwenden

```php
use Nfgarching\Share\Services\ShareService;

$result = app(ShareService::class)->share([
    'context'    => ['akte' => $akte->id],
    'subject'    => 'Entwurf Vereinbarung',
    'recipients' => [['email' => 'm@example.com', 'name' => 'Erika Muster', 'password' => true]],
    'files'      => [['disk' => 'local', 'path' => 'akten/1/entwurf.pdf', 'name' => 'Entwurf.pdf']],
], userId: auth()->id());

$result->links[$recipientId]['url'];
$result->links[$recipientId]['password'];
```

Dateien, die aus dem Browser kommen, vorher mit `FileGuard::check()` prüfen.

Weitere Methoden: `revoke($shipment)`, `extend($shipment, $datum)`, `setMaxDownloads()`,
`unlock($recipient)`, `refresh($shipment)`.

### Ereignisse

```php
use Nfgarching\Share\Events\PortalEventReceived;
use Nfgarching\Share\Events\ShipmentReleased;

Event::listen(ShipmentReleased::class, fn ($e) => /* Aktenvermerk: bereitgestellt */);

Event::listen(PortalEventReceived::class, function ($e) {
    if ($e->event->type === 'file.downloaded') {
        // $e->shipment->context, $e->recipient->email, $e->event->occurred_at
    }
});
```

Ereignisarten wie in der Portal-API (`link.opened`, `password.failed`, `link.locked`,
`file.downloaded`, `download.limit_reached`, `shipment.expired` …).

## 6. Rückkanal: Unterlagen anfordern und abholen

### Einrichten

```bash
php artisan migrate
php artisan share:keygen        # Schlüsselpaar erzeugen, öffentlichen Schlüssel im Portal hinterlegen
php artisan share:check         # zeigt Schlüssel, Ablage und Virenprüfung
```

Die Schlüsseldatei (`storage/app/private/nfshare/upload.key`, Rechte 0600) **in die Datensicherung
aufnehmen**: Ohne sie lassen sich noch nicht abgeholte Uploads nicht mehr öffnen.
`share:keygen --push` hinterlegt einen vorhandenen Schlüssel erneut (z. B. nach dem
Umzug des Portals), `--force` ersetzt ihn.

### Anfordern

Auf der Seite `nfshare.compose` den Tab **„Unterlagen anfordern“** wählen (oder mit
`tab=request` öffnen). Jeder Empfänger bekommt einen persönlichen Upload-Link; der Text für
die E-Mail kommt aus `nfshare.mail.request_body`.

```blade
<x-button.dispatch frame :href="route('nfshare.compose')" :data="[
    'context' => ['akte' => $akte->NR],
    'to' => [$mandant->email],
    'tab' => 'request',
    'upload_subject' => 'Lohnabrechnungen 2025',
]">Unterlagen anfordern</x-button.dispatch>
```

Bereitstellen und Anfordern in einem Zug geht nur noch im Code:
`MailText::for($shipment, $recipient, $url, $upload)` enthält dann beide Links.

Im Code: `app(ShareService::class)->requestUpload([...])`, beenden mit `closeUploadRequest()`.

### Abholen

`share:fetch-uploads` läuft alle fünf Minuten über den Scheduler: herunterladen,
Schlüssel öffnen, entschlüsseln, SHA-256 prüfen, optional Virenprüfung
(`NFSHARE_SCAN_COMMAND`, z. B. `clamdscan --no-summary --fdpass {file}`), ablegen,
im Portal quittieren. Scheitert ein Schritt, bleibt die Datei im Portal und wird beim
nächsten Lauf erneut versucht.

Ablage:

- **Mit `nfgarching/files`:** als Datei über `File::storeUpload()` (gekennzeichnet als
  Original, also fremdes Dokument), danach das Ereignis `NewFiles` mit Betreff und
  `data.source = 'portal'`. Enthält der Kontext `model_type` und `model_id`, gehört die
  Datei diesem Datensatz. In der Übersicht lädt der Dateiname die Datei herunter, das Badge
  „in der Dateiverwaltung“ öffnet sie dort (`files.show`).
- **Sonst:** auf `NFSHARE_UPLOAD_DISK` unter `nfshare/eingang/JJJJ/MM`, abrufbar in der Übersicht.

Funde der Virenprüfung landen in `nfshare/quarantaene` und werden nicht ausgeliefert.
Den Anfordernden (bzw. `NFSHARE_UPLOAD_NOTIFY` bei freien Uploads aus dem Konto)
benachrichtigt eine E-Mail je Vorgang. Für eigene Verarbeitung: Ereignis `UploadReceived`.

## 7. Mailer und Dateiverwaltung

**Mailer (`nfgarching/mailer`):** Ist das Share-Package eingerichtet, stellt der Schalter
„Als Download-Link senden“ die Anhänge über das Portal bereit. Jeder Empfänger – auch
CC und BCC – erhält eine eigene E-Mail mit persönlichem Link; das Passwort wird nach dem
Versand angezeigt oder auf Wunsch getrennt gemailt. Abschalten: `NFMAILER_LINKS_PORTAL=false`.

**Dateiverwaltung (`nfgarching/files`):** In der Dateiliste öffnet die Wolke an einer Datei
die Seite `nfshare.compose` (iframe-Modal) mit dieser Datei (per ID, daher ohne Prüfung der Verzeichnisse); ein Hinweis
„Portal · n“ zeigt, dass die Datei gerade bereitliegt und wie oft sie abgerufen wurde.
„Anfordern“ im Kopf der Liste fordert Unterlagen für den angezeigten Datensatz an; der
Kontext lautet dann `['model' => 'Typ:ID', 'model_type' => …, 'model_id' => …]`, und
Eingänge landen bei diesem Datensatz.

**Rechnungen (`nfgarching/invoicing`):** Die Rechnungsansicht versendet festgeschriebene
Rechnungen nur über das Portal („Über Download-Portal senden“, Seite `nfshare.compose` mit dem
PDF/A-3 von der Disk `invoicing`, freigegeben in `nfshare.files` nur für `*.pdf`). Der Kontext
enthält `invoice` (bei verknüpfter Akte davor `akte`); nach der Freigabe setzt der Listener
`MarkDispatchedViaPortal` des Invoicing-Packages die Rechnung auf „versandt“ (Versandweg
„Download-Portal“).

## 8. Sicherheit

- Die interne App ruft das Portal auf, nie umgekehrt. Jeder Aufruf ist mit Token,
  Zeitstempel und HMAC signiert; das Portal lässt jede Signatur nur einmal zu.
- Im Produktivbetrieb soll die API nur über einen WireGuard-Tunnel erreichbar sein.
  `NFSHARE_URL` zeigt dann auf die Tunnel-Adresse; die Links für die Empfänger
  liefert das Portal mit seiner öffentlichen Adresse.
- `NFSHARE_VERIFY=false` schaltet die TLS-Prüfung ab – nur zum Testen.
- Dateien aus dem Browser nur aus freigegebenen Disks/Verzeichnissen (`nfshare.files`).
- Mit `NFSHARE_STORE_SECRETS=false` werden Link und Passwort nicht gespeichert, sondern
  nur direkt nach der Freigabe angezeigt.
- Optional `nfshare.gate`: Gate-Name, wird mit dem Kontext geprüft
  (`Gate::define('share-files', fn ($user, array $context) => …)`).

## 9. Tests

```bash
composer install
composer test
```

## Lizenz

MIT
