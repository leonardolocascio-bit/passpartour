<?php

namespace App\Tests;

use App\Entity\Conversazione;
use App\Entity\Lead;
use App\Entity\Messaggio;
use App\Entity\Utente;
use App\Enum\CanaleMessaggio;
use App\Enum\DirezioneMessaggio;
use App\Enum\FonteLead;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class InboxMetaTest extends WebTestCase
{
    private const TOKEN = 'passpartour-meta-verify';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    private function postMeta(array $payload, string $token = self::TOKEN): array
    {
        $this->client->request('POST', '/webhook/meta/' . $token, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload));

        return json_decode($this->client->getResponse()->getContent(), true) ?? [];
    }

    private function payloadWhatsapp(string $waId, string $mid, string $testo, string $nome = 'Mario Neri'): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '123456',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'contacts' => [['profile' => ['name' => $nome], 'wa_id' => $waId]],
                        'messages' => [[
                            'from' => $waId,
                            'id' => $mid,
                            'timestamp' => (string) time(),
                            'type' => 'text',
                            'text' => ['body' => $testo],
                        ]],
                    ],
                ]],
            ]],
        ];
    }

    public function testVerificaHandshakeRestituisceChallenge(): void
    {
        $this->client->request('GET', '/webhook/meta/' . self::TOKEN . '?hub.mode=subscribe&hub.verify_token=' . self::TOKEN . '&hub.challenge=42abc');
        self::assertResponseIsSuccessful();
        self::assertSame('42abc', $this->client->getResponse()->getContent());
    }

    public function testVerificaConTokenErratoRestituisce403(): void
    {
        $this->client->request('GET', '/webhook/meta/' . self::TOKEN . '?hub.mode=subscribe&hub.verify_token=sbagliato&hub.challenge=42abc');
        self::assertResponseStatusCodeSame(403);
    }

    public function testPostConTokenUrlErratoRestituisce403(): void
    {
        $this->postMeta($this->payloadWhatsapp('393330000001', 'wamid.T1', 'Ciao'), 'token-sbagliato');
        self::assertResponseStatusCodeSame(403);
    }

    public function testMessaggioWhatsappCreaConversazioneEMessaggio(): void
    {
        $body = $this->postMeta($this->payloadWhatsapp('393330000002', 'wamid.T2', 'Vorrei info sulle Maldive'));
        self::assertResponseIsSuccessful();
        self::assertTrue($body['ok']);
        self::assertSame(1, $body['ricevuti']);

        $conv = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::WHATSAPP, 'idEsterno' => '393330000002']);
        self::assertNotNull($conv);
        self::assertSame('Mario Neri', $conv->getNome());
        self::assertSame('+393330000002', $conv->getTelefono());
        self::assertSame(1, $conv->getNonLetti());
        self::assertSame('Vorrei info sulle Maldive', $conv->getAnteprima());
        self::assertCount(1, $conv->getMessaggi());
        self::assertSame(DirezioneMessaggio::ENTRATA, $conv->getMessaggi()->first()->getDirezione());
    }

    public function testStessoMessageIdNonVieneDuplicato(): void
    {
        $p = $this->payloadWhatsapp('393330000003', 'wamid.T3', 'Ciao!');
        $this->postMeta($p);
        $body = $this->postMeta($p);
        self::assertSame(0, $body['ricevuti']);

        $messaggi = $this->em->getRepository(Messaggio::class)->findBy(['idEsterno' => 'wamid.T3']);
        self::assertCount(1, $messaggi);
    }

    public function testWhatsappAggancioAutomaticoLeadPerTelefono(): void
    {
        $lead = (new Lead())->setNome('Piero')->setCognome('Verdi')
            ->setTelefono('3312223344')->setFonte(FonteLead::META);
        $this->em->persist($lead);
        $this->em->flush();

        $this->postMeta($this->payloadWhatsapp('393312223344', 'wamid.T4', 'Buongiorno!', 'Piero Verdi'));

        $conv = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::WHATSAPP, 'idEsterno' => '393312223344']);
        self::assertNotNull($conv);
        self::assertNotNull($conv->getLead());
        self::assertSame('Piero Verdi', $conv->getLead()->getNomeCompleto());
    }

    public function testMessaggioMessengerEInstagram(): void
    {
        $payload = static fn (string $object, string $sender, string $mid) => [
            'object' => $object,
            'entry' => [[
                'id' => '999',
                'messaging' => [[
                    'sender' => ['id' => $sender],
                    'recipient' => ['id' => '111222333'],
                    'timestamp' => time() * 1000,
                    'message' => ['mid' => $mid, 'text' => 'Info sul viaggio a New York?'],
                ]],
            ]],
        ];

        $this->postMeta($payload('page', '2408000000000001', 'mid.MSN1'));
        $this->postMeta($payload('instagram', '1784000000000001', 'mid.IG1'));

        $msn = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::MESSENGER, 'idEsterno' => '2408000000000001']);
        $ig = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::INSTAGRAM, 'idEsterno' => '1784000000000001']);
        self::assertNotNull($msn);
        self::assertNotNull($ig);
        self::assertSame('Info sul viaggio a New York?', $msn->getAnteprima());
    }

    public function testIdEsternoLungoComeIMidDiInstagram(): void
    {
        // I mid di Instagram Direct superano i 128 caratteri: la colonna deve reggerli.
        $mid = 'aWdfZA.' . str_repeat('X', 200);
        $body = $this->postMeta([
            'object' => 'instagram',
            'entry' => [[
                'id' => '999',
                'messaging' => [[
                    'sender' => ['id' => '1784000000000002'],
                    'recipient' => ['id' => '111222333'],
                    'timestamp' => time() * 1000,
                    'message' => ['mid' => $mid, 'text' => 'Mid lunghissimo'],
                ]],
            ]],
        ]);
        self::assertTrue($body['ok']);
        self::assertSame(1, $body['ricevuti']);
        self::assertNotNull($this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => $mid]));
    }

    public function testNomeContattoDaGraphApi(): void
    {
        $risposte = [
            new \Symfony\Component\HttpClient\Response\MockResponse(json_encode(['first_name' => 'Anna', 'last_name' => 'Bianchi', 'id' => '1'])),
            new \Symfony\Component\HttpClient\Response\MockResponse(json_encode(['username' => 'leo_ig', 'id' => '2'])),
            new \Symfony\Component\HttpClient\Response\MockResponse(json_encode(['error' => ['message' => 'negato']]), ['http_code' => 400]),
        ];
        $client = new \App\Service\Meta\MetaClient(new \Symfony\Component\HttpClient\MockHttpClient($risposte), 'token-pagina', '', '');

        self::assertSame('Anna Bianchi', $client->nomeContatto(CanaleMessaggio::MESSENGER, '1'));
        self::assertSame('leo_ig', $client->nomeContatto(CanaleMessaggio::INSTAGRAM, '2'));
        self::assertNull($client->nomeContatto(CanaleMessaggio::INSTAGRAM, '3'));

        // senza token pagina: nessuna chiamata, nessun nome
        $spento = new \App\Service\Meta\MetaClient(new \Symfony\Component\HttpClient\MockHttpClient(), '', '', '');
        self::assertNull($spento->nomeContatto(CanaleMessaggio::MESSENGER, '4'));
        // i canali senza profilo Graph restano fuori
        self::assertNull($client->nomeContatto(CanaleMessaggio::WHATSAPP, '5'));
    }

    /** MetaInboxService con un MetaClient a risposte HTTP finte e storage media in una dir temporanea. */
    private function servizioConHttpFinto(array $risposte, ?\App\Service\Meta\MediaInbox &$media = null): \App\Service\Meta\MetaInboxService
    {
        $media = new \App\Service\Meta\MediaInbox(sys_get_temp_dir() . '/inbox_media_test_' . bin2hex(random_bytes(4)));

        return new \App\Service\Meta\MetaInboxService(
            $this->em,
            static::getContainer()->get(\App\Repository\ConversazioneRepository::class),
            static::getContainer()->get(\App\Repository\LeadRepository::class),
            static::getContainer()->get(\App\Service\Meta\InboxRealtime::class),
            new \App\Service\Meta\MetaClient(
                new \Symfony\Component\HttpClient\MockHttpClient($risposte),
                'token-pagina',
                'token-wa',
                '12345',
            ),
            $media,
        );
    }

    private function payloadWhatsappMedia(string $waId, string $mid, string $tipo, array $dettaglio): array
    {
        $p = $this->payloadWhatsapp($waId, $mid, '');
        $p['entry'][0]['changes'][0]['value']['messages'][0] = [
            'from' => $waId, 'id' => $mid, 'timestamp' => (string) time(),
            'type' => $tipo, $tipo => $dettaglio,
        ];

        return $p;
    }

    public function testImmagineWhatsappVieneScaricataESalvata(): void
    {
        $servizio = $this->servizioConHttpFinto([
            new \Symfony\Component\HttpClient\Response\MockResponse(json_encode(['url' => 'https://lookaside.fbsbx.com/m1', 'mime_type' => 'image/jpeg'])),
            new \Symfony\Component\HttpClient\Response\MockResponse('BYTES-JPEG', ['response_headers' => ['content-type' => 'image/jpeg']]),
        ], $media);

        $servizio->processa($this->payloadWhatsappMedia('393330000020', 'wamid.MEDIA1', 'image', [
            'id' => 'media-id-1', 'mime_type' => 'image/jpeg', 'caption' => 'La spiaggia!',
        ]));

        $m = $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => 'wamid.MEDIA1']);
        self::assertNotNull($m);
        self::assertTrue($m->hasMedia());
        self::assertSame('immagine', $m->getMediaCategoria());
        self::assertSame('image/jpeg', $m->getMediaMime());
        self::assertSame('La spiaggia!', $m->getTesto(), 'col media salvato il testo è solo la didascalia');
        self::assertSame('BYTES-JPEG', file_get_contents($media->percorso($m->getMediaFile())));
        self::assertSame('[Immagine] La spiaggia!', $m->getConversazione()->getAnteprima());
    }

    public function testVocaleWhatsappDiventaTipoVoice(): void
    {
        $servizio = $this->servizioConHttpFinto([
            new \Symfony\Component\HttpClient\Response\MockResponse(json_encode(['url' => 'https://lookaside.fbsbx.com/m2', 'mime_type' => 'audio/ogg'])),
            new \Symfony\Component\HttpClient\Response\MockResponse('BYTES-OGG', ['response_headers' => ['content-type' => 'audio/ogg']]),
        ]);

        $servizio->processa($this->payloadWhatsappMedia('393330000021', 'wamid.MEDIA2', 'audio', [
            'id' => 'media-id-2', 'mime_type' => 'audio/ogg', 'voice' => true,
        ]));

        $m = $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => 'wamid.MEDIA2']);
        self::assertSame('voice', $m->getTipo());
        self::assertSame('audio', $m->getMediaCategoria());
        self::assertSame('[Vocale]', $m->getConversazione()->getAnteprima());
    }

    public function testMediaSenzaCredenzialiRestaPlaceholder(): void
    {
        // via webhook reale: nel .env di test i token Meta sono vuoti → niente download
        $this->postMeta($this->payloadWhatsappMedia('393330000022', 'wamid.MEDIA3', 'video', [
            'id' => 'media-id-3', 'mime_type' => 'video/mp4',
        ]));

        $m = $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => 'wamid.MEDIA3']);
        self::assertNotNull($m);
        self::assertFalse($m->hasMedia());
        self::assertSame('[Video]', $m->getTesto());
    }

    public function testPosizioneWhatsappDiventaLinkMaps(): void
    {
        $this->postMeta($this->payloadWhatsappMedia('393330000023', 'wamid.LOC1', 'location', [
            'latitude' => 41.125, 'longitude' => 16.866, 'name' => 'Agenzia', 'address' => 'Bari',
        ]));

        $m = $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => 'wamid.LOC1']);
        self::assertStringContainsString('Agenzia Bari', $m->getTesto());
        self::assertStringContainsString('https://maps.google.com/?q=41.125,16.866', $m->getTesto());
    }

    public function testAllegatiMultipliMessengerUnaBollaCiascuno(): void
    {
        $servizio = $this->servizioConHttpFinto([
            // 1ª chiamata: nomeContatto via Graph API (la conversazione è nuova)
            new \Symfony\Component\HttpClient\Response\MockResponse(json_encode(['name' => 'Luca FB', 'id' => 'x'])),
            new \Symfony\Component\HttpClient\Response\MockResponse('IMG-1', ['response_headers' => ['content-type' => 'image/png']]),
            new \Symfony\Component\HttpClient\Response\MockResponse('IMG-2', ['response_headers' => ['content-type' => 'image/png']]),
        ]);

        $servizio->processa([
            'object' => 'page',
            'entry' => [[
                'messaging' => [[
                    'sender' => ['id' => '2408000000000077'],
                    'recipient' => ['id' => '111'],
                    'timestamp' => time() * 1000,
                    'message' => [
                        'mid' => 'mid.MULTI',
                        'text' => 'Guarda queste',
                        'attachments' => [
                            ['type' => 'image', 'payload' => ['url' => 'https://cdn.fbsbx.com/a.png']],
                            ['type' => 'image', 'payload' => ['url' => 'https://cdn.fbsbx.com/b.png']],
                        ],
                    ],
                ]],
            ]],
        ]);

        $primo = $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => 'mid.MULTI']);
        $secondo = $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => 'mid.MULTI#2']);
        self::assertNotNull($primo);
        self::assertNotNull($secondo);
        self::assertTrue($primo->hasMedia());
        self::assertTrue($secondo->hasMedia());
        self::assertSame('Guarda queste', $primo->getTesto(), 'il testo fa da didascalia del primo allegato');
        self::assertSame('', $secondo->getTesto());
    }

    public function testRottaMediaServeIlFileSoloAiLoggati(): void
    {
        $media = static::getContainer()->get(\App\Service\Meta\MediaInbox::class);
        $file = $media->salva('CONTENUTO-TEST', 'image/png', 'wamid.ROUTE1');

        $conv = (new Conversazione())->setCanale(CanaleMessaggio::WHATSAPP)->setIdEsterno('393330000024');
        $m = (new Messaggio())->setDirezione(DirezioneMessaggio::ENTRATA)->setTesto('')
            ->setTipo('image')->setIdEsterno('wamid.ROUTE1')
            ->setMediaFile($file)->setMediaMime('image/png');
        $conv->addMessaggio($m);
        $this->em->persist($conv);
        $this->em->flush();

        // senza login: redirect alla pagina di accesso
        $this->client->request('GET', '/inbox/media/' . $m->getId());
        self::assertResponseRedirects();

        $master = static::getContainer()->get('doctrine')
            ->getRepository(Utente::class)->findOneBy(['email' => 'master@passpartour.local']);
        $this->client->loginUser($master);

        $this->client->request('GET', '/inbox/media/' . $m->getId());
        self::assertResponseIsSuccessful();
        self::assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'));
        // BinaryFileResponse: il contenuto lo cattura il browser interno del test
        self::assertSame('CONTENUTO-TEST', $this->client->getInternalResponse()->getContent());
    }

    public function testEchoDalTelefonoInCoesistenzaRegistratoComeUscita(): void
    {
        // il cliente scrive → conversazione esistente con 1 non letto
        $this->postMeta($this->payloadWhatsapp('393330000030', 'wamid.COEX-IN', 'Info crociera?'));

        // l'operatore risponde DAL TELEFONO (app WhatsApp Business): arriva l'echo smb
        $body = $this->postMeta([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'smb_message_echoes',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'message_echoes' => [[
                            'from' => '390805551234',
                            'to' => '393330000030',
                            'id' => 'wamid.COEX-OUT',
                            'timestamp' => (string) time(),
                            'type' => 'text',
                            'text' => ['body' => 'Certo! Le mando i dettagli'],
                        ]],
                    ],
                ]],
            ]],
        ]);
        self::assertSame(1, $body['ricevuti']);

        $conv = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::WHATSAPP, 'idEsterno' => '393330000030']);
        self::assertCount(2, $conv->getMessaggi());
        $echo = $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => 'wamid.COEX-OUT']);
        self::assertSame(DirezioneMessaggio::USCITA, $echo->getDirezione());
        self::assertSame('Certo! Le mando i dettagli', $echo->getTesto());
        // chi risponde dal telefono ha evidentemente letto: il pallino si spegne anche sul CRM
        self::assertSame(0, $conv->getNonLetti(), 'la risposta dal telefono prende in carico la conversazione');
        self::assertSame('telefono/Web', $conv->getLettaDa());
        self::assertSame('Certo! Le mando i dettagli', $conv->getAnteprima());

        // in chat l'echo è etichettato con la provenienza (niente autore = non dal CRM)
        $master = static::getContainer()->get('doctrine')
            ->getRepository(Utente::class)->findOneBy(['email' => 'master@passpartour.local']);
        $this->client->loginUser($master);
        $this->client->request('GET', '/inbox/' . $conv->getId() . '/messaggi?dopo=0');
        $html = json_decode($this->client->getResponse()->getContent(), true)['html'];
        self::assertStringContainsString('da telefono/Web', $html);
    }

    public function testAperturaDalCrmRegistraChiHaLetto(): void
    {
        $this->postMeta($this->payloadWhatsapp('393330000033', 'wamid.LETTA1', 'C\'è posto a Capodanno?'));
        $conv = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::WHATSAPP, 'idEsterno' => '393330000033']);
        self::assertSame(1, $conv->getNonLetti());
        self::assertNull($conv->getLettaDa());

        $master = static::getContainer()->get('doctrine')
            ->getRepository(Utente::class)->findOneBy(['email' => 'master@passpartour.local']);
        $this->client->loginUser($master);
        $this->client->request('GET', '/inbox/' . $conv->getId());
        self::assertResponseIsSuccessful();
        $this->em->clear();
        $conv = $this->em->getRepository(Conversazione::class)->find($conv->getId());
        self::assertSame(0, $conv->getNonLetti());
        self::assertSame($master->getNome(), $conv->getLettaDa());
        self::assertNotNull($conv->getLettaAt());
    }

    public function testInviaAllegatoWhatsAppViaGraph(): void
    {
        $risposte = [
            new \Symfony\Component\HttpClient\Response\MockResponse(json_encode(['id' => 'MEDIA-UP-1'])),
            new \Symfony\Component\HttpClient\Response\MockResponse(json_encode(['messages' => [['id' => 'wamid.ALLEG1']]])),
        ];
        $client = new \App\Service\Meta\MetaClient(new \Symfony\Component\HttpClient\MockHttpClient($risposte), '', 'token-wa', '12345');
        $conv = (new Conversazione())->setCanale(CanaleMessaggio::WHATSAPP)->setIdEsterno('393330000040');

        $file = tempnam(sys_get_temp_dir(), 'alleg');
        file_put_contents($file, 'FINTO-JPEG');
        $esito = $client->inviaAllegato($conv, $file, 'image/jpeg', 'Ecco la foto', 'spiaggia.jpg');
        @unlink($file);

        self::assertTrue($esito['ok']);
        self::assertSame('wamid.ALLEG1', $esito['id']);
    }

    public function testInviaAllegatoInstagramNonSupportato(): void
    {
        $client = new \App\Service\Meta\MetaClient(new \Symfony\Component\HttpClient\MockHttpClient(), 'token-pagina', '', '');
        $conv = (new Conversazione())->setCanale(CanaleMessaggio::INSTAGRAM)->setIdEsterno('178400999');

        $esito = $client->inviaAllegato($conv, '/tmp/x', 'image/jpeg');
        self::assertFalse($esito['ok']);
        self::assertStringContainsString('Instagram', $esito['errore']);
    }

    public function testRispostaConAllegatoDaCrm(): void
    {
        // canale email: il mailer di test è null://, così si collauda tutto il giro
        // del controller (validazione, salvataggio media, messaggio con allegato)
        $conv = (new Conversazione())->setCanale(CanaleMessaggio::EMAIL)->setIdEsterno('cliente@example.com');
        $conv->setOggetto('Preventivo Maldive');
        $this->em->persist($conv);
        $this->em->flush();

        $master = static::getContainer()->get('doctrine')
            ->getRepository(Utente::class)->findOneBy(['email' => 'master@passpartour.local']);
        $this->client->loginUser($master);

        // il token CSRF di sessione si legge dal form renderizzato
        $crawler = $this->client->request('GET', '/inbox/' . $conv->getId());
        $token = $crawler->filter('#form-risposta input[name="_token"]')->attr('value');

        // PNG 1×1 reale: la validazione del MIME passa da finfo sul contenuto
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $file = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($file, $png);
        $upload = new \Symfony\Component\HttpFoundation\File\UploadedFile($file, 'conferma.png', 'image/png', null, true);

        $this->client->request('POST', '/inbox/' . $conv->getId() . '/rispondi', [
            '_token' => $token,
            'testo' => 'In allegato la conferma',
        ], ['allegato' => $upload]);
        self::assertResponseRedirects('/inbox/' . $conv->getId());

        $this->em->clear();
        $conv = $this->em->getRepository(Conversazione::class)->find($conv->getId());
        $m = $conv->getMessaggi()->last();
        self::assertSame(DirezioneMessaggio::USCITA, $m->getDirezione());
        self::assertTrue($m->hasMedia());
        self::assertSame('image', $m->getTipo());
        self::assertSame('image/png', $m->getMediaMime());
        self::assertSame('conferma.png', $m->getMediaNome());
        self::assertSame('In allegato la conferma', $m->getTesto());
        self::assertNotNull($m->getAutore(), 'inviato dal CRM: autore valorizzato');
        self::assertSame('[Immagine] In allegato la conferma', $conv->getAnteprima());

        $media = static::getContainer()->get(\App\Service\Meta\MediaInbox::class);
        self::assertSame($png, file_get_contents($media->percorso($m->getMediaFile())));
    }

    public function testEchoVersoNumeroNuovoApreLaConversazione(): void
    {
        // primo contatto iniziato dal telefono: la conversazione nasce dall'echo
        $this->postMeta([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'smb_message_echoes',
                    'value' => ['message_echoes' => [[
                        'from' => '390805551234', 'to' => '393330000031',
                        'id' => 'wamid.COEX-NEW', 'timestamp' => (string) time(),
                        'type' => 'text', 'text' => ['body' => 'Buongiorno, la contatto da Passpartour'],
                    ]]],
                ]],
            ]],
        ]);

        $conv = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::WHATSAPP, 'idEsterno' => '393330000031']);
        self::assertNotNull($conv);
        self::assertSame('+393330000031', $conv->getTelefono());
        self::assertSame(0, $conv->getNonLetti());
    }

    public function testEchoDiMessaggioGiaRegistratoNonDuplica(): void
    {
        // risposta inviata dal CRM via API: già registrata col suo wamid
        $this->postMeta($this->payloadWhatsapp('393330000032', 'wamid.COEX-IN2', 'Ciao'));
        $conv = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::WHATSAPP, 'idEsterno' => '393330000032']);
        $conv->addMessaggio((new Messaggio())
            ->setDirezione(DirezioneMessaggio::USCITA)->setTesto('Risposta dal CRM')
            ->setIdEsterno('wamid.API-OUT')->setStato('inviato'));
        $this->em->flush();

        // Meta rimanda lo stesso messaggio come echo: va ignorato
        $body = $this->postMeta([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'smb_message_echoes',
                    'value' => ['message_echoes' => [[
                        'from' => '390805551234', 'to' => '393330000032',
                        'id' => 'wamid.API-OUT', 'timestamp' => (string) time(),
                        'type' => 'text', 'text' => ['body' => 'Risposta dal CRM'],
                    ]]],
                ]],
            ]],
        ]);
        self::assertSame(0, $body['ricevuti']);
        self::assertCount(1, $this->em->getRepository(Messaggio::class)->findBy(['idEsterno' => 'wamid.API-OUT']));
    }

    public function testAggiornamentoStatoWhatsapp(): void
    {
        $this->postMeta($this->payloadWhatsapp('393330000005', 'wamid.T5', 'Ciao'));

        // il webhook degli stati riguarda i messaggi in uscita: simula un messaggio inviato
        $conv = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::WHATSAPP, 'idEsterno' => '393330000005']);
        $uscita = (new Messaggio())
            ->setDirezione(DirezioneMessaggio::USCITA)->setTesto('Risposta')
            ->setIdEsterno('wamid.OUT5')->setStato('inviato');
        $conv->addMessaggio($uscita);
        $this->em->flush();

        $this->postMeta([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => ['statuses' => [['id' => 'wamid.OUT5', 'status' => 'read']]],
                ]],
            ]],
        ]);

        $this->em->clear();
        $ricaricato = $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => 'wamid.OUT5']);
        self::assertNotNull($ricaricato);
        self::assertSame('letto', $ricaricato->getStato());
    }

    public function testEndpointAggiornamentoLive(): void
    {
        $master = static::getContainer()->get('doctrine')
            ->getRepository(Utente::class)->findOneBy(['email' => 'master@passpartour.local']);
        $this->client->loginUser($master);

        // stato complessivo dell'inbox
        $this->client->request('GET', '/inbox/stato');
        self::assertResponseIsSuccessful();
        $stato = json_decode($this->client->getResponse()->getContent(), true);
        self::assertArrayHasKey('ultimo', $stato);
        self::assertArrayHasKey('nonLetti', $stato);

        // nuovi messaggi di una conversazione appena creata dal webhook
        $this->postMeta($this->payloadWhatsapp('393330000009', 'wamid.T9', 'Messaggio live'));
        $conv = $this->em->getRepository(Conversazione::class)
            ->findOneBy(['canale' => CanaleMessaggio::WHATSAPP, 'idEsterno' => '393330000009']);

        $this->client->request('GET', '/inbox/' . $conv->getId() . '/messaggi?dopo=0');
        self::assertResponseIsSuccessful();
        $dati = json_decode($this->client->getResponse()->getContent(), true);
        self::assertGreaterThan(0, $dati['ultimoId']);
        self::assertStringContainsString('Messaggio live', $dati['html']);
        $this->em->clear();
        $conv = $this->em->getRepository(Conversazione::class)->find($conv->getId());
        self::assertSame(0, $conv->getNonLetti());

        // nessun messaggio nuovo dopo l'ultimo id
        $this->client->request('GET', '/inbox/' . $conv->getId() . '/messaggi?dopo=' . $dati['ultimoId']);
        $vuoto = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('', $vuoto['html']);
    }

    public function testBaselineInboxNelLayoutEvitaIlLoopDiReload(): void
    {
        // Un messaggio appena arrivato fissa il massimo globale dell'inbox.
        $this->postMeta($this->payloadWhatsapp('393330000010', 'wamid.BL1', 'Baseline'));
        $atteso = static::getContainer()->get(\App\Repository\ConversazioneRepository::class)
            ->ultimoAggiornamento();
        self::assertGreaterThan(0, $atteso);

        $master = static::getContainer()->get('doctrine')
            ->getRepository(Utente::class)->findOneBy(['email' => 'master@passpartour.local']);
        $this->client->loginUser($master);

        // Il layout deve partire da quel valore, non da 0: altrimenti il primo
        // poll emette un segnale per attività già mostrata e la lista inbox
        // (soprattutto filtrata per canale) ricarica in loop.
        $this->client->request('GET', '/inbox?canale=messenger');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            'let ultimoNoto = ' . $atteso,
            $this->client->getResponse()->getContent(),
        );
    }

    public function testInboxPagineRichiedonoLoginEFunzionano(): void
    {
        $this->client->request('GET', '/inbox');
        self::assertResponseRedirects();

        $master = static::getContainer()->get('doctrine')
            ->getRepository(Utente::class)->findOneBy(['email' => 'master@passpartour.local']);
        $this->client->loginUser($master);

        $this->client->request('GET', '/inbox');
        self::assertResponseIsSuccessful();

        // apre una conversazione demo e azzera i non letti
        $conv = $this->em->getRepository(Conversazione::class)->findOneBy([], ['id' => 'ASC']);
        if ($conv !== null) {
            $this->client->request('GET', '/inbox/' . $conv->getId());
            self::assertResponseIsSuccessful();
            self::assertSame(0, $conv->getNonLetti());
        }
    }
}
