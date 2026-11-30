<?php

namespace App\Service\Contabilita;

use App\Entity\CategoriaMovimento;
use App\Entity\CostoVendita;
use App\Entity\Movimento;
use App\Entity\PagamentoVendita;
use App\Entity\Vendita;
use App\Enum\TipoMovimento;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Tiene allineata la prima nota alla pratica (pattern *CashflowSync di
 * BILLICON): ogni rata INCASSATA ha il suo movimento di entrata, ogni costo
 * PAGATO il suo movimento di uscita — uno per riga, creato/aggiornato al
 * salvataggio e rimosso se la spunta viene tolta. Idempotente: risalvare non
 * duplica nulla. Non tocca i movimenti registrati a mano.
 */
class VenditaCashflowSync
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Da chiamare dopo aver aggiornato le righe della vendita (prima del flush finale). */
    public function sincronizza(Vendita $vendita): void
    {
        foreach ($vendita->getRighePagamento() as $riga) {
            $this->allineaIncasso($vendita, $riga);
        }
        foreach ($vendita->getRigheCosto() as $riga) {
            $this->allineaCosto($vendita, $riga);
        }
    }

    /** Da chiamare PRIMA di rimuovere una riga: elimina il movimento collegato. */
    public function rimuoviMovimentoDi(PagamentoVendita|CostoVendita $riga): void
    {
        if (null !== $riga->getMovimento()) {
            $this->em->remove($riga->getMovimento());
            $riga->setMovimento(null);
        }
    }

    private function allineaIncasso(Vendita $vendita, PagamentoVendita $riga): void
    {
        if (!$riga->isIncassato() || (float) $riga->getImporto() <= 0) {
            $this->rimuoviMovimentoDi($riga);

            return;
        }

        $movimento = $riga->getMovimento();
        if (null === $movimento) {
            $movimento = (new Movimento())
                ->setCategoria($this->categoriaDefault(TipoMovimento::INCASSO, 'Incassi pratiche'));
            $this->em->persist($movimento);
            $riga->setMovimento($movimento);
        }

        // L'incasso dal cliente è il lordo che entra in cassa: niente IVA
        // esposta sul movimento (il 74-ter la tratta sul margine, in fattura).
        $movimento
            ->setTipo(TipoMovimento::INCASSO)
            ->setData($riga->getDataIncasso() ?? $riga->getScadenza() ?? new \DateTimeImmutable('today'))
            ->setDescrizione(mb_substr(trim(($riga->getDescrizione() ?: 'Incasso') . ' · ' . $vendita->getTitolo()), 0, 200))
            ->setImporto($riga->getImporto() ?? '0')
            ->setIva('0')
            ->setConto($riga->getConto())
            ->setMetodo($riga->getMetodo())
            ->setVendita($vendita);
    }

    private function allineaCosto(Vendita $vendita, CostoVendita $riga): void
    {
        if (!$riga->isPagato() || (float) $riga->getImponibile() <= 0) {
            $this->rimuoviMovimentoDi($riga);

            return;
        }

        $movimento = $riga->getMovimento();
        if (null === $movimento) {
            $movimento = (new Movimento())
                ->setCategoria($this->categoriaDefault(TipoMovimento::PAGAMENTO, 'Fornitori viaggi'));
            $this->em->persist($movimento);
            $riga->setMovimento($movimento);
        }

        $movimento
            ->setTipo(TipoMovimento::PAGAMENTO)
            ->setData($riga->getDataPagamento() ?? $riga->getScadenza() ?? new \DateTimeImmutable('today'))
            ->setDescrizione(mb_substr(trim(($riga->getDescrizione() ?: 'Pagamento fornitore') . ' · ' . $vendita->getTitolo()), 0, 200))
            ->setImporto($riga->getImponibile() ?? '0')
            ->setIva($riga->getIva())
            ->setConto($riga->getConto())
            ->setMetodo($riga->getMetodo())
            ->setFornitore($riga->getFornitore())
            ->setVendita($vendita);
    }

    /** La categoria convenzionale, se esiste in configurazione; mai obbligatoria. */
    private function categoriaDefault(TipoMovimento $tipo, string $nome): ?CategoriaMovimento
    {
        return $this->em->getRepository(CategoriaMovimento::class)->findOneBy(['tipo' => $tipo, 'nome' => $nome]);
    }
}
