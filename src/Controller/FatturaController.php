<?php

namespace App\Controller;

use App\Entity\Cliente;
use App\Entity\Fattura;
use App\Entity\FatturaRicevuta;
use App\Entity\Movimento;
use App\Entity\PagamentoVendita;
use App\Entity\ProfiloAgenzia;
use App\Entity\RigaFattura;
use App\Enum\StatoFattura;
use App\Enum\TipoMovimento;
use App\Service\Contabilita\GeneratoreFatture;
use App\Service\Contabilita\Importo;
use App\Service\Contabilita\Sdi\FatturaPaMapper;
use App\Service\Contabilita\Sdi\InvoiceApiClient;
use App\Service\GeneratorePdf;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Fatturazione (registro interno + PDF, con predisposizione SdI/OpenAPI):
 * attive generate dalle pratiche o scritte a mano, numerate solo
 * all'emissione; passive registrate e abbinate al pagamento in prima nota.
 */
class FatturaController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/contabilita/fatture', name: 'app_contabilita_fatture')]
    public function index(Request $request, InvoiceApiClient $sdi): Response
    {
        $anno = (int) $request->query->get('anno', date('Y'));
        $vista = \in_array($request->query->get('vista'), ['da_emettere', 'bozze', 'emesse', 'ricevute'], true)
            ? (string) $request->query->get('vista') : 'emesse';

        /** @var Fattura[] $tutte */
        $tutte = $this->em->getRepository(Fattura::class)->findBy(['anno' => $anno], ['data' => 'DESC', 'id' => 'DESC']);
        $daEmettere = array_values(array_filter($tutte, static fn (Fattura $f) => StatoFattura::DA_EMETTERE === $f->getStato()));
        $bozze = array_values(array_filter($tutte, static fn (Fattura $f) => StatoFattura::BOZZA === $f->getStato()));
        $emesse = array_values(array_filter($tutte, static fn (Fattura $f) => !$f->getStato()->modificabile()));
        $ricevute = $this->em->getRepository(FatturaRicevuta::class)->findBy(['anno' => $anno], ['data' => 'DESC', 'id' => 'DESC']);

        // Incassato ma non ancora mandato in fatturazione: lavoro arretrato.
        $incassatoDaFatturare = 0.0;
        foreach ($this->em->getRepository(PagamentoVendita::class)->findBy(['fattura' => null, 'incassato' => true]) as $rata) {
            $incassatoDaFatturare += (float) $rata->getImporto();
        }

        return $this->render('contabilita/fatture.html.twig', [
            'anno' => $anno,
            'anni' => $this->anniFatture(),
            'vista' => $vista,
            'da_emettere' => $daEmettere,
            'bozze' => $bozze,
            'emesse' => $emesse,
            'ricevute' => $ricevute,
            'incassato_da_fatturare' => $incassatoDaFatturare,
            'totale_emesse' => array_sum(array_map(static fn (Fattura $f) => (float) $f->getTotale(), $emesse)),
            'ricevute_da_abbinare' => \count(array_filter($ricevute, static fn (FatturaRicevuta $r) => !$r->eAbbinata())),
            'sdi_configurato' => $sdi->isConfigured(),
            'movimenti_uscita' => $this->movimentiUscita(),
            'clienti' => $this->em->getRepository(Cliente::class)->findBy([], ['nome' => 'ASC']),
        ]);
    }

    /** @return int[] */
    private function anniFatture(): array
    {
        $anni = [];
        foreach ($this->em->getRepository(Fattura::class)->findAll() as $f) {
            $anni[$f->getAnno()] = true;
        }
        foreach ($this->em->getRepository(FatturaRicevuta::class)->findAll() as $r) {
            $anni[$r->getAnno()] = true;
        }
        $anni[(int) date('Y')] = true;
        $anni = array_keys($anni);
        rsort($anni);

        return $anni;
    }

    /** @return Movimento[] le uscite a cui si può abbinare una ricevuta */
    private function movimentiUscita(): array
    {
        return $this->em->getRepository(Movimento::class)->findBy(['tipo' => TipoMovimento::PAGAMENTO], ['data' => 'DESC'], 60);
    }

    #[Route('/contabilita/fatture/nuova', name: 'app_contabilita_fattura_nuova', methods: ['POST'])]
    public function nuova(Request $request, GeneratoreFatture $generatore): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('fattura_nuova', (string) $request->request->get('_token'))) {
            return $this->redirectToRoute('app_contabilita_fatture');
        }
        $cliente = $this->em->getRepository(Cliente::class)->find($request->request->getInt('cliente'));
        if (null === $cliente) {
            $this->addFlash('error', 'Scegli il cliente della nuova fattura.');

            return $this->redirectToRoute('app_contabilita_fatture');
        }

        [$aliquota, $natura] = $generatore->regimeRighe();
        $fattura = (new Fattura())->setCliente($cliente)->setStato(StatoFattura::BOZZA);
        $fattura->addRiga((new RigaFattura())->setDescrizione('Servizi turistici')->setAliquotaIva($aliquota)->setNatura($natura));
        $this->em->persist($fattura);
        $this->em->flush();

        return $this->redirectToRoute('app_contabilita_fattura', ['id' => $fattura->getId()]);
    }

    #[Route('/contabilita/fatture/{id}', name: 'app_contabilita_fattura', requirements: ['id' => '\d+'])]
    public function scheda(Fattura $fattura, InvoiceApiClient $sdi): Response
    {
        return $this->render('contabilita/fattura.html.twig', [
            'fattura' => $fattura,
            'profilo' => $this->em->getRepository(ProfiloAgenzia::class)->findOneBy([]),
            'clienti' => $this->em->getRepository(Cliente::class)->findBy([], ['nome' => 'ASC']),
            'sdi_configurato' => $sdi->isConfigured(),
            'rate_collegate' => $this->em->getRepository(PagamentoVendita::class)->findBy(['fattura' => $fattura]),
        ]);
    }

    #[Route('/contabilita/fatture/{id}/salva', name: 'app_contabilita_fattura_salva', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function salva(Fattura $fattura, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('fattura_salva_' . $fattura->getId(), (string) $request->request->get('_token'))
            || !$fattura->getStato()->modificabile()) {
            return $this->redirectToRoute('app_contabilita_fattura', ['id' => $fattura->getId()]);
        }

        $cliente = $this->em->getRepository(Cliente::class)->find($request->request->getInt('cliente'));
        if (null !== $cliente) {
            $fattura->setCliente($cliente);
        }
        $fattura->setNote(trim((string) $request->request->get('note')) ?: null);
        if ($data = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->request->get('data'))) {
            $fattura->setData($data)->setAnno((int) $data->format('Y'));
        }

        $righe = json_decode((string) $request->request->get('righe_json'), true);
        if (\is_array($righe)) {
            $this->sincronizzaRighe($fattura, $righe);
        }
        $fattura->ricalcolaTotali();
        $this->em->flush();
        $this->addFlash('success', 'Fattura salvata.');

        return $this->redirectToRoute('app_contabilita_fattura', ['id' => $fattura->getId()]);
    }

    /** @param array<int, mixed> $righe */
    private function sincronizzaRighe(Fattura $fattura, array $righe): void
    {
        $esistenti = [];
        foreach ($fattura->getRighe() as $riga) {
            $esistenti[$riga->getId()] = $riga;
        }

        $tenute = [];
        foreach ($righe as $r) {
            if (!\is_array($r)) {
                continue;
            }
            $descrizione = mb_substr(trim((string) ($r['descrizione'] ?? '')), 0, 255);
            $prezzo = Importo::daTesto((string) ($r['prezzo'] ?? ''));
            if ('' === $descrizione && null === $prezzo) {
                continue;
            }

            $riga = $esistenti[(int) ($r['id'] ?? 0)] ?? null;
            if (null === $riga) {
                $riga = new RigaFattura();
                $fattura->addRiga($riga);
                $this->em->persist($riga);
            }
            $tenute[] = $riga;

            $quantita = str_replace(',', '.', (string) ($r['quantita'] ?? '1'));
            $iva = str_replace(',', '.', (string) ($r['iva'] ?? '0'));
            $natura = strtoupper(trim((string) ($r['natura'] ?? '')));
            $riga->setDescrizione($descrizione)
                ->setQuantita(is_numeric($quantita) && (float) $quantita > 0 ? number_format((float) $quantita, 2, '.', '') : '1.00')
                ->setPrezzoUnitario($prezzo ?? '0.00')
                ->setAliquotaIva(is_numeric($iva) && (float) $iva >= 0 && (float) $iva <= 99 ? number_format((float) $iva, 2, '.', '') : '0.00')
                ->setNatura(1 === preg_match('/^N[1-7]$/', $natura) ? $natura : null);
        }

        foreach ($esistenti as $riga) {
            if (!\in_array($riga, $tenute, true)) {
                $fattura->removeRiga($riga);
            }
        }
    }

    #[Route('/contabilita/fatture/{id}/emetti', name: 'app_contabilita_fattura_emetti', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function emetti(Fattura $fattura, Request $request, GeneratoreFatture $generatore): RedirectResponse
    {
        if ($this->isCsrfTokenValid('fattura_emetti_' . $fattura->getId(), (string) $request->request->get('_token'))) {
            if ($fattura->getRighe()->isEmpty()) {
                $this->addFlash('error', 'La fattura non ha righe: non c\'è niente da emettere.');
            } else {
                $generatore->emetti($fattura);
                $this->em->flush();
                $this->addFlash('success', sprintf('Fattura emessa: n. %s/%d.', $fattura->getNumero(), $fattura->getAnno()));
            }
        }

        return $this->redirectToRoute('app_contabilita_fattura', ['id' => $fattura->getId()]);
    }

    #[Route('/contabilita/fatture/{id}/elimina', name: 'app_contabilita_fattura_elimina', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function elimina(Fattura $fattura, Request $request): RedirectResponse
    {
        if ($this->isCsrfTokenValid('fattura_elimina_' . $fattura->getId(), (string) $request->request->get('_token'))
            && $fattura->getStato()->modificabile()) {
            // le rate tornano fatturabili
            foreach ($this->em->getRepository(PagamentoVendita::class)->findBy(['fattura' => $fattura]) as $rata) {
                $rata->setFattura(null);
            }
            $this->em->remove($fattura);
            $this->em->flush();
            $this->addFlash('success', 'Fattura eliminata: le rate collegate tornano fatturabili.');
        }

        return $this->redirectToRoute('app_contabilita_fatture');
    }

    #[Route('/contabilita/fatture/{id}/pdf', name: 'app_contabilita_fattura_pdf', requirements: ['id' => '\d+'])]
    public function pdf(Fattura $fattura, GeneratorePdf $generatore): Response
    {
        $logoPath = $this->getParameter('kernel.project_dir') . '/public/images/passpartour-color.png';
        $logo = is_file($logoPath) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath)) : null;

        $html = $this->renderView('contabilita/fattura_pdf.html.twig', [
            'fattura' => $fattura,
            'profilo' => $this->em->getRepository(ProfiloAgenzia::class)->findOneBy([]),
            'logo' => $logo,
        ]);

        return new Response($generatore->daHtml($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="fattura-%s-%d.pdf"', $fattura->getNumero() ?? 'bozza-' . $fattura->getId(), $fattura->getAnno()),
        ]);
    }

    #[Route('/contabilita/fatture/{id}/xml', name: 'app_contabilita_fattura_xml', requirements: ['id' => '\d+'])]
    public function xml(Fattura $fattura, FatturaPaMapper $mapper): Response
    {
        if ($fattura->getStato()->modificabile()) {
            $this->addFlash('error', 'Emetti la fattura prima di generare l\'XML FatturaPA.');

            return $this->redirectToRoute('app_contabilita_fattura', ['id' => $fattura->getId()]);
        }
        if (null === $fattura->getCliente() || !$fattura->getCliente()->eFatturabile()) {
            $this->addFlash('error', 'Completa i dati di fatturazione del cliente (CF/P.IVA e indirizzo) per la FatturaPA.');

            return $this->redirectToRoute('app_contabilita_fattura', ['id' => $fattura->getId()]);
        }

        try {
            $xml = $mapper->toXml($fattura);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_contabilita_fattura', ['id' => $fattura->getId()]);
        }

        return new Response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="IT-fattura-%s-%d.xml"', $fattura->getNumero(), $fattura->getAnno()),
        ]);
    }

    #[Route('/contabilita/fatture/{id}/sdi', name: 'app_contabilita_fattura_sdi', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function inviaSdi(Fattura $fattura, Request $request, InvoiceApiClient $sdi): RedirectResponse
    {
        if ($this->isCsrfTokenValid('fattura_sdi_' . $fattura->getId(), (string) $request->request->get('_token'))
            && $sdi->isConfigured()
            && StatoFattura::EMESSA === $fattura->getStato()
            && null !== $fattura->getCliente() && $fattura->getCliente()->eFatturabile()) {
            $risposta = $sdi->inviaFattura($fattura);
            if ($risposta->successo) {
                $fattura->setIdentificativoSdi($risposta->identificativoSdi)->setStato(StatoFattura::INVIATA);
                $this->em->flush();
                $this->addFlash('success', 'Fattura inviata a SdI. ' . $risposta->messaggio);
            } else {
                $this->addFlash('error', $risposta->messaggio);
            }
        }

        return $this->redirectToRoute('app_contabilita_fattura', ['id' => $fattura->getId()]);
    }

    // ---------------------------------------------------------------- passive

    #[Route('/contabilita/fatture/ricevute', name: 'app_contabilita_ricevuta_registra', methods: ['POST'])]
    public function registraRicevuta(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('ricevuta_registra', (string) $request->request->get('_token'))) {
            return $this->redirectToRoute('app_contabilita_fatture', ['vista' => 'ricevute']);
        }

        $fornitore = mb_substr(trim((string) $request->request->get('fornitore')), 0, 160);
        $numero = mb_substr(trim((string) $request->request->get('numero')), 0, 30);
        $data = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->request->get('data')) ?: null;
        $imponibile = Importo::daTesto((string) $request->request->get('imponibile'));
        if ('' === $fornitore || '' === $numero || null === $data || null === $imponibile) {
            $this->addFlash('error', 'Per registrare una ricevuta servono fornitore, numero, data e imponibile.');

            return $this->redirectToRoute('app_contabilita_fatture', ['vista' => 'ricevute']);
        }

        $ricevuta = (new FatturaRicevuta())
            ->setFornitore($fornitore)
            ->setFornitorePiva(mb_substr(trim((string) $request->request->get('piva')), 0, 16))
            ->setNumero($numero)
            ->setData($data)
            ->setImponibile($imponibile)
            ->setNote(trim((string) $request->request->get('note')) ?: null);
        $iva = str_replace(',', '.', (string) $request->request->get('aliquota', '22'));
        $ricevuta->setAliquotaIva(is_numeric($iva) && (float) $iva >= 0 && (float) $iva <= 99 ? $iva : '22');
        if (($movId = $request->request->getInt('movimento')) > 0) {
            $ricevuta->setMovimento($this->em->getRepository(Movimento::class)->find($movId));
        }

        $duplicata = $this->em->getRepository(FatturaRicevuta::class)->findOneBy([
            'fornitore' => $ricevuta->getFornitore(), 'numero' => $ricevuta->getNumero(), 'anno' => $ricevuta->getAnno(),
        ]);
        if (null !== $duplicata) {
            $this->addFlash('error', 'Questa fattura del fornitore è già registrata (stesso numero e anno).');
        } else {
            $this->em->persist($ricevuta);
            $this->em->flush();
            $this->addFlash('success', 'Fattura ricevuta registrata.');
        }

        return $this->redirectToRoute('app_contabilita_fatture', ['vista' => 'ricevute']);
    }

    #[Route('/contabilita/fatture/ricevute/{id}/abbina', name: 'app_contabilita_ricevuta_abbina', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function abbinaRicevuta(FatturaRicevuta $ricevuta, Request $request): RedirectResponse
    {
        if ($this->isCsrfTokenValid('ricevuta_abbina_' . $ricevuta->getId(), (string) $request->request->get('_token'))) {
            $movId = $request->request->getInt('movimento');
            $ricevuta->setMovimento($movId > 0 ? $this->em->getRepository(Movimento::class)->find($movId) : null);
            $this->em->flush();
            $this->addFlash('success', $ricevuta->eAbbinata() ? 'Ricevuta abbinata al pagamento.' : 'Abbinamento rimosso.');
        }

        return $this->redirectToRoute('app_contabilita_fatture', ['vista' => 'ricevute']);
    }

    #[Route('/contabilita/fatture/ricevute/{id}/elimina', name: 'app_contabilita_ricevuta_elimina', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function eliminaRicevuta(FatturaRicevuta $ricevuta, Request $request): RedirectResponse
    {
        if ($this->isCsrfTokenValid('ricevuta_elimina_' . $ricevuta->getId(), (string) $request->request->get('_token'))) {
            $this->em->remove($ricevuta);
            $this->em->flush();
            $this->addFlash('success', 'Ricevuta eliminata (il movimento di prima nota resta).');
        }

        return $this->redirectToRoute('app_contabilita_fatture', ['vista' => 'ricevute']);
    }
}
