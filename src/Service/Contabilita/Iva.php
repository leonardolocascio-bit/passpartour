<?php

namespace App\Service\Contabilita;

/**
 * Calcolo IVA della prima nota (da BILLICON). Regola: si inserisce sempre
 * l'IMPONIBILE; il totale lordo è imponibile × (1 + aliquota/100).
 */
final class Iva
{
    public static function lordo(float $imponibile, float $aliquota): float
    {
        return $imponibile * (1 + $aliquota / 100);
    }

    public static function imposta(float $imponibile, float $aliquota): float
    {
        return $imponibile * $aliquota / 100;
    }
}
