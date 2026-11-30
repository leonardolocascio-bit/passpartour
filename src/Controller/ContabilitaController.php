<?php

namespace App\Controller;

use App\Entity\Canone;
use App\Entity\CategoriaMovimento;
use App\Entity\Conto;
use App\Entity\Fornitore;
use App\Entity\MetodoPagamento;
use App\Entity\Movimento;
use App\Entity\Vendita;
use App\Entity\Utente;
use App\Enum\TipoMovimento;
use App\Service\Contabilita\AnalyticsService;
use App\Service\Contabilita\CashflowService;
use App\Service\Contabilita\Importo;
use App\Service\Contabilita\MeseCashflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Contabilità · prima nota: il giornale dei movimenti (consuntivo del cash
 * flow), i canoni ricorrenti e la configurazione (conti, categorie, metodi).
 * Regola di BILLICON: l'importo registrato è sempre l'IMPONIBILE, il lordo
 * si calcola. Nessun calcolo nei template.
 */
class ContabilitaController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    // ---------------------------------------------------------------- cash flow

    /**
     * Il cash flow dell'agenzia (design BILLICON, Figma 10:480): periodo,
     * quattro numeri (entrate, uscite, margine lordo, IVA stimata), grafico
     * consuntivo vs previsione, ultimi movimenti e scadenzario delle rate
     * attese e dei costi da pagare.
     */
    #[Route('/contabilita/cashflow', name: 'app_contabilita_cashflow')]
    public function cashflow(Request $request, CashflowService $cashflow): Response
    {
        $oggi = new \DateTimeImmutable('today');
        $anno = (int) $oggi->format('Y');
        $periodo = \in_array($request->query->get('periodo'), ['12mesi', 'previsioni'], true) ? (string) $request->query->get('periodo') : 'anno';

        $serie = $cashflow->serieAnnuale($anno, $oggi);
        if ('12mesi' === $periodo) {
            // Gli ultimi dodici mesi: la coda dell'anno scorso e l'anno fino a oggi.
            $tutti = [...$cashflow->serieAnnuale($anno - 1, $oggi), ...$serie];
            $serie = \array_slice($tutti, (int) $oggi->format('n'), 12);
        }

        // I quattro numeri: dai movimenti veri, o dalle previsioni dei mesi a venire.
        if ('previsioni' === $periodo) {
            $entrate = array_sum(array_map(static fn (MeseCashflow $m) => $m->passato || $m->inCorso ? 0.0 : $m->entratePrevisione, $serie));
            $uscite = array_sum(array_map(static fn (MeseCashflow $m) => $m->passato || $m->inCorso ? 0.0 : $m->uscitePrevisione, $serie));
            $ivaNetta = null;
        } else {
            $entrate = array_sum(array_map(static fn (MeseCashflow $m) => $m->haConsuntivo() ? $m->entrateConsuntivo : 0.0, $serie));
            $uscite = array_sum(array_map(static fn (MeseCashflow $m) => $m->haConsuntivo() ? $m->usciteConsuntivo : 0.0, $serie));
            $da = '12mesi' === $periodo ? $oggi->modify('first day of -11 months') : new \DateTimeImmutable($anno . '-01-01');
            $ivaNetta = $cashflow->ivaNetta($da, $oggi);
        }

        $incassiPrevisti = array_values(array_filter($cashflow->incassiPrevisti(), static fn ($p) => $p->data >= $oggi->modify('-7 days')));
        $costiPrevisti = array_values(array_filter($cashflow->costiPrevisti(), static fn ($p) => $p->data >= $oggi->modify('-7 days')));

        return $this->render('contabilita/cashflow.html.twig', [
            'anno' => $anno,
            'periodo' => $periodo,
            'grafico' => MeseCashflow::grafico($serie),
            'entrate' => $entrate,
            'uscite' => $uscite,
            'margine' => $entrate - $uscite,
            'iva_netta' => $ivaNetta,
            'movimenti' => $this->em->getRepository(Movimento::class)->findBy([], ['data' => 'DESC', 'id' => 'DESC'], 7),
            'incassi_previsti' => \array_slice($incassiPrevisti, 0, 8),
            'costi_previsti' => \array_slice($costiPrevisti, 0, 8),
        ]);
    }

    // ---------------------------------------------------------------- analytics

    /** Analytics della contabilità: denaro, imbuto commerciale e ripartizioni. */
    #[Route('/contabilita/analytics', name: 'app_contabilita_analytics')]
    public function analytics(Request $request, AnalyticsService $analytics): Response
    {
        $anno = (int) $request->query->get('anno', date('Y'));
        $agenteId = $request->query->getInt('agente') ?: null;

        return $this->render('contabilita/analytics.html.twig', [
            'dati' => $analytics->calcola($anno, $agenteId),
            'anno' => $anno,
            'anni' => range((int) date('Y'), (int) date('Y') - 4),
            'agente_id' => $agenteId,
            'agenti_filtro' => $this->em->getRepository(Utente::class)->findBy([], ['nome' => 'ASC']),
        ]);
    }

    // ---------------------------------------------------------------- prima nota

    #[Route('/contabilita/prima-nota', name: 'app_contabilita_prima_nota')]
    public function primaNota(Request $request): Response
    {
        $anno = (int) $request->query->get('anno', date('Y'));
        $verso = (string) $request->query->get('tipo', 'tutti'); // tutti|entrate|uscite
        $contoId = $request->query->getInt('conto');
        $categoriaId = $request->query->getInt('categoria');
        $cerca = trim((string) $request->query->get('q', ''));

        $qb = $this->em->getRepository(Movimento::class)->createQueryBuilder('m')
            ->where('m.data >= :da AND m.data <= :a')
            ->setParameter('da', new \DateTimeImmutable($anno . '-01-01'))
            ->setParameter('a', new \DateTimeImmutable($anno . '-12-31'))
            ->orderBy('m.data', 'DESC')->addOrderBy('m.id', 'DESC');

        if ('entrate' === $verso) {
            $qb->andWhere('m.tipo = :t')->setParameter('t', TipoMovimento::INCASSO);
        } elseif ('uscite' === $verso) {
            $qb->andWhere('m.tipo = :t')->setParameter('t', TipoMovimento::PAGAMENTO);
        }
        if ($contoId > 0) {
            $qb->andWhere('m.conto = :c')->setParameter('c', $contoId);
        }
        if ($categoriaId > 0) {
            $qb->andWhere('m.categoria = :cat')->setParameter('cat', $categoriaId);
        }

        /** @var Movimento[] $movimenti */
        $movimenti = $qb->getQuery()->getResult();

        // La ricerca libera su descrizione e controparte passa dal PHP: la
        // controparte può venire dal fornitore o dal cliente della pratica.
        if ('' !== $cerca) {
            $ago = mb_strtolower($cerca);
            $movimenti = array_values(array_filter($movimenti, static fn (Movimento $m): bool => str_contains(mb_strtolower($m->getDescrizione() . ' ' . ($m->controparte() ?? '')), $ago)));
        }

        // Totali sul LORDO (quanto è passato davvero dai conti), come nel design.
        $entrate = $uscite = 0.0;
        foreach ($movimenti as $m) {
            if (TipoMovimento::INCASSO === $m->getTipo()) {
                $entrate += $m->lordo();
            } else {
                $uscite += $m->lordo();
            }
        }

        if ('csv' === $request->query->get('esporta')) {
            return $this->esportaCsv($movimenti, $anno);
        }

        return $this->render('contabilita/prima_nota.html.twig', [
            'movimenti' => $movimenti,
            'anno' => $anno,
            'anni' => $this->anniDisponibili(),
            'verso' => $verso,
            'conto_id' => $contoId,
            'categoria_id' => $categoriaId,
            'cerca' => $cerca,
            'entrate' => $entrate,
            'uscite' => $uscite,
            'saldo' => $entrate - $uscite,
            'conti' => $this->em->getRepository(Conto::class)->findBy([], ['nome' => 'ASC']),
            'categorie' => $this->em->getRepository(CategoriaMovimento::class)->findBy([], ['tipo' => 'ASC', 'ordine' => 'ASC', 'nome' => 'ASC']),
        ]);
    }

    /** @param Movimento[] $movimenti */
    private function esportaCsv(array $movimenti, int $anno): Response
    {
        $righe = ["Data;Tipo;Descrizione;Controparte;Categoria;Conto;Metodo;Imponibile;IVA;Lordo"];
        foreach ($movimenti as $m) {
            $righe[] = implode(';', [
                $m->getData()?->format('d/m/Y'),
                $m->getTipo()->label(),
                str_replace(';', ',', (string) $m->getDescrizione()),
                str_replace(';', ',', (string) $m->controparte()),
                str_replace(';', ',', (string) $m->getCategoria()?->getNome()),
                str_replace(';', ',', (string) $m->getConto()?->getNome()),
                str_replace(';', ',', (string) $m->getMetodo()?->getNome()),
                number_format((float) $m->getImporto(), 2, ',', ''),
                number_format($m->importoIva(), 2, ',', ''),
                number_format($m->lordo() * $m->getTipo()->segno(), 2, ',', ''),
            ]);
        }

        return new Response(implode("\n", $righe), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="prima-nota-' . $anno . '.csv"',
        ]);
    }

    /** @return int[] gli anni con movimenti, sempre con l'anno corrente in testa */
    private function anniDisponibili(): array
    {
        $estremi = $this->em->getRepository(Movimento::class)->createQueryBuilder('m')
            ->select('MIN(m.data) AS prima', 'MAX(m.data) AS ultima')
            ->getQuery()->getSingleResult();
        $corrente = (int) date('Y');
        $da = null !== $estremi['prima'] ? (int) (new \DateTimeImmutable($estremi['prima']))->format('Y') : $corrente;
        $a = null !== $estremi['ultima'] ? (int) (new \DateTimeImmutable($estremi['ultima']))->format('Y') : $corrente;

        return range(max($a, $corrente), min($da, $corrente));
    }

    // ---------------------------------------------------------------- movimenti

    #[Route('/contabilita/movimenti/nuovo', name: 'app_contabilita_movimento_nuovo')]
    public function movimentoNuovo(Request $request): Response
    {
        return $this->movimentoForm(new Movimento(), $request, true);
    }

    #[Route('/contabilita/movimenti/{id}', name: 'app_contabilita_movimento', requirements: ['id' => '\d+'])]
    public function movimentoModifica(Movimento $movimento, Request $request): Response
    {
        return $this->movimentoForm($movimento, $request, false);
    }

    private function movimentoForm(Movimento $movimento, Request $request, bool $isNuovo): Response
    {
        $errori = [];
        if ($request->isMethod('POST') && $this->isCsrfTokenValid('movimento_salva', (string) $request->request->get('_token'))) {
            $movimento->setTipo(TipoMovimento::tryFrom((string) $request->request->get('tipo')) ?? TipoMovimento::PAGAMENTO);
            $movimento->setDescrizione(mb_substr(trim((string) $request->request->get('descrizione')), 0, 200));

            $data = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->request->get('data')) ?: null;
            $movimento->setData($data);

            $importo = Importo::daTesto((string) $request->request->get('importo'));
            $movimento->setImporto($importo ?? '0');
            $iva = (string) $request->request->get('iva', '22');
            $movimento->setIva(is_numeric($iva) && (float) $iva >= 0 && (float) $iva <= 99 ? $iva : '22');

            $movimento->setConto($this->trova(Conto::class, $request->request->getInt('conto')));
            $movimento->setCategoria($this->trova(CategoriaMovimento::class, $request->request->getInt('categoria')));
            $movimento->setMetodo($this->trova(MetodoPagamento::class, $request->request->getInt('metodo')));
            $movimento->setFornitore($this->trova(Fornitore::class, $request->request->getInt('fornitore')));
            $movimento->setVendita($this->trova(Vendita::class, $request->request->getInt('vendita')));

            if ('' === (string) $movimento->getDescrizione()) {
                $errori[] = 'La descrizione è obbligatoria.';
            }
            if (null === $movimento->getData()) {
                $errori[] = 'Scegli la data.';
            }
            if (null === $importo || (float) $importo <= 0) {
                $errori[] = "L'importo deve essere maggiore di zero.";
            }

            if ([] === $errori) {
                if ($isNuovo) {
                    $this->em->persist($movimento);
                }
                $this->em->flush();
                $this->addFlash('success', 'Movimento registrato.');

                return $this->redirectToRoute('app_contabilita_prima_nota', ['anno' => $movimento->getData()?->format('Y')]);
            }
        }

        return $this->render('contabilita/movimento.html.twig', [
            'movimento' => $movimento,
            'is_nuovo' => $isNuovo,
            'errori' => $errori,
            'conti' => $this->em->getRepository(Conto::class)->findBy([], ['nome' => 'ASC']),
            'categorie' => $this->em->getRepository(CategoriaMovimento::class)->findBy([], ['ordine' => 'ASC', 'nome' => 'ASC']),
            'metodi' => $this->em->getRepository(MetodoPagamento::class)->findBy([], ['nome' => 'ASC']),
            'fornitori' => $this->em->getRepository(Fornitore::class)->findBy([], ['ragioneSociale' => 'ASC']),
            'vendite' => $this->em->getRepository(Vendita::class)->findBy([], ['createdAt' => 'DESC']),
        ]);
    }

    #[Route('/contabilita/movimenti/{id}/elimina', name: 'app_contabilita_movimento_elimina', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function movimentoElimina(Movimento $movimento, Request $request): RedirectResponse
    {
        if ($this->isCsrfTokenValid('movimento_elimina_' . $movimento->getId(), (string) $request->request->get('_token'))) {
            $anno = $movimento->getData()?->format('Y');
            $this->em->remove($movimento);
            $this->em->flush();
            $this->addFlash('success', 'Movimento eliminato.');

            return $this->redirectToRoute('app_contabilita_prima_nota', ['anno' => $anno]);
        }

        return $this->redirectToRoute('app_contabilita_prima_nota');
    }

    // ---------------------------------------------------------------- canoni

    #[Route('/contabilita/canoni', name: 'app_contabilita_canoni')]
    public function canoni(): Response
    {
        return $this->render('contabilita/canoni.html.twig', [
            'canoni' => $this->em->getRepository(Canone::class)->findBy([], ['tipo' => 'ASC', 'descrizione' => 'ASC']),
        ]);
    }

    #[Route('/contabilita/canoni/nuovo', name: 'app_contabilita_canone_nuovo')]
    public function canoneNuovo(Request $request): Response
    {
        return $this->canoneForm(new Canone(), $request, true);
    }

    #[Route('/contabilita/canoni/{id}', name: 'app_contabilita_canone', requirements: ['id' => '\d+'])]
    public function canoneModifica(Canone $canone, Request $request): Response
    {
        return $this->canoneForm($canone, $request, false);
    }

    private function canoneForm(Canone $canone, Request $request, bool $isNuovo): Response
    {
        $errori = [];
        if ($request->isMethod('POST') && $this->isCsrfTokenValid('canone_salva', (string) $request->request->get('_token'))) {
            $canone->setTipo(TipoMovimento::tryFrom((string) $request->request->get('tipo')) ?? TipoMovimento::PAGAMENTO);
            $canone->setDescrizione(mb_substr(trim((string) $request->request->get('descrizione')), 0, 180));
            $canone->setDataInizio(\DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->request->get('data_inizio')) ?: null);
            $canone->setDataFine(\DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->request->get('data_fine')) ?: null);
            $canone->setImporto(Importo::daTesto((string) $request->request->get('importo')) ?? '0');
            $canone->setConIva($request->request->getBoolean('con_iva'));
            $iva = (string) $request->request->get('iva', '22');
            $canone->setIva(is_numeric($iva) && (float) $iva >= 0 && (float) $iva <= 99 ? $iva : '22');
            $canone->setCategoria($this->trova(CategoriaMovimento::class, $request->request->getInt('categoria')));
            $canone->setConto($this->trova(Conto::class, $request->request->getInt('conto')));
            $canone->setMetodo($this->trova(MetodoPagamento::class, $request->request->getInt('metodo')));

            if ('' === (string) $canone->getDescrizione()) {
                $errori[] = 'La descrizione è obbligatoria.';
            }
            if (null === $canone->getDataInizio()) {
                $errori[] = 'La data di inizio è obbligatoria.';
            }
            if (null !== $canone->getDataFine() && null !== $canone->getDataInizio() && $canone->getDataFine() < $canone->getDataInizio()) {
                $errori[] = 'La data di fine non può precedere quella di inizio.';
            }
            if ((float) $canone->getImporto() <= 0) {
                $errori[] = "L'importo mensile deve essere maggiore di zero.";
            }

            if ([] === $errori) {
                if ($isNuovo) {
                    $this->em->persist($canone);
                }
                $this->em->flush();
                $this->addFlash('success', 'Canone salvato.');

                return $this->redirectToRoute('app_contabilita_canoni');
            }
        }

        return $this->render('contabilita/canone.html.twig', [
            'canone' => $canone,
            'is_nuovo' => $isNuovo,
            'errori' => $errori,
            'conti' => $this->em->getRepository(Conto::class)->findBy([], ['nome' => 'ASC']),
            'categorie' => $this->em->getRepository(CategoriaMovimento::class)->findBy([], ['ordine' => 'ASC', 'nome' => 'ASC']),
            'metodi' => $this->em->getRepository(MetodoPagamento::class)->findBy([], ['nome' => 'ASC']),
        ]);
    }

    #[Route('/contabilita/canoni/{id}/elimina', name: 'app_contabilita_canone_elimina', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function canoneElimina(Canone $canone, Request $request): RedirectResponse
    {
        if ($this->isCsrfTokenValid('canone_elimina_' . $canone->getId(), (string) $request->request->get('_token'))) {
            $this->em->remove($canone);
            $this->em->flush();
            $this->addFlash('success', 'Canone eliminato.');
        }

        return $this->redirectToRoute('app_contabilita_canoni');
    }

    // ---------------------------------------------------------------- configurazione

    #[Route('/contabilita/configurazione', name: 'app_contabilita_configurazione')]
    public function configurazione(): Response
    {
        return $this->render('contabilita/configurazione.html.twig', [
            'conti' => $this->em->getRepository(Conto::class)->findBy([], ['nome' => 'ASC']),
            'categorie' => $this->em->getRepository(CategoriaMovimento::class)->findBy([], ['tipo' => 'ASC', 'ordine' => 'ASC', 'nome' => 'ASC']),
            'metodi' => $this->em->getRepository(MetodoPagamento::class)->findBy([], ['nome' => 'ASC']),
        ]);
    }

    #[Route('/contabilita/configurazione/conto', name: 'app_contabilita_conto_aggiungi', methods: ['POST'])]
    public function contoAggiungi(Request $request): RedirectResponse
    {
        $nome = mb_substr(trim((string) $request->request->get('nome')), 0, 120);
        if ($this->isCsrfTokenValid('conto_aggiungi', (string) $request->request->get('_token')) && '' !== $nome) {
            $conto = (new Conto())->setNome($nome)->setIban((string) $request->request->get('iban'));
            $saldo = Importo::daTesto((string) $request->request->get('saldo_iniziale'));
            $al = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->request->get('saldo_al')) ?: null;
            $conto->setSaldoIniziale($saldo, $al);
            $this->em->persist($conto);
            $this->em->flush();
            $this->addFlash('success', 'Conto aggiunto.');
        }

        return $this->redirectToRoute('app_contabilita_configurazione');
    }

    #[Route('/contabilita/configurazione/conto/{id}/elimina', name: 'app_contabilita_conto_elimina', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function contoElimina(Conto $conto, Request $request): RedirectResponse
    {
        if ($this->isCsrfTokenValid('conto_elimina_' . $conto->getId(), (string) $request->request->get('_token'))) {
            $this->em->remove($conto);
            $this->em->flush();
            $this->addFlash('success', 'Conto rimosso (i movimenti restano, senza conto).');
        }

        return $this->redirectToRoute('app_contabilita_configurazione');
    }

    #[Route('/contabilita/configurazione/categoria', name: 'app_contabilita_categoria_aggiungi', methods: ['POST'])]
    public function categoriaAggiungi(Request $request): RedirectResponse
    {
        $nome = mb_substr(trim((string) $request->request->get('nome')), 0, 120);
        $tipo = TipoMovimento::tryFrom((string) $request->request->get('tipo'));
        if ($this->isCsrfTokenValid('categoria_aggiungi', (string) $request->request->get('_token')) && '' !== $nome && null !== $tipo) {
            $esiste = $this->em->getRepository(CategoriaMovimento::class)->createQueryBuilder('c')
                ->where('c.tipo = :t AND LOWER(c.nome) = :n')
                ->setParameter('t', $tipo)->setParameter('n', mb_strtolower($nome))
                ->setMaxResults(1)->getQuery()->getOneOrNullResult();
            if (null === $esiste) {
                $this->em->persist(new CategoriaMovimento($tipo, $nome));
                $this->em->flush();
                $this->addFlash('success', 'Categoria aggiunta.');
            }
        }

        return $this->redirectToRoute('app_contabilita_configurazione');
    }

    #[Route('/contabilita/configurazione/categoria/{id}/elimina', name: 'app_contabilita_categoria_elimina', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function categoriaElimina(CategoriaMovimento $categoria, Request $request): RedirectResponse
    {
        if ($this->isCsrfTokenValid('categoria_elimina_' . $categoria->getId(), (string) $request->request->get('_token'))) {
            $this->em->remove($categoria);
            $this->em->flush();
            $this->addFlash('success', 'Categoria rimossa.');
        }

        return $this->redirectToRoute('app_contabilita_configurazione');
    }

    #[Route('/contabilita/configurazione/metodo', name: 'app_contabilita_metodo_aggiungi', methods: ['POST'])]
    public function metodoAggiungi(Request $request): RedirectResponse
    {
        $nome = mb_substr(trim((string) $request->request->get('nome')), 0, 120);
        if ($this->isCsrfTokenValid('metodo_aggiungi', (string) $request->request->get('_token')) && '' !== $nome) {
            $esiste = $this->em->getRepository(MetodoPagamento::class)->createQueryBuilder('m')
                ->where('LOWER(m.nome) = :n')->setParameter('n', mb_strtolower($nome))
                ->setMaxResults(1)->getQuery()->getOneOrNullResult();
            if (null === $esiste) {
                $this->em->persist(new MetodoPagamento($nome));
                $this->em->flush();
                $this->addFlash('success', 'Metodo aggiunto.');
            }
        }

        return $this->redirectToRoute('app_contabilita_configurazione');
    }

    #[Route('/contabilita/configurazione/metodo/{id}/elimina', name: 'app_contabilita_metodo_elimina', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function metodoElimina(MetodoPagamento $metodo, Request $request): RedirectResponse
    {
        if ($this->isCsrfTokenValid('metodo_elimina_' . $metodo->getId(), (string) $request->request->get('_token'))) {
            $this->em->remove($metodo);
            $this->em->flush();
            $this->addFlash('success', 'Metodo rimosso.');
        }

        return $this->redirectToRoute('app_contabilita_configurazione');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T|null
     */
    private function trova(string $classe, int $id): ?object
    {
        return $id > 0 ? $this->em->getRepository($classe)->find($id) : null;
    }
}
