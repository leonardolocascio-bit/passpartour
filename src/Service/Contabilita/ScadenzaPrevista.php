<?php

namespace App\Service\Contabilita;

use App\Entity\Vendita;

/**
 * Una voce attesa del cash flow: un incasso previsto (rata non incassata) o
 * un costo previsto (costo fornitore non pagato, canone del mese). Sola
 * lettura; `importo` è il lordo che passerà dal conto.
 */
final readonly class ScadenzaPrevista
{
    public function __construct(
        public \DateTimeImmutable $data,
        public float $importo,
        public string $voce,
        public ?Vendita $vendita = null,
    ) {
    }
}
