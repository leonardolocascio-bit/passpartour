<?php

namespace App\Service\Contabilita;

/**
 * Le aliquote IVA italiane (da BILLICON): le quattro con l'imposta e le sette
 * «nature» dell'operazione a zero, quelle che la fattura elettronica chiede
 * quando l'IVA non c'è (per un'agenzia viaggi conta soprattutto N5, il regime
 * del margine 74-ter).
 */
final class AliquoteIva
{
    public const SCELTE = [
        '22' => '22% · ordinaria',
        '10' => '10% · ridotta',
        '5' => '5% · ridotta',
        '4' => '4% · minima',
        'N1' => '0% · N1 · escluse (art. 15)',
        'N2' => '0% · N2 · non soggette',
        'N3' => '0% · N3 · non imponibili (esportazioni, art. 8 e 9)',
        'N4' => '0% · N4 · esenti (art. 10)',
        'N5' => '0% · N5 · regime del margine (74-ter)',
        'N6' => '0% · N6 · inversione contabile (reverse charge)',
        'N7' => '0% · N7 · IVA assolta in altro Stato UE',
    ];

    /** Dalla scelta all'aliquota numerica: le nature valgono zero. */
    public static function aliquota(string $scelta): string
    {
        return str_starts_with($scelta, 'N') ? '0' : (\array_key_exists($scelta, self::SCELTE) ? $scelta : '22');
    }

    /** La natura, se la scelta è a zero. */
    public static function natura(string $scelta): ?string
    {
        return str_starts_with($scelta, 'N') && \array_key_exists($scelta, self::SCELTE) ? $scelta : null;
    }
}
