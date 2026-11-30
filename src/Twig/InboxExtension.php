<?php

namespace App\Twig;

use App\Repository\ConversazioneRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Dati dell'inbox per il layout: badge non letti in sidebar e URL del hub
 * Mercure a cui il browser si sottoscrive (vuoto = solo polling).
 */
class InboxExtension extends AbstractExtension
{
    public function __construct(
        private readonly ConversazioneRepository $conversazioni,
        #[Autowire('%env(default::MERCURE_PUBLIC_URL)%')] private readonly ?string $mercurePublicUrl,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('inbox_non_letti', $this->conversazioni->totaleNonLetti(...)),
            new TwigFunction('inbox_ultimo', $this->conversazioni->ultimoAggiornamento(...)),
            new TwigFunction('inbox_mercure_url', fn (): string => $this->mercurePublicUrl ?? ''),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('inbox_testo', $this->formattaTesto(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * Testo di un messaggio della chat: escape, URL cliccabili, a capo preservati.
     * L'escape avviene PRIMA della linkificazione: il testo del cliente non è fidato.
     */
    public function formattaTesto(string $testo): string
    {
        $sicuro = htmlspecialchars($testo, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        $conLink = preg_replace_callback(
            '~\bhttps?://[^\s<>"\']+~i',
            static function (array $m): string {
                // la punteggiatura finale resta fuori dal link ("vedi https://x.it." → punto fuori)
                $url = rtrim($m[0], '.,;:!?)');
                $coda = substr($m[0], \strlen($url));

                return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>' . $coda;
            },
            $sicuro,
        ) ?? $sicuro;

        return nl2br($conLink, false);
    }
}
