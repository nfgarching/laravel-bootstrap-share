<?php

namespace Nfgarching\Share\Client;

use RuntimeException;
use Throwable;

/**
 * Fehler bei einem Aufruf der Portal-API. $status ist 0, wenn das Portal
 * nicht erreichbar war (Verbindung, DNS, TLS, Zeitüberschreitung).
 */
class PortalException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly array $errors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /** Meldung für die Oberfläche, ohne technische Einzelheiten. */
    public function userMessage(): string
    {
        return match (true) {
            $this->status === 0 => 'Das Download-Portal ist nicht erreichbar. Bitte später erneut versuchen.',
            $this->status === 401 => 'Das Portal hat die Anmeldung abgelehnt. Bitte Token, Signaturschlüssel und Uhrzeit des Servers prüfen (php artisan share:check).',
            $this->status === 403 => 'Dem API-Client fehlt die nötige Berechtigung im Portal.',
            $this->status === 413 => 'Eine Datei ist zu groß für das Portal.',
            $this->status === 422 => 'Das Portal hat die Angaben abgelehnt: '.($this->fieldErrors() ?: $this->getMessage()),
            $this->status === 429 => 'Zu viele Anfragen an das Portal. Bitte kurz warten.',
            default => 'Das Portal hat einen Fehler gemeldet ('.$this->status.'): '.$this->getMessage(),
        };
    }

    /**
     * Validierungsfehler des Portals lesbar: „Betreff: zu lang“. Das Portal
     * liefert teils nur Übersetzungsschlüssel (validation.max.string); diese
     * werden auf kurze Texte abgebildet, Unbekanntes bleibt unverändert.
     */
    public function fieldErrors(): string
    {
        $parts = [];

        foreach ($this->errors as $field => $messages) {
            $texts = array_map(fn ($m) => self::RULES[$m] ?? (string) $m, (array) $messages);
            $parts[] = self::fieldLabel((string) $field).': '.implode(', ', array_unique($texts));
        }

        return implode('; ', $parts);
    }

    private const FIELDS = [
        'reference' => 'Aktenzeichen',
        'subject' => 'Betreff',
        'message' => 'Nachricht',
        'expires_at' => 'Ablaufdatum',
        'max_downloads' => 'Max. Downloads',
        'max_files' => 'Max. Dateien',
        'recipients' => 'Empfänger',
        'email' => 'E-Mail',
        'name' => 'Name',
        'password' => 'Kennwort',
    ];

    private const RULES = [
        'validation.max.string' => 'zu lang',
        'validation.max.array' => 'zu viele Einträge',
        'validation.max.numeric' => 'zu groß',
        'validation.min.numeric' => 'zu klein',
        'validation.required' => 'fehlt',
        'validation.email' => 'keine gültige E-Mail-Adresse',
        'validation.date' => 'kein gültiges Datum',
        'validation.after' => 'liegt nicht in der Zukunft',
        'validation.before_or_equal' => 'liegt zu weit in der Zukunft',
        'validation.integer' => 'keine ganze Zahl',
        'validation.distinct' => 'doppelt',
    ];

    /** recipients.0.email → „Empfänger 1 E-Mail“ */
    private static function fieldLabel(string $field): string
    {
        return collect(explode('.', $field))
            ->map(fn ($part) => ctype_digit($part) ? (string) ((int) $part + 1) : (self::FIELDS[$part] ?? $part))
            ->implode(' ');
    }
}
