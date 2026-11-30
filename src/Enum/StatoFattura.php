<?php

namespace App\Enum;

/**
 * Gli stati del ciclo di vita di una fattura (da BILLICON).
 * da_emettere → bozza → emessa, poi — quando l'invio SdI sarà attivo —
 * inviata → consegnata | scartata.
 */
enum StatoFattura: string
{
    /** In coda dalla pratica, nessun numero: non è ancora un obbligo fiscale. */
    case DA_EMETTERE = 'da_emettere';
    case BOZZA = 'bozza';
    /** Numerata e datata: entra nel registro. */
    case EMESSA = 'emessa';
    case INVIATA = 'inviata';
    case CONSEGNATA = 'consegnata';
    case SCARTATA = 'scartata';

    public function label(): string
    {
        return match ($this) {
            self::DA_EMETTERE => 'Da emettere',
            self::BOZZA => 'Bozza',
            self::EMESSA => 'Emessa',
            self::INVIATA => 'Inviata a SdI',
            self::CONSEGNATA => 'Consegnata',
            self::SCARTATA => 'Scartata',
        };
    }

    public function badgeClass(): string
    {
        return 'badge ' . match ($this) {
            self::DA_EMETTERE => 'badge-contattato',
            self::BOZZA => 'badge-nuovo',
            self::EMESSA => 'badge-preventivo_inviato',
            self::INVIATA => 'badge-trattativa',
            self::CONSEGNATA => 'badge-vinto',
            self::SCARTATA => 'badge-perso',
        };
    }

    /** La fattura è ancora modificabile (non ha un numero nel registro)? */
    public function modificabile(): bool
    {
        return \in_array($this, [self::DA_EMETTERE, self::BOZZA], true);
    }
}
