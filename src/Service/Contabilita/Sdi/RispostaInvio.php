<?php

namespace App\Service\Contabilita\Sdi;

/**
 * Esito di un tentativo di invio a SdI tramite il provider OpenAPI.
 * $simulato = true quando il token non è configurato e la risposta è finta
 * (utile in sviluppo): la UI usa questo flag per avvisare l'operatore.
 */
final readonly class RispostaInvio
{
    /** @param array<string, mixed> $raw payload grezzo della risposta */
    public function __construct(
        public bool $simulato,
        public bool $successo,
        public ?string $identificativoSdi,
        public string $messaggio,
        public array $raw = [],
    ) {
    }
}
