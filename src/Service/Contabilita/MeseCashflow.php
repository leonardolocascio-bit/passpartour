<?php

namespace App\Service\Contabilita;

/**
 * Valore mensile del cash flow (da BILLICON), scomposto in entrate e uscite
 * sia a consuntivo (dai movimenti registrati, lordi) sia in previsione (rate
 * attese dalle pratiche + canoni attivi − costi fornitore previsti − canoni
 * passivi). `passato` segna i mesi già chiusi, `inCorso` il mese di oggi: il
 * consuntivo si legge su entrambi (quello del mese in corso è parziale, e il
 * grafico lo dice), la previsione su tutti. Sola lettura.
 */
final readonly class MeseCashflow
{
    public function __construct(
        public int $anno,
        public int $mese,
        public string $etichetta,
        public float $consuntivo,
        public float $previsione,
        public float $entrateConsuntivo = 0.0,
        public float $usciteConsuntivo = 0.0,
        public float $entratePrevisione = 0.0,
        public float $uscitePrevisione = 0.0,
        public bool $passato = false,
        public bool $inCorso = false,
    ) {
    }

    /** Il consuntivo si mostra sui mesi chiusi e su quello in corso (parziale). */
    public function haConsuntivo(): bool
    {
        return $this->passato || $this->inCorso;
    }

    /**
     * La serie nel formato del grafico: un posto solo, così ogni pagina
     * disegna la stessa cosa.
     *
     * @param list<self> $serie
     *
     * @return array<string, list<mixed>>
     */
    public static function grafico(array $serie): array
    {
        return [
            'labels' => array_map(static fn (self $m) => $m->etichetta, $serie),
            'passato' => array_map(static fn (self $m) => $m->passato, $serie),
            'inCorso' => array_map(static fn (self $m) => $m->inCorso, $serie),
            // Consuntivo (movimenti registrati): mesi chiusi e mese in corso.
            'entrateConsuntivo' => array_map(static fn (self $m) => $m->haConsuntivo() ? $m->entrateConsuntivo : null, $serie),
            'usciteConsuntivo' => array_map(static fn (self $m) => $m->haConsuntivo() ? $m->usciteConsuntivo : null, $serie),
            // Previsione: presente in ogni mese, anche in quelli trascorsi.
            'entratePrevisione' => array_map(static fn (self $m) => $m->entratePrevisione, $serie),
            'uscitePrevisione' => array_map(static fn (self $m) => $m->uscitePrevisione, $serie),
            'margineConsuntivo' => array_map(static fn (self $m) => $m->haConsuntivo() ? $m->margineConsuntivo() : null, $serie),
            'marginePrevisione' => array_map(static fn (self $m) => $m->marginePrevisione(), $serie),
        ];
    }

    /** Margine lordo consuntivo (entrate − uscite dei movimenti). */
    public function margineConsuntivo(): float
    {
        return round($this->entrateConsuntivo - $this->usciteConsuntivo, 2);
    }

    /** Margine lordo previsto (incassi attesi − costi previsti − canoni). */
    public function marginePrevisione(): float
    {
        return round($this->entratePrevisione - $this->uscitePrevisione, 2);
    }
}
