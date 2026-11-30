<?php

namespace App\Enum;

/** Un movimento di prima nota (o un canone ricorrente) è un incasso o un pagamento. */
enum TipoMovimento: string
{
    case INCASSO = 'incasso';
    case PAGAMENTO = 'pagamento';

    public function label(): string
    {
        return match ($this) {
            self::INCASSO => 'Entrata',
            self::PAGAMENTO => 'Uscita',
        };
    }

    /** +1 per le entrate, -1 per le uscite: comodo per i saldi. */
    public function segno(): int
    {
        return self::INCASSO === $this ? 1 : -1;
    }
}
