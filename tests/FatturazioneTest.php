<?php

namespace App\Tests;

use App\Entity\Fattura;
use App\Entity\FatturaRicevuta;
use App\Entity\Movimento;
use App\Entity\Utente;
use App\Entity\Vendita;
use App\Enum\StatoFattura;
use App\Service\Contabilita\GeneratoreFatture;
use App\Service\Contabilita\Sdi\FatturaPaMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class FatturazioneTest extends WebTestCase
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

    private function venditaDemo(): Vendita
    {
        $vendita = $this->em->getRepository(Vendita::class)->findOneBy(['titolo' => 'Crociera Mediterraneo · Agosto 2026']);
        self::assertNotNull($vendita);

        return $vendita;
    }

    public function testInvioAFatturazioneDallaVendita(): void
    {
        $vendita = $this->venditaDemo();
        $id = $vendita->getId();
        $movimentiPrima = \count($this->em->getRepository(Movimento::class)->findAll());

        $crawler = $this->client->request('GET', '/vendite/' . $id);
        $this->client->submit($crawler->filter('form[action$="/fattura"]')->form());
        self::assertResponseRedirects();

        $this->em->clear();
        $vendita = $this->em->getRepository(Vendita::class)->find($id);
        $fattura = $this->em->getRepository(Fattura::class)->findOneBy(['vendita' => $vendita]);
        self::assertNotNull($fattura, 'La pratica genera una fattura');
        self::assertSame(StatoFattura::DA_EMETTERE, $fattura->getStato());
        self::assertNull($fattura->getNumero(), 'Una fattura da emettere non brucia un numero');
        self::assertCount(2, $fattura->getRighe(), 'Una riga per rata del piano pagamenti');
        self::assertSame('3200.00', $fattura->getTotale(), 'Regime 74-ter: IVA 0, totale = somma rate');
        self::assertSame('N5', $fattura->getRighe()->first()->getNatura());
        foreach ($vendita->getRighePagamento() as $rata) {
            self::assertTrue($rata->eFatturato(), 'Ogni rata resta agganciata alla fattura');
        }

        // Il giro non tocca la prima nota
        self::assertCount($movimentiPrima, $this->em->getRepository(Movimento::class)->findAll());

        // Secondo invio: niente da fatturare, nessun duplicato
        $crawler = $this->client->request('GET', '/vendite/' . $id);
        $this->client->submit($crawler->filter('form[action$="/fattura"]')->form());
        $this->em->clear();
        self::assertCount(1, $this->em->getRepository(Fattura::class)->findBy(['vendita' => $id]));
    }

    public function testEmissioneENumerazioneProgressiva(): void
    {
        /** @var GeneratoreFatture $generatore */
        $generatore = static::getContainer()->get(GeneratoreFatture::class);
        $oggi = new \DateTimeImmutable('today');
        $anno = (int) $oggi->format('Y');

        $prima = $generatore->daVendita($this->venditaDemo(), $oggi);
        self::assertNotNull($prima);
        $generatore->emetti($prima, $oggi);
        $this->em->flush();

        self::assertSame(StatoFattura::EMESSA, $prima->getStato());
        $primoNumero = $prima->getProgressivo();
        self::assertNotNull($primoNumero);
        self::assertSame((string) $primoNumero, $prima->getNumero());
        self::assertSame($primoNumero + 1, $generatore->prossimoNumero($anno), 'Il progressivo corre per anno');

        // Emettere di nuovo non rinumera
        $generatore->emetti($prima, $oggi);
        self::assertSame($primoNumero, $prima->getProgressivo());
    }

    public function testFatturaPaMapperProduceTracciato(): void
    {
        /** @var GeneratoreFatture $generatore */
        $generatore = static::getContainer()->get(GeneratoreFatture::class);
        $fattura = $generatore->daVendita($this->venditaDemo());
        $generatore->emetti($fattura);
        $this->em->flush();

        /** @var FatturaPaMapper $mapper */
        $mapper = static::getContainer()->get(FatturaPaMapper::class);
        $dati = $mapper->toArray($fattura);

        $trasmissione = $dati['FatturaElettronicaHeader']['DatiTrasmissione'];
        self::assertSame('FPR12', $trasmissione['FormatoTrasmissione']);
        self::assertSame('0000000', $trasmissione['CodiceDestinatario'], 'Senza codice SdI si usa 0000000');
        self::assertSame('Galli Simone', $dati['FatturaElettronicaHeader']['CessionarioCommittente']['DatiAnagrafici']['Anagrafica']['Denominazione']);

        $linee = $dati['FatturaElettronicaBody']['DatiBeniServizi']['DettaglioLinee'];
        self::assertCount(2, $linee);
        self::assertSame('N5', $linee[0]['Natura'], '74-ter: natura N5 sulle linee a IVA zero');

        $riepilogo = $dati['FatturaElettronicaBody']['DatiBeniServizi']['DatiRiepilogo'];
        self::assertSame('N5', $riepilogo[0]['Natura']);
        self::assertSame('3200.00', $riepilogo[0]['ImponibileImporto']);

        $xml = $mapper->toXml($fattura);
        self::assertStringContainsString('<FatturaElettronica versione="FPR12">', $xml);
        self::assertStringContainsString('<Natura>N5</Natura>', $xml);

        // Anche il PDF risponde
        $this->client->request('GET', '/contabilita/fatture/' . $fattura->getId() . '/pdf');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('application/pdf', (string) $this->client->getResponse()->headers->get('Content-Type'));
    }

    public function testRicevutaDedupENessunCostoDoppio(): void
    {
        $movimentiPrima = \count($this->em->getRepository(Movimento::class)->findAll());
        $pagamento = $this->em->getRepository(Movimento::class)->findOneBy(['descrizione' => 'Acconto fornitore crociera']);
        self::assertNotNull($pagamento);

        $crawler = $this->client->request('GET', '/contabilita/fatture?vista=ricevute');
        $token = $crawler->filter('form[action$="/fatture/ricevute"] input[name="_token"]')->attr('value');
        $dati = [
            '_token' => $token,
            'fornitore' => 'Giramondo Tour Operator',
            'piva' => '01234567890',
            'numero' => 'FT-889',
            'data' => (new \DateTimeImmutable())->format('Y-m-d'),
            'imponibile' => '1390,00',
            'aliquota' => '0',
            'movimento' => (string) $pagamento->getId(),
        ];
        $this->client->request('POST', '/contabilita/fatture/ricevute', $dati);
        self::assertResponseRedirects();

        $this->em->clear();
        $ricevuta = $this->em->getRepository(FatturaRicevuta::class)->findOneBy(['numero' => 'FT-889']);
        self::assertNotNull($ricevuta);
        self::assertTrue($ricevuta->eAbbinata());
        // Registrare il documento NON crea un secondo movimento: il costo non raddoppia
        self::assertCount($movimentiPrima, $this->em->getRepository(Movimento::class)->findAll());

        // Stesso fornitore, stesso numero, stesso anno → rifiutata
        $crawler = $this->client->request('GET', '/contabilita/fatture?vista=ricevute');
        $dati['_token'] = $crawler->filter('form[action$="/fatture/ricevute"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/contabilita/fatture/ricevute', $dati);
        $this->em->clear();
        self::assertCount(1, $this->em->getRepository(FatturaRicevuta::class)->findBy(['numero' => 'FT-889']));
    }
}
