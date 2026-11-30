<?php

namespace Nfgarching\Share\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Nfgarching\Share\Models\Concerns\TolerantEncryption;

/**
 * Eine aus dem Portal abgeholte Datei.
 *
 * status: stored (auf disk/path abgelegt), filed (als Datei in nfgarching/files,
 *         file_id gesetzt), quarantined (Virenfund, in der Quarantäne)
 *
 * seen_at: gesetzt, sobald der Eingang in einer Übersicht (nf-share-list) angezeigt
 *          wurde; ohne Wert zählt er als neu (Badge in Navbar und Seitenleiste).
 */
class Upload extends Model
{
    use TolerantEncryption;

    public const STATUS_STORED = 'stored';

    public const STATUS_FILED = 'filed';

    public const STATUS_QUARANTINED = 'quarantined';

    protected $table = 'share_uploads';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'context' => 'encrypted:array',
            'sender_email' => 'encrypted',
            'sender_name' => 'encrypted',
            'subject' => 'encrypted',
            'message' => 'encrypted',
            'size' => 'integer',
            'received_at' => 'datetime',
            'notified_at' => 'datetime',
            'seen_at' => 'datetime',
        ];
    }

    /** Neue Eingänge: noch in keiner Übersicht angezeigt */
    public function scopeUnseen(Builder $query): void
    {
        $query->whereNull('seen_at');
    }

    /**
     * Anzahl neuer Eingänge für Navbar/Seitenleiste. Fehlt die Tabelle oder Spalte
     * (Migration noch nicht gelaufen), liefert sie 0, statt jede Seite abzubrechen.
     */
    public static function unseenCount(): int
    {
        try {
            return static::query()->unseen()->count();
        } catch (QueryException $e) {
            report($e);

            return 0;
        }
    }

    public function uploadRequest(): BelongsTo
    {
        return $this->belongsTo(UploadRequest::class, 'share_upload_request_id');
    }

    public function senderLabel(): string
    {
        return $this->sender_name ? "{$this->sender_name} <{$this->sender_email}>" : (string) $this->sender_email;
    }
}
