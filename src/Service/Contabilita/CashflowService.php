<?php

namespace App\Service\Contabilita;

use App\Entity\Canone;
use App\Entity\CostoVendita;
use App\Entity\Movimento;
use App\Entity\PagamentoVendita;
use App\Entity\Vendita;
use App\Enum\StatoVendita;
use App\Enum\TipoMovimento;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Costruisce la serie mensile del cash flow (adattato da BILLICON): confronto
 * tra consuntivo (movimenti di prima nota, LORDI: quanto è passato davvero
 * dai conti) e previsione (rate attese dalle pratiche + canoni attivi contro
 * costi fornitore previsti + canoni passivi). Niente costo del personale né
 * provvigioni: rimandati.
 */
class CashflowService
{
    private const MESI = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Serie dei 12 mesi dell'anno indicato. `$oggi` fissa il confine tra mesi
     * trascorsi (consuntivo) e mese in corso/futuri (previsione).
     *
     * @return list<MeseCashflow>
     */
    public function serieAnnuale(int $anno, ?\DateTimeImmutable $oggi = null): array
    {
        $oggi ??= new \DateTimeImmutable('today');
        $annoCorrente = (int) $oggi->format('Y');
        $meseCorrente = (int) $oggi->format('n');

        $consuntivo = $this->consuntivoPerMese($anno);
        $incassiPrevisti = $this->perMese($this->incassiPrevisti(), $anno);
        $costiPrevisti = $this->perMese($this->costiPrevisti(), $anno);
        $canoniPassivi = $this->canoniPerMese($anno, attivi: false);
        $canoniAttivi = $this->canoniPerMese($anno, attivi: true);

        $serie = [];
        for ($mese = 1; $mese <= 12; ++$mese) {
            $entrateCons = round($consuntivo['entrate'][$mese] ?? 0.0, 2);
            $usciteCons = round($consuntivo['uscite'][$mese] ?? 0.0, 2);
            $entratePrev = round(($incassiPrevisti[$mese] ?? 0.0) + ($canoniAttivi[$mese] ?? 0.0), 2);
            $uscitePrev = round(($costiPrevisti[$mese] ?? 0.0) + ($canoniPassivi[$mese] ?? 0.0), 2);

            $serie[] = new MeseCashflow(
                anno: $anno,
                mese: $mese,
                etichetta: self::MESI[$mese - 1],
                consuntivo: round($entrateCons - $usciteCons, 2),
                previsione: round($entratePrev - $uscitePrev, 2),
                entrateConsuntivo: $entrateCons,
                usciteConsuntivo: $usciteCons,
                entratePrevisione: $entratePrev,
                uscitePrevisione: $uscitePrev,
                passato: $anno < $annoCorrente || ($anno === $annoCorrente && $mese < $meseCorrente),
                inCorso: $anno === $annoCorrente && $mese === $meseCorrente,
            );
        }

        return $serie;
    }

    /**
     * Gli incassi attesi: le rate del piano pagamenti non ancora incassate,
     * con una data di scadenza, delle pratiche non annullate.
     *
     * @return list<ScadenzaPrevista>
     */
    public function incassiPrevisti(): array
    {
        $out = [];
        foreach ($this->em->getRepository(PagamentoVendita::class)->findAll() as $riga) {
            $vendita = $riga->getVendita();
            if ($riga->isIncassato() || null === $riga->getScadenza() || (float) $riga->getImporto() <= 0
                || null === $vendita || StatoVendita::ANNULLATA === $vendita->getStato()) {
                continue;
            }
            $out[] = new ScadenzaPrevista(
                $riga->getScadenza(),
                (float) $riga->getImporto(),
                trim(($riga->getDescrizione() ?: 'Rata') . ' · ' . $vendita->getTitolo()),
                $vendita,
            );
        }
        usort($out, static fn (ScadenzaPrevista $a, ScadenzaPrevista $b) => $a->data <=> $b->data);

        return $out;
    }

    /**
     * I costi fornitore attesi: righe costo non pagate, con scadenza, delle
     * pratiche non annullate (lordo).
     *
     * @return list<ScadenzaPrevista>
     */
    public function costiPrevisti(): array
    {
        $out = [];
        foreach ($this->em->getRepository(CostoVendita::class)->findAll() as $riga) {
            $vendita = $riga->getVendita();
            if ($riga->isPagato() || null === $riga->getScadenza() || $riga->lordo() <= 0
                || null === $vendita || StatoVendita::ANNULLATA === $vendita->getStato()) {
                continue;
            }
            $voce = $riga->getFornitore()?->getRagioneSociale() ?? $riga->getDescrizione();
            $out[] = new ScadenzaPrevista(
                $riga->getScadenza(),
                $riga->lordo(),
                trim(($voce ?: 'Fornitore') . ' · ' . $vendita->getTitolo()),
                $vendita,
            );
        }
        usort($out, static fn (ScadenzaPrevista $a, ScadenzaPrevista $b) => $a->data <=> $b->data);

        return $out;
    }

    /**
     * Consuntivo per mese dai movimenti (lordo), scomposto in entrate e uscite.
     *
     * @return array{entrate: array<int, float>, uscite: array<int, float>}
     */
    private function consuntivoPerMese(int $anno): array
    {
        $entrate = [];
        $uscite = [];
        foreach ($this->em->getRepository(Movimento::class)->findAll() as $movimento) {
            $data = $movimento->getData();
            if (null === $data || (int) $data->format('Y') !== $anno) {
                continue;
            }
            $mese = (int) $data->format('n');
            if (TipoMovimento::INCASSO === $movimento->getTipo()) {
                $entrate[$mese] = ($entrate[$mese] ?? 0.0) + $movimento->lordo();
            } else {
                $uscite[$mese] = ($uscite[$mese] ?? 0.0) + $movimento->lordo();
            }
        }

        return ['entrate' => $entrate, 'uscite' => $uscite];
    }

    /**
     * @param list<ScadenzaPrevista> $scadenze
     *
     * @return array<int, float>
     */
    private function perMese(array $scadenze, int $anno): array
    {
        $out = [];
        foreach ($scadenze as $scadenza) {
            if ((int) $scadenza->data->format('Y') !== $anno) {
                continue;
            }
            $mese = (int) $scadenza->data->format('n');
            $out[$mese] = ($out[$mese] ?? 0.0) + $scadenza->importo;
        }

        return $out;
    }

    /**
     * Canoni ricorrenti per mese (lordo mensile), imputati ai soli mesi in cui
     * la finestra di validità è attiva. I passivi sono uscite previste, gli
     * attivi entrate previste: mai nello stesso mucchio.
     *
     * @return array<int, float>
     */
    private function canoniPerMese(int $anno, bool $attivi): array
    {
        $out = [];
        foreach ($this->em->getRepository(Canone::class)->findAll() as $canone) {
            if ($canone->totale() <= 0.0 || $canone->eAttivo() !== $attivi) {
                continue;
            }

            for ($mese = 1; $mese <= 12; ++$mese) {
                $inizioMese = new \DateTimeImmutable(sprintf('%04d-%02d-01', $anno, $mese));
                $fineMese = $inizioMese->modify('last day of this month');
                if ($canone->attivoNelPeriodo($inizioMese, $fineMese)) {
                    $out[$mese] = ($out[$mese] ?? 0.0) + $canone->totale();
                }
            }
        }

        return $out;
    }

    /**
     * Stima dell'IVA del periodo: IVA dei movimenti di entrata meno IVA dei
     * movimenti di uscita. È una stima di prima nota, non la liquidazione:
     * quella la fa il commercialista.
     */
    public function ivaNetta(\DateTimeImmutable $da, \DateTimeImmutable $a): float
    {
        $iva = 0.0;
        foreach ($this->em->getRepository(Movimento::class)->findAll() as $movimento) {
            $data = $movimento->getData();
            if (null === $data || $data < $da || $data > $a) {
                continue;
            }
            $iva += $movimento->importoIva() * $movimento->getTipo()->segno();
        }

        return round($iva, 2);
    }
}
