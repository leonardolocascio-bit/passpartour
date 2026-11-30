<?php

namespace App\Service\Contabilita;

use App\Entity\Fattura;
use App\Entity\PagamentoVendita;
use App\Entity\ProfiloAgenzia;
use App\Entity\RigaFattura;
use App\Entity\Vendita;
use App\Enum\StatoFattura;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Porta le rate di una pratica in fatturazione e numera le fatture (da
 * BILLICON, semplificato al mono-agenzia). Due tempi, come il lavoro reale:
 * dalla scheda vendita la pratica parte «da emettere» (nessun numero, nessun
 * obbligo fiscale); solo all'emissione la fattura prende il progressivo, così
 * una pratica annullata non lascia buchi nella numerazione.
 *
 * Idempotente: ogni rata resta agganciata alla sua fattura e non si fattura
 * due volte.
 */
class GeneratoreFatture
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Manda in fatturazione le rate non ancora fatturate della pratica, in un
     * documento unico intestato al cliente della vendita.
     */
    public function daVendita(Vendita $vendita, ?\DateTimeImmutable $oggi = null): ?Fattura
    {
        $oggi ??= new \DateTimeImmutable('today');
        $cliente = $vendita->getCliente();
        if (null === $cliente) {
            return null; // senza cliente non si sa a chi intestare il documento
        }

        $righe = $this->daFatturare($vendita);
        if ([] === $righe) {
            return null;
        }

        [$aliquota, $natura] = $this->regimeRighe();

        $fattura = (new Fattura())
            ->setCliente($cliente)
            ->setVendita($vendita)
            ->setData($oggi)
            ->setAnno((int) $oggi->format('Y'))
            ->setStato(StatoFattura::DA_EMETTERE);
        $this->em->persist($fattura);

        foreach ($righe as $rata) {
            $riga = (new RigaFattura())
                ->setDescrizione(mb_substr(trim(($rata->getDescrizione() ?: 'Quota viaggio') . ' — ' . $vendita->getTitolo()), 0, 255))
                ->setQuantita('1.00')
                ->setPrezzoUnitario($rata->getImporto() ?? '0.00')
                ->setAliquotaIva($aliquota)
                ->setNatura($natura);
            $fattura->addRiga($riga);
            $this->em->persist($riga);

            // La rata resta agganciata: non la si fattura una seconda volta.
            $rata->setFattura($fattura);
        }

        $fattura->ricalcolaTotali();

        return $fattura;
    }

    /**
     * Le rate della pratica ancora da mandare in fatturazione.
     *
     * @return list<PagamentoVendita>
     */
    public function daFatturare(Vendita $vendita): array
    {
        $out = [];
        foreach ($vendita->getRighePagamento() as $rata) {
            if (!$rata->eFatturato() && (float) $rata->getImporto() > 0) {
                $out[] = $rata;
            }
        }

        return $out;
    }

    /**
     * Emette un documento: gli assegna il progressivo dell'anno, la data di
     * oggi e lo porta in stato EMESSA. Si numera una volta sola.
     */
    public function emetti(Fattura $fattura, ?\DateTimeImmutable $oggi = null): void
    {
        if (!$fattura->getStato()->modificabile()) {
            return;
        }

        $oggi ??= new \DateTimeImmutable('today');
        $anno = (int) $oggi->format('Y');
        $fattura->setAnno($anno)
            ->numeraCon($this->prossimoNumero($anno))
            ->setData($oggi)
            ->setStato(StatoFattura::EMESSA)
            ->ricalcolaTotali();
    }

    /** Progressivo successivo dell'anno: MAX + 1. */
    public function prossimoNumero(int $anno): int
    {
        $max = $this->em->createQueryBuilder()
            ->select('MAX(f.progressivo)')
            ->from(Fattura::class, 'f')
            ->where('f.anno = :anno')
            ->setParameter('anno', $anno)
            ->getQuery()->getSingleScalarResult();

        return (int) $max + 1;
    }

    /**
     * L'aliquota e la natura di default delle righe, dal regime scelto in
     * Impostazioni: 74-ter = 0% con natura N5, intermediazione = 22%.
     *
     * @return array{string, ?string}
     */
    public function regimeRighe(): array
    {
        $profilo = $this->em->getRepository(ProfiloAgenzia::class)->findOneBy([]);

        return '74ter' === ($profilo?->getRegimeFatturazione() ?? '74ter')
            ? ['0.00', 'N5']
            : ['22.00', null];
    }
}
