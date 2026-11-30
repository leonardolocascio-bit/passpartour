<?php

namespace App\Tests;

use App\Entity\Canone;
use App\Entity\CategoriaMovimento;
use App\Entity\Conto;
use App\Entity\Movimento;
use App\Entity\Utente;
use App\Enum\TipoMovimento;
use App\Service\Contabilita\AliquoteIva;
use App\Service\Contabilita\Importo;
use App\Service\Contabilita\Iva;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ContabilitaTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $master = $this->em->getRepository(Utente::class)->findOneBy(['email' => 'master@passpartour.local']);
        $this->client->loginUser($master);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testCalcoliIvaEImporti(): void
    {
        self::assertSame(122.0, Iva::lordo(100.0, 22.0));
        self::assertSame(22.0, Iva::imposta(100.0, 22.0));
        self::assertSame('0', AliquoteIva::aliquota('N5'));
        self::assertSame('N5', AliquoteIva::natura('N5'));
        self::assertNull(AliquoteIva::natura('22'));

        self::assertSame('1250.50', Importo::daTesto('1.250,50'));
        self::assertSame('1250.00', Importo::daTesto('1.250'));
        self::assertSame('1250.50', Importo::daTesto('1250.50'));
        self::assertNull(Importo::daTesto('abc'));
        self::assertSame('1.250,50', Importo::inTesto('1250.50'));
    }

    public function testCanoneFinestraEImportoLordo(): void
    {
        $canone = (new Canone())
            ->setDescrizione('Affitto')->setImporto('1000.00')->setConIva(true)->setIva('22')
            ->setDataInizio(new \DateTimeImmutable('2026-03-01'))
            ->setDataFine(new \DateTimeImmutable('2026-06-30'));

        self::assertSame(1220.0, $canone->totale());
        self::assertFalse($canone->attivoNelPeriodo(new \DateTimeImmutable('2026-02-01'), new \DateTimeImmutable('2026-02-28')));
        self::assertTrue($canone->attivoNelPeriodo(new \DateTimeImmutable('2026-03-01'), new \DateTimeImmutable('2026-03-31')));
        self::assertTrue($canone->attivoNelPeriodo(new \DateTimeImmutable('2026-06-01'), new \DateTimeImmutable('2026-06-30')));
        self::assertFalse($canone->attivoNelPeriodo(new \DateTimeImmutable('2026-07-01'), new \DateTimeImmutable('2026-07-31')));

        $senzaIva = (new Canone())->setDescrizione('Affitto privato')->setImporto('1000.00')->setConIva(false);
        self::assertSame(1000.0, $senzaIva->totale());
    }

    public function testPrimaNotaMostraMovimentiETotali(): void
    {
        $crawler = $this->client->request('GET', '/contabilita/prima-nota');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Movimenti', $this->client->getResponse()->getContent());

        // Le fixtures hanno movimenti nell'anno corrente
        $movimenti = $this->em->getRepository(Movimento::class)->findAll();
        self::assertNotEmpty($movimenti, 'Le fixtures devono creare movimenti demo');

        // Filtro entrate: non deve mostrare le uscite demo
        $this->client->request('GET', '/contabilita/prima-nota?tipo=entrate');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Campagne Meta', $this->client->getResponse()->getContent());

        // Export CSV
        $this->client->request('GET', '/contabilita/prima-nota?esporta=csv');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('text/csv', (string) $this->client->getResponse()->headers->get('Content-Type'));
    }

    public function testRegistrazioneMovimentoDaForm(): void
    {
        $conto = $this->em->getRepository(Conto::class)->findOneBy([]);
        $categoria = $this->em->getRepository(CategoriaMovimento::class)->findOneBy(['tipo' => TipoMovimento::PAGAMENTO]);

        $crawler = $this->client->request('GET', '/contabilita/movimenti/nuovo');
        self::assertResponseIsSuccessful();
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/contabilita/movimenti/nuovo', [
            '_token' => $token,
            'tipo' => 'pagamento',
            'descrizione' => 'Commercialista · novembre',
            'data' => (new \DateTimeImmutable())->format('Y-m-d'),
            'importo' => '500,00',
            'iva' => '22',
            'conto' => (string) $conto->getId(),
            'categoria' => (string) $categoria->getId(),
        ]);
        self::assertResponseRedirects();

        $this->em->clear();
        $movimento = $this->em->getRepository(Movimento::class)->findOneBy(['descrizione' => 'Commercialista · novembre']);
        self::assertNotNull($movimento);
        self::assertSame('500.00', $movimento->getImporto());
        self::assertSame(TipoMovimento::PAGAMENTO, $movimento->getTipo());
        self::assertSame(610.0, $movimento->lordo());
        self::assertNotNull($movimento->getConto());
    }

    public function testIncassoVenditaSincronizzaPrimaNota(): void
    {
        $vendita = $this->em->getRepository(\App\Entity\Vendita::class)->findOneBy(['titolo' => 'Crociera Mediterraneo · Agosto 2026']);
        self::assertNotNull($vendita);
        $id = $vendita->getId();
        $movimentiPrima = \count($this->em->getRepository(Movimento::class)->findBy(['vendita' => $vendita]));

        // spunta «incassato» sul saldo → nasce il movimento di prima nota
        $righe = $vendita->getPagamenti();
        $righe[1]['incassato'] = true;
        $costi = $vendita->getCosti();
        $crawler = $this->client->request('GET', '/vendite/' . $id);
        $token = $crawler->filter('#form-vendita input[name="_token"]')->attr('value');
        $posta = fn (array $righe, array $costi) => $this->client->request('POST', '/vendite/' . $id . '/salva', [
            '_token' => $token,
            'stato' => 'in_lavorazione',
            'importo_totale' => '3200.00',
            'pagamenti_json' => json_encode($righe),
            'costi_json' => json_encode($costi),
        ]);
        $posta($righe, $costi);
        self::assertResponseRedirects();

        $this->em->clear();
        $vendita = $this->em->getRepository(\App\Entity\Vendita::class)->find($id);
        $movimentiDopo = $this->em->getRepository(Movimento::class)->findBy(['vendita' => $vendita]);
        self::assertCount($movimentiPrima + 1, $movimentiDopo, 'La rata incassata genera UN movimento');
        $saldoRiga = $vendita->getRighePagamento()->filter(fn ($r) => $r->getDescrizione() === 'Saldo')->first();
        self::assertNotNull($saldoRiga->getMovimento(), 'La riga incassata è agganciata al suo movimento');
        self::assertSame(TipoMovimento::INCASSO, $saldoRiga->getMovimento()->getTipo());
        self::assertSame('2400.00', $saldoRiga->getMovimento()->getImporto());

        // risalvare identico non duplica (idempotente)
        $crawler = $this->client->request('GET', '/vendite/' . $id);
        $token = $crawler->filter('#form-vendita input[name="_token"]')->attr('value');
        $posta($vendita->getPagamenti(), $vendita->getCosti());
        $this->em->clear();
        $vendita = $this->em->getRepository(\App\Entity\Vendita::class)->find($id);
        self::assertCount($movimentiPrima + 1, $this->em->getRepository(Movimento::class)->findBy(['vendita' => $vendita]));

        // togliere la spunta rimuove il movimento
        $righe = $vendita->getPagamenti();
        $righe[1]['incassato'] = false;
        $crawler = $this->client->request('GET', '/vendite/' . $id);
        $token = $crawler->filter('#form-vendita input[name="_token"]')->attr('value');
        $posta($righe, $vendita->getCosti());
        $this->em->clear();
        $vendita = $this->em->getRepository(\App\Entity\Vendita::class)->find($id);
        self::assertCount($movimentiPrima, $this->em->getRepository(Movimento::class)->findBy(['vendita' => $vendita]));
    }

    public function testSerieCashflow(): void
    {
        $cashflow = static::getContainer()->get(\App\Service\Contabilita\CashflowService::class);
        $oggi = new \DateTimeImmutable('today');
        $anno = (int) $oggi->format('Y');
        $serie = $cashflow->serieAnnuale($anno, $oggi);

        self::assertCount(12, $serie);
        $meseCorrente = (int) $oggi->format('n');
        self::assertTrue($serie[$meseCorrente - 1]->inCorso);
        if ($meseCorrente > 1) {
            self::assertTrue($serie[$meseCorrente - 2]->passato);
        }

        // Le fixtures hanno movimenti nell'anno corrente → consuntivo presente
        $entrateTotali = array_sum(array_map(fn ($m) => $m->entrateConsuntivo, $serie));
        self::assertGreaterThan(0, $entrateTotali);

        // Il canone «Affitto ufficio» (950 + IVA) pesa sulle uscite previste di ogni mese
        $dicembre = $serie[11];
        self::assertGreaterThanOrEqual(950 * 1.22, $dicembre->uscitePrevisione);

        // Gli incassi previsti NON comprendono le rate già incassate
        foreach ($cashflow->incassiPrevisti() as $p) {
            self::assertStringNotContainsString('Acconto 25%', $p->voce);
        }
        // La rata «Saldo» della pratica demo è attesa
        $voci = array_map(fn ($p) => $p->voce, $cashflow->incassiPrevisti());
        self::assertNotEmpty(array_filter($voci, fn ($v) => str_contains($v, 'Saldo')));

        // Il formato del grafico ha tutte le chiavi che lo script si aspetta
        $grafico = \App\Service\Contabilita\MeseCashflow::grafico($serie);
        foreach (['labels', 'inCorso', 'entrateConsuntivo', 'usciteConsuntivo', 'entratePrevisione', 'uscitePrevisione', 'margineConsuntivo', 'marginePrevisione'] as $chiave) {
            self::assertArrayHasKey($chiave, $grafico);
            self::assertCount(12, $grafico[$chiave]);
        }
    }

    public function testAnalyticsCoerentiConLeFixtures(): void
    {
        $analytics = static::getContainer()->get(\App\Service\Contabilita\AnalyticsService::class);
        $anno = (int) date('Y');
        $dati = $analytics->calcola($anno);

        // La pratica demo (3200 di fatturato, 800 incassati) sta nel perimetro
        self::assertGreaterThanOrEqual(1, $dati['kpi']['pratiche']);
        self::assertGreaterThanOrEqual(3200.0, $dati['kpi']['fatturato']);
        self::assertGreaterThanOrEqual(800.0, $dati['kpi']['incassato']);
        self::assertSame(round($dati['kpi']['fatturato'] - $dati['kpi']['incassato'], 2), $dati['kpi']['da_incassare']);

        // Il cumulato dell'ultimo mese coincide con la somma dei mesi
        self::assertEqualsWithDelta(array_sum($dati['mesi']['incassato']), end($dati['mesi']['cumulato']), 0.01);

        // L'imbuto conta i lead e le vendite dell'anno
        self::assertGreaterThan(0, $dati['imbuto']['lead']);
        self::assertSame($dati['kpi']['pratiche'], $dati['imbuto']['vendite']);

        // Ripartizioni: la somma dei fatturati per agente torna col KPI
        $fatturatoAgenti = array_sum(array_column($dati['agenti'], 'fatturato'));
        self::assertEqualsWithDelta($dati['kpi']['fatturato'], $fatturatoAgenti, 0.01);

        // Il bilancino legge il giornale (le fixtures hanno entrate e uscite)
        self::assertNotEmpty($dati['categorie']['entrate']);
        self::assertNotEmpty($dati['categorie']['uscite']);

        // Il filtro per agente restringe il perimetro
        $giulia = $this->em->getRepository(Utente::class)->findOneBy(['email' => 'giulia@passpartour.local']);
        $filtrati = $analytics->calcola($anno, $giulia->getId());
        self::assertLessThanOrEqual($dati['kpi']['pratiche'], $filtrati['kpi']['pratiche']);
    }

    public function testImportoNonValidoRestaSulForm(): void
    {
        $crawler = $this->client->request('GET', '/contabilita/movimenti/nuovo');
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/contabilita/movimenti/nuovo', [
            '_token' => $token,
            'tipo' => 'incasso',
            'descrizione' => 'Senza importo',
            'data' => '2026-05-10',
            'importo' => 'boh',
        ]);
        self::assertResponseIsSuccessful(); // niente redirect: il form mostra l'errore
        self::assertStringContainsString('importo deve essere maggiore di zero.', $this->client->getResponse()->getContent());
        self::assertNull($this->em->getRepository(Movimento::class)->findOneBy(['descrizione' => 'Senza importo']));
    }
}
