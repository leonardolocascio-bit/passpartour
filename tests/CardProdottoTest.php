<?php

namespace App\Tests;

use App\Entity\Conversazione;
use App\Enum\CanaleMessaggio;
use App\Service\Meta\MetaClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Card prodotto WhatsApp: MetaClient::inviaProdotto (interactive product message). */
class CardProdottoTest extends TestCase
{
    public function testInviaProdottoCostruisceIlMessaggioInterattivo(): void
    {
        $catturata = null;
        $http = new MockHttpClient(function (string $metodo, string $url, array $opzioni) use (&$catturata) {
            $catturata = ['metodo' => $metodo, 'url' => $url, 'body' => json_decode($opzioni['body'], true)];

            return new MockResponse('{"messages":[{"id":"wamid.X1"}]}');
        });

        $meta = new MetaClient($http, '', 'token-wa', '12345');
        $esito = $meta->inviaProdotto($this->conversazione(), 'catalogo-test', 'offerta-42', 'Guarda questa!');

        self::assertTrue($esito['ok']);
        self::assertSame('wamid.X1', $esito['id']);
        self::assertStringContainsString('/12345/messages', $catturata['url']);
        self::assertSame('interactive', $catturata['body']['type']);
        self::assertSame('product', $catturata['body']['interactive']['type']);
        self::assertSame('catalogo-test', $catturata['body']['interactive']['action']['catalog_id']);
        self::assertSame('offerta-42', $catturata['body']['interactive']['action']['product_retailer_id']);
        self::assertSame('Guarda questa!', $catturata['body']['interactive']['body']['text']);
        self::assertSame('393511234567', $catturata['body']['to']);
    }

    public function testSenzaTestoNonCeIlBody(): void
    {
        $catturata = null;
        $http = new MockHttpClient(function (string $metodo, string $url, array $opzioni) use (&$catturata) {
            $catturata = json_decode($opzioni['body'], true);

            return new MockResponse('{"messages":[{"id":"wamid.X2"}]}');
        });

        (new MetaClient($http, '', 'token-wa', '12345'))
            ->inviaProdotto($this->conversazione(), 'catalogo-test', 'offerta-7');

        self::assertArrayNotHasKey('body', $catturata['interactive']);
    }

    public function testRifiutaCanaliDiversiDaWhatsApp(): void
    {
        $meta = new MetaClient(new MockHttpClient(), 'token-pagina', 'token-wa', '12345');
        $conv = (new Conversazione())->setCanale(CanaleMessaggio::MESSENGER)->setIdEsterno('psid-1');

        $esito = $meta->inviaProdotto($conv, 'catalogo-test', 'offerta-42');

        self::assertFalse($esito['ok']);
    }

    public function testErroreMetaVieneRiportato(): void
    {
        $http = new MockHttpClient(new MockResponse(
            '{"error":{"message":"Prodotto non trovato nel catalogo"}}',
            ['http_code' => 400],
        ));

        $esito = (new MetaClient($http, '', 'token-wa', '12345'))
            ->inviaProdotto($this->conversazione(), 'catalogo-test', 'offerta-99');

        self::assertFalse($esito['ok']);
        self::assertSame('Prodotto non trovato nel catalogo', $esito['errore']);
    }

    private function conversazione(): Conversazione
    {
        return (new Conversazione())
            ->setCanale(CanaleMessaggio::WHATSAPP)
            ->setIdEsterno('393511234567');
    }
}
