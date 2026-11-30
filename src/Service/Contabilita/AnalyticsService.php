<?php

namespace App\Service\Contabilita;

use App\Entity\Lead;
use App\Entity\Movimento;
use App\Entity\Preventivo;
use App\Entity\Utente;
use App\Entity\Vendita;
use App\Enum\StatoVendita;
use App\Enum\TipoMovimento;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Analytics della contabilità (pattern «perimetro» di BILLICON: le pratiche
 * si leggono una volta sola e tutti i report girano sugli stessi numeri).
 * Perimetro = vendite dell'anno (non annullate), con fatturato, margine,
 * incassato; il giornale di prima nota dà la ripartizione per categoria.
 * Tutti i calcoli stanno qui: i template disegnano e basta.
 */
class AnalyticsService
{
    private const MESI = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<string, mixed> */
    public function calcola(int $anno, ?int $agenteId = null): array
    {
        $vendite = $this->perimetro($anno, $agenteId);
        $venditePrima = $this->perimetro($anno - 1, $agenteId);

        // ---- KPI con confronto sull'anno precedente ----
        $fatturato = $this->somma($vendite, static fn (Vendita $v) => (float) $v->getImportoTotale());
        $margine = $this->somma($vendite, static fn (Vendita $v) => (float) $v->getMargine());
        $incassato = $this->somma($vendite, static fn (Vendita $v) => $v->totaleIncassato());
        $fatturatoPrima = $this->somma($venditePrima, static fn (Vendita $v) => (float) $v->getImportoTotale());
        $incassatoPrima = $this->somma($venditePrima, static fn (Vendita $v) => $v->totaleIncassato());

        // ---- Andamento per mese: fatturato (pratiche aperte nel mese),
        //      incassato (movimenti delle pratiche) e cumulato ----
        $fatturatoMese = array_fill(1, 12, 0.0);
        foreach ($vendite as $v) {
            $fatturatoMese[(int) $v->getCreatedAt()->format('n')] += (float) $v->getImportoTotale();
        }
        $incassatoMese = array_fill(1, 12, 0.0);
        foreach ($this->em->getRepository(Movimento::class)->findAll() as $m) {
            if (TipoMovimento::INCASSO !== $m->getTipo() || null === $m->getVendita()
                || (int) $m->getData()?->format('Y') !== $anno) {
                continue;
            }
            if (null !== $agenteId && $m->getVendita()->getLead()?->getAssegnatario()?->getId() !== $agenteId) {
                continue;
            }
            $incassatoMese[(int) $m->getData()->format('n')] += $m->lordo();
        }
        $cumulato = [];
        $corsa = 0.0;
        for ($mese = 1; $mese <= 12; ++$mese) {
            $corsa += $incassatoMese[$mese];
            $cumulato[] = round($corsa, 2);
        }

        // ---- Imbuto commerciale: lead → preventivi → vendite, con i tempi ----
        $leads = array_filter(
            $this->em->getRepository(Lead::class)->findAll(),
            static fn (Lead $l) => (int) $l->getCreatedAt()->format('Y') === $anno
                && (null === $agenteId || $l->getAssegnatario()?->getId() === $agenteId),
        );
        $preventivi = array_filter(
            $this->em->getRepository(Preventivo::class)->findAll(),
            static fn (Preventivo $p) => (int) $p->getCreatedAt()->format('Y') === $anno
                && (null === $agenteId || $p->getLead()?->getAssegnatario()?->getId() === $agenteId),
        );
        $giorniChiusura = [];
        foreach ($vendite as $v) {
            if (null !== $v->getLead()) {
                $giorniChiusura[] = (int) $v->getLead()->getCreatedAt()->diff($v->getCreatedAt())->format('%a');
            }
        }

        // ---- Ripartizioni del perimetro ----
        $agenti = $this->raggruppa($vendite, static fn (Vendita $v) => $v->getLead()?->getAssegnatario()?->getNomeCompleto() ?? 'Non assegnate');
        $fonti = $this->raggruppa($vendite, static fn (Vendita $v) => $v->getLead()?->getFonte()?->label() ?? 'Senza fonte');
        $destinazioni = $this->raggruppa($vendite, static fn (Vendita $v) => $v->getLead()?->getDestinazione() ?: 'Senza destinazione');

        return [
            'anno' => $anno,
            'kpi' => [
                'pratiche' => \count($vendite),
                'fatturato' => $fatturato,
                'fatturato_delta' => $this->delta($fatturato, $fatturatoPrima),
                'incassato' => $incassato,
                'incassato_delta' => $this->delta($incassato, $incassatoPrima),
                'margine' => $margine,
                'margine_pct' => $fatturato > 0 ? round($margine / $fatturato * 100, 1) : null,
                'da_incassare' => max(0.0, round($fatturato - $incassato, 2)),
            ],
            'mesi' => [
                'labels' => self::MESI,
                'fatturato' => array_map(static fn (float $v) => round($v, 2), array_values($fatturatoMese)),
                'incassato' => array_map(static fn (float $v) => round($v, 2), array_values($incassatoMese)),
                'cumulato' => $cumulato,
            ],
            'imbuto' => [
                'lead' => \count($leads),
                'preventivi' => \count($preventivi),
                'vendite' => \count($vendite),
                'conv_preventivo' => \count($leads) > 0 ? round(\count($preventivi) / \count($leads) * 100) : null,
                'conv_vendita' => \count($preventivi) > 0 ? round(\count($vendite) / \count($preventivi) * 100) : null,
                'giorni_chiusura' => $this->statistica($giorniChiusura),
                'valore_medio' => \count($vendite) > 0 ? round($fatturato / \count($vendite), 2) : null,
            ],
            'agenti' => $agenti,
            'fonti' => $fonti,
            'destinazioni' => \array_slice($destinazioni, 0, 10),
            'categorie' => $this->bilancino($anno),
        ];
    }

    /** @return list<Vendita> le pratiche dell'anno, non annullate */
    private function perimetro(int $anno, ?int $agenteId): array
    {
        return array_values(array_filter(
            $this->em->getRepository(Vendita::class)->findAll(),
            static fn (Vendita $v) => StatoVendita::ANNULLATA !== $v->getStato()
                && (int) $v->getCreatedAt()->format('Y') === $anno
                && (null === $agenteId || $v->getLead()?->getAssegnatario()?->getId() === $agenteId),
        ));
    }

    /**
     * Entrate e uscite dell'anno per categoria, dal giornale (lordi).
     *
     * @return array{entrate: list<array{nome: string, importo: float}>, uscite: list<array{nome: string, importo: float}>}
     */
    private function bilancino(int $anno): array
    {
        $entrate = [];
        $uscite = [];
        foreach ($this->em->getRepository(Movimento::class)->findAll() as $m) {
            if ((int) $m->getData()?->format('Y') !== $anno) {
                continue;
            }
            $nome = $m->getCategoria()?->getNome() ?? 'Senza categoria';
            if (TipoMovimento::INCASSO === $m->getTipo()) {
                $entrate[$nome] = ($entrate[$nome] ?? 0.0) + $m->lordo();
            } else {
                $uscite[$nome] = ($uscite[$nome] ?? 0.0) + $m->lordo();
            }
        }
        $ordina = static function (array $mappa): array {
            arsort($mappa);

            return array_map(
                static fn (string $nome, float $importo) => ['nome' => $nome, 'importo' => round($importo, 2)],
                array_keys($mappa),
                array_values($mappa),
            );
        };

        return ['entrate' => $ordina($entrate), 'uscite' => $ordina($uscite)];
    }

    /**
     * @param list<Vendita> $vendite
     *
     * @return list<array{nome: string, pratiche: int, fatturato: float, margine: float, incassato: float}>
     */
    private function raggruppa(array $vendite, callable $chiave): array
    {
        $gruppi = [];
        foreach ($vendite as $v) {
            $nome = (string) $chiave($v);
            $gruppi[$nome] ??= ['nome' => $nome, 'pratiche' => 0, 'fatturato' => 0.0, 'margine' => 0.0, 'incassato' => 0.0];
            ++$gruppi[$nome]['pratiche'];
            $gruppi[$nome]['fatturato'] = round($gruppi[$nome]['fatturato'] + (float) $v->getImportoTotale(), 2);
            $gruppi[$nome]['margine'] = round($gruppi[$nome]['margine'] + (float) $v->getMargine(), 2);
            $gruppi[$nome]['incassato'] = round($gruppi[$nome]['incassato'] + $v->totaleIncassato(), 2);
        }
        usort($gruppi, static fn (array $a, array $b) => $b['fatturato'] <=> $a['fatturato']);

        return array_values($gruppi);
    }

    /** @param list<Vendita> $vendite */
    private function somma(array $vendite, callable $valore): float
    {
        $totale = 0.0;
        foreach ($vendite as $v) {
            $totale += (float) $valore($v);
        }

        return round($totale, 2);
    }

    /** Variazione % sull'anno precedente (null se il confronto non ha senso). */
    private function delta(float $attuale, float $precedente): ?float
    {
        return $precedente > 0 ? round(($attuale - $precedente) / $precedente * 100, 1) : null;
    }

    /**
     * Conteggio, media e mediana (da Statistica di BILLICON).
     *
     * @param list<int|float> $valori
     *
     * @return array{n: int, media: ?float, mediana: ?float}
     */
    private function statistica(array $valori): array
    {
        if ([] === $valori) {
            return ['n' => 0, 'media' => null, 'mediana' => null];
        }
        sort($valori);
        $n = \count($valori);
        $mediana = 1 === $n % 2
            ? (float) $valori[intdiv($n, 2)]
            : ($valori[$n / 2 - 1] + $valori[$n / 2]) / 2;

        return ['n' => $n, 'media' => round(array_sum($valori) / $n, 1), 'mediana' => round($mediana, 1)];
    }
}
