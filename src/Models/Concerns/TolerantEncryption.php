<?php

namespace Nfgarching\Share\Models\Concerns;

use Illuminate\Contracts\Encryption\DecryptException;

/**
 * Verschlüsselte Attribute (Casts encrypted, encrypted:array, …), die mit einem anderen
 * APP_KEY geschrieben wurden, liefern null statt einer DecryptException („The MAC is
 * invalid.“). So bricht eine Liste nicht an einem einzelnen Datensatz ab; die Ansicht
 * fragt hasUnreadableAttributes() ab und kennzeichnet ihn.
 *
 * Abhilfe ohne Datenverlust: den alten Schlüssel in APP_PREVIOUS_KEYS eintragen.
 */
trait TolerantEncryption
{
    private ?bool $unreadable = null;

    public function fromEncryptedString($value)
    {
        try {
            return parent::fromEncryptedString($value);
        } catch (DecryptException) {
            $this->unreadable = true;

            return null;
        }
    }

    /** Mindestens ein verschlüsseltes Attribut ist mit dem aktuellen Schlüssel nicht lesbar. */
    public function hasUnreadableAttributes(): bool
    {
        if ($this->unreadable === null) {
            $this->unreadable = false;

            foreach ($this->getCasts() as $key => $cast) {
                if (is_string($cast) && str_starts_with($cast, 'encrypted')
                    && is_string($value = $this->attributes[$key] ?? null) && $value !== '') {
                    $this->fromEncryptedString($value);
                }
            }
        }

        return $this->unreadable;
    }
}
