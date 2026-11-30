<?php

namespace App\Controller;

use App\Entity\Fattura;
use App\Enum\StatoFattura;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Webhook delle notifiche SdI dal provider OpenAPI (predisposizione, dal
 * materiale BILLICON): aggiorna lo stato della fattura inviata — consegnata
 * o scartata — a partire dall'identificativo assegnato all'invio.
 * Con OPENAPI_TOKEN vuoto il webhook è spento (404 logico).
 */
class OpenApiWebhookController extends AbstractController
{
    #[Route('/webhook/openapi', name: 'app_webhook_openapi', methods: ['POST'])]
    public function notifica(
        Request $request,
        EntityManagerInterface $em,
        #[Autowire('%env(OPENAPI_TOKEN)%')] string $token,
        ?LoggerInterface $logger = null,
    ): JsonResponse {
        if ('' === trim($token)) {
            return new JsonResponse(['ok' => false, 'errore' => 'integrazione non attiva'], 404);
        }
        // Autenticazione minima: il provider rimanda il token come header.
        if (!hash_equals($token, (string) $request->headers->get('X-Auth-Token'))) {
            return new JsonResponse(['ok' => false], 403);
        }

        $payload = json_decode($request->getContent(), true);
        if (!\is_array($payload)) {
            return new JsonResponse(['ok' => false, 'errore' => 'payload non valido'], 400);
        }

        $identificativo = (string) ($payload['identificativoSdi'] ?? $payload['invoice_id'] ?? $payload['id'] ?? '');
        $esito = strtolower((string) ($payload['stato'] ?? $payload['status'] ?? ''));
        $fattura = '' !== $identificativo
            ? $em->getRepository(Fattura::class)->findOneBy(['identificativoSdi' => $identificativo])
            : null;
        if (null === $fattura) {
            $logger?->warning('Webhook OpenAPI: fattura non trovata', ['identificativo' => $identificativo]);

            return new JsonResponse(['ok' => true, 'ignorato' => true]);
        }

        $nuovoStato = match (true) {
            \in_array($esito, ['consegnata', 'delivered', 'rc'], true) => StatoFattura::CONSEGNATA,
            \in_array($esito, ['scartata', 'rejected', 'ns'], true) => StatoFattura::SCARTATA,
            default => null,
        };
        if (null !== $nuovoStato) {
            $fattura->setStato($nuovoStato);
            $em->flush();
        }

        return new JsonResponse(['ok' => true, 'stato' => $fattura->getStato()->value]);
    }
}
