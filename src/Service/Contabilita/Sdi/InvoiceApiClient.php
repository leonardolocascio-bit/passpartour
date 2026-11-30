<?php

namespace App\Service\Contabilita\Sdi;

use App\Entity\Fattura;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client verso l'API di fatturazione elettronica OpenAPI (openapi.it), dal
 * materiale predisposto in BILLICON. Puntato di default al SANDBOX
 * (test.sdi.openapi.it); il token sta in .env (OPENAPI_TOKEN). Senza token il
 * client NON chiama la rete: restituisce una risposta simulata marcata come
 * tale, così lo sviluppo funziona senza credenziali e l'invio resta una
 * predisposizione finché non si attiva il servizio.
 */
class InvoiceApiClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly FatturaPaMapper $mapper,
        #[Autowire('%env(OPENAPI_BASE_URL)%')]
        private readonly string $baseUrl,
        #[Autowire('%env(OPENAPI_TOKEN)%')]
        private readonly string $token,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /** Vero se è presente un token: solo allora si effettuano chiamate reali. */
    public function isConfigured(): bool
    {
        return '' !== trim($this->token);
    }

    /** Invia la fattura allo SdI tramite il provider. Senza token, simula l'esito. */
    public function inviaFattura(Fattura $fattura): RispostaInvio
    {
        $payload = $this->mapper->toArray($fattura);

        if (!$this->isConfigured()) {
            return new RispostaInvio(
                simulato: true,
                successo: true,
                identificativoSdi: sprintf('SIM-%s-%s', $fattura->getAnno(), $fattura->getNumero()),
                messaggio: 'Invio SIMULATO: OPENAPI_TOKEN non impostato. Nessuna chiamata reale a SdI.',
                raw: ['payload' => $payload],
            );
        }

        try {
            $response = $this->httpClient->request('POST', $this->url('/invoices'), [
                'auth_bearer' => $this->token,
                'json' => $payload,
            ]);

            $dati = $response->toArray(false);

            return new RispostaInvio(
                simulato: false,
                successo: $response->getStatusCode() < 300,
                identificativoSdi: $this->estraiIdentificativo($dati),
                messaggio: (string) ($dati['message'] ?? 'Fattura trasmessa al provider.'),
                raw: $dati,
            );
        } catch (HttpExceptionInterface $e) {
            $this->logger?->error('Invio fattura fallito', ['exception' => $e]);

            return new RispostaInvio(
                simulato: false,
                successo: false,
                identificativoSdi: null,
                messaggio: 'Errore nella trasmissione: ' . $e->getMessage(),
                raw: [],
            );
        }
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }

    /** @param array<string, mixed> $dati */
    private function estraiIdentificativo(array $dati): ?string
    {
        foreach (['identificativoSdi', 'invoice_id', 'id', 'uuid'] as $chiave) {
            if (isset($dati[$chiave]) && '' !== (string) $dati[$chiave]) {
                return (string) $dati[$chiave];
            }
            if (isset($dati['data'][$chiave]) && '' !== (string) $dati['data'][$chiave]) {
                return (string) $dati['data'][$chiave];
            }
        }

        return null;
    }
}
