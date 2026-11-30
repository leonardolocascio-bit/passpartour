<?php

namespace App\Service\Meta;

use App\Entity\Conversazione;
use App\Enum\CanaleMessaggio;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Invio messaggi tramite la Graph API di Meta:
 * - Messenger e Instagram Direct → POST /me/messages con il token della pagina;
 * - WhatsApp Cloud API → POST /{phone_number_id}/messages con il token WhatsApp.
 */
class MetaClient
{
    private const GRAPH = 'https://graph.facebook.com/v21.0';

    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire('%env(META_PAGE_ACCESS_TOKEN)%')] private readonly string $pageToken,
        #[Autowire('%env(META_WHATSAPP_TOKEN)%')] private readonly string $whatsappToken,
        #[Autowire('%env(META_WHATSAPP_PHONE_NUMBER_ID)%')] private readonly string $whatsappPhoneNumberId,
    ) {
    }

    public function puoInviare(CanaleMessaggio $canale): bool
    {
        return match ($canale) {
            CanaleMessaggio::WHATSAPP => $this->whatsappToken !== '' && $this->whatsappPhoneNumberId !== '',
            CanaleMessaggio::MESSENGER, CanaleMessaggio::INSTAGRAM => $this->pageToken !== '',
            CanaleMessaggio::EMAIL => false, // le email le invia il mailer, non Meta
        };
    }

    /**
     * Nome del contatto Messenger/Instagram via Graph API (PSID/IGSID → profilo).
     * Ritorna null se il canale non lo supporta, il token manca o Meta nega il
     * profilo (succede senza l'autorizzazione avanzata): il chiamante tiene l'id.
     */
    public function nomeContatto(CanaleMessaggio $canale, string $idEsterno): ?string
    {
        if (!\in_array($canale, [CanaleMessaggio::MESSENGER, CanaleMessaggio::INSTAGRAM], true) || $this->pageToken === '') {
            return null;
        }

        try {
            $campi = $canale === CanaleMessaggio::MESSENGER ? 'first_name,last_name,name' : 'name,username';
            $resp = $this->http->request('GET', self::GRAPH . '/' . $idEsterno, [
                'query' => ['fields' => $campi, 'access_token' => $this->pageToken],
                'timeout' => 5,
            ]);
            $dati = $resp->toArray(false);
            if ($resp->getStatusCode() >= 400) {
                return null;
            }

            $nome = trim(($dati['first_name'] ?? '') . ' ' . ($dati['last_name'] ?? ''));
            $nome = $nome !== '' ? $nome : (string) ($dati['name'] ?? '');
            $nome = $nome !== '' ? $nome : (string) ($dati['username'] ?? '');

            return $nome !== '' ? $nome : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Scarica un media WhatsApp dal suo media id: prima la Graph API dà l'URL
     * firmato (valido 5 minuti), poi il contenuto si scarica col token WhatsApp.
     * Ritorna null se le credenziali mancano o il download fallisce: il
     * chiamante tiene il placeholder testuale.
     *
     * @return array{contenuto:string,mime:string,nome:?string}|null
     */
    public function scaricaMediaWhatsApp(string $mediaId): ?array
    {
        if ($this->whatsappToken === '' || $mediaId === '') {
            return null;
        }

        try {
            $meta = $this->http->request('GET', self::GRAPH . '/' . $mediaId, [
                'auth_bearer' => $this->whatsappToken,
                'timeout' => 10,
            ])->toArray(false);
            $url = (string) ($meta['url'] ?? '');
            if ($url === '') {
                return null;
            }

            $resp = $this->http->request('GET', $url, [
                'auth_bearer' => $this->whatsappToken,
                'timeout' => 30,
            ]);
            if ($resp->getStatusCode() >= 400) {
                return null;
            }
            $contenuto = $resp->getContent(false);
            if ($contenuto === '') {
                return null;
            }

            return [
                'contenuto' => $contenuto,
                'mime' => (string) ($meta['mime_type'] ?? ($resp->getHeaders(false)['content-type'][0] ?? 'application/octet-stream')),
                'nome' => null,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Scarica un allegato Messenger/Instagram dal suo URL CDN firmato
     * (l'URL arriva già autorizzato nel webhook; scade, quindi va scaricato subito).
     *
     * @return array{contenuto:string,mime:string,nome:?string}|null
     */
    public function scaricaUrl(string $url): ?array
    {
        if (!str_starts_with($url, 'https://')) {
            return null;
        }

        try {
            $resp = $this->http->request('GET', $url, ['timeout' => 30]);
            if ($resp->getStatusCode() >= 400) {
                return null;
            }
            $contenuto = $resp->getContent(false);
            if ($contenuto === '') {
                return null;
            }

            // il nome file originale, quando il CDN lo espone
            $nome = null;
            $disposizione = $resp->getHeaders(false)['content-disposition'][0] ?? '';
            if (preg_match('/filename="?([^";]+)"?/', $disposizione, $m)) {
                $nome = $m[1];
            }

            return [
                'contenuto' => $contenuto,
                'mime' => (string) ($resp->getHeaders(false)['content-type'][0] ?? 'application/octet-stream'),
                'nome' => $nome,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Invia una card prodotto WhatsApp (interactive product message): in chat
     * appare la voce del catalogo con foto, titolo e prezzo. Solo canale
     * WhatsApp, e la voce deve esistere nel catalogo collegato alla WABA.
     *
     * @return array{ok:bool,id?:?string,errore?:string}
     */
    public function inviaProdotto(Conversazione $conversazione, string $catalogId, string $retailerId, string $testo = ''): array
    {
        if ($conversazione->getCanale() !== CanaleMessaggio::WHATSAPP) {
            return ['ok' => false, 'errore' => 'Le card prodotto esistono solo su WhatsApp'];
        }
        if (!$this->puoInviare(CanaleMessaggio::WHATSAPP)) {
            return ['ok' => false, 'errore' => 'Credenziali WhatsApp non configurate (vedi .env.local)'];
        }

        $interactive = [
            'type' => 'product',
            'action' => ['catalog_id' => $catalogId, 'product_retailer_id' => $retailerId],
        ];
        if ($testo !== '') {
            $interactive['body'] = ['text' => $testo];
        }

        try {
            $resp = $this->http->request('POST', self::GRAPH . '/' . $this->whatsappPhoneNumberId . '/messages', [
                'auth_bearer' => $this->whatsappToken,
                'json' => [
                    'messaging_product' => 'whatsapp',
                    'to' => $conversazione->getIdEsterno(),
                    'type' => 'interactive',
                    'interactive' => $interactive,
                ],
                'timeout' => 12,
            ]);
            $dati = $resp->toArray(false);
            if ($resp->getStatusCode() >= 400) {
                return ['ok' => false, 'errore' => $dati['error']['message'] ?? 'Errore WhatsApp Cloud API'];
            }

            return ['ok' => true, 'id' => $dati['messages'][0]['id'] ?? null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'errore' => $e->getMessage()];
        }
    }

    /**
     * Invia un messaggio di testo al contatto della conversazione.
     * @return array{ok:bool,id?:?string,errore?:string}
     */
    public function invia(Conversazione $conversazione, string $testo): array
    {
        $canale = $conversazione->getCanale();
        if (!$this->puoInviare($canale)) {
            return ['ok' => false, 'errore' => 'Credenziali Meta non configurate per ' . $canale->label() . ' (vedi .env.local)'];
        }

        try {
            if ($canale === CanaleMessaggio::WHATSAPP) {
                $resp = $this->http->request('POST', self::GRAPH . '/' . $this->whatsappPhoneNumberId . '/messages', [
                    'auth_bearer' => $this->whatsappToken,
                    'json' => [
                        'messaging_product' => 'whatsapp',
                        'to' => $conversazione->getIdEsterno(),
                        'type' => 'text',
                        'text' => ['body' => $testo],
                    ],
                    'timeout' => 12,
                ]);
                $dati = $resp->toArray(false);
                if ($resp->getStatusCode() >= 400) {
                    return ['ok' => false, 'errore' => $dati['error']['message'] ?? 'Errore WhatsApp Cloud API'];
                }

                return ['ok' => true, 'id' => $dati['messages'][0]['id'] ?? null];
            }

            // Messenger e Instagram Direct condividono la Send API della pagina
            $resp = $this->http->request('POST', self::GRAPH . '/me/messages', [
                'query' => ['access_token' => $this->pageToken],
                'json' => [
                    'recipient' => ['id' => $conversazione->getIdEsterno()],
                    'messaging_type' => 'RESPONSE',
                    'message' => ['text' => $testo],
                ],
                'timeout' => 12,
            ]);
            $dati = $resp->toArray(false);
            if ($resp->getStatusCode() >= 400) {
                return ['ok' => false, 'errore' => $dati['error']['message'] ?? 'Errore Send API Meta'];
            }

            return ['ok' => true, 'id' => $dati['message_id'] ?? null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'errore' => $e->getMessage()];
        }
    }
}
