<?php

namespace App\Service\Meta;

use App\Entity\Conversazione;
use App\Entity\Messaggio;
use App\Enum\CanaleMessaggio;
use App\Enum\DirezioneMessaggio;
use App\Repository\ConversazioneRepository;
use App\Repository\LeadRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Elabora i payload dei webhook Meta (WhatsApp Cloud API, Messenger, Instagram)
 * e li trasforma in Conversazioni + Messaggi dell'inbox unificata.
 * Deduplica per message id; per WhatsApp aggancia automaticamente il lead per telefono.
 */
class MetaInboxService
{
    /** Conversazioni toccate nel batch corrente, per non duplicarle prima del flush. */
    private array $bufferConversazioni = [];

    /** Tipi WhatsApp che portano un media scaricabile. */
    private const TIPI_MEDIA_WA = ['image', 'video', 'audio', 'document', 'sticker'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ConversazioneRepository $conversazioni,
        private readonly LeadRepository $leadRepository,
        private readonly InboxRealtime $realtime,
        private readonly MetaClient $client,
        private readonly MediaInbox $media,
    ) {
    }

    /**
     * Elabora un payload webhook completo. Ritorna il numero di messaggi nuovi registrati.
     */
    public function processa(array $payload): int
    {
        $this->bufferConversazioni = [];
        $oggetto = $payload['object'] ?? '';
        $nuovi = 0;

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            $nuovi += match ($oggetto) {
                'whatsapp_business_account' => $this->processaEntryWhatsapp((array) $entry),
                'page' => $this->processaEntryMessenger((array) $entry, CanaleMessaggio::MESSENGER),
                'instagram' => $this->processaEntryMessenger((array) $entry, CanaleMessaggio::INSTAGRAM),
                default => 0,
            };
        }

        if ($nuovi > 0) {
            $this->em->flush();
            // segnala al browser le conversazioni toccate (dopo il flush: id e contatori definitivi)
            foreach ($this->bufferConversazioni as $conv) {
                $this->realtime->segnala($conv);
            }
        }

        return $nuovi;
    }

    // ---- WhatsApp Cloud API ----

    private function processaEntryWhatsapp(array $entry): int
    {
        $nuovi = 0;
        foreach ((array) ($entry['changes'] ?? []) as $change) {
            $value = (array) ($change['value'] ?? []);

            // coesistenza col telefono: i messaggi scritti dall'app WhatsApp Business
            // arrivano come echo in un campo webhook dedicato, non in `messages`
            if (($change['field'] ?? '') === 'smb_message_echoes') {
                foreach ((array) ($value['message_echoes'] ?? []) as $msg) {
                    $destinatario = $msg['to'] ?? null;
                    $mid = $msg['id'] ?? null;
                    if ($destinatario === null || $mid === null || $this->messaggioGiaRegistrato($mid)) {
                        continue;
                    }
                    $conv = $this->conversazione(CanaleMessaggio::WHATSAPP, (string) $destinatario);
                    if ($conv->getTelefono() === null) {
                        $conv->setTelefono('+' . ltrim((string) $destinatario, '+'));
                    }
                    $this->agganciaLead($conv);
                    $this->registraWhatsApp($conv, $msg, DirezioneMessaggio::USCITA);
                    ++$nuovi;
                }
                continue;
            }

            if (($change['field'] ?? '') !== 'messages') {
                continue;
            }

            // nomi dei contatti indicizzati per wa_id
            $nomi = [];
            foreach ((array) ($value['contacts'] ?? []) as $contatto) {
                $waId = $contatto['wa_id'] ?? null;
                if ($waId !== null) {
                    $nomi[$waId] = $contatto['profile']['name'] ?? null;
                }
            }

            foreach ((array) ($value['messages'] ?? []) as $msg) {
                $waId = $msg['from'] ?? null;
                $mid = $msg['id'] ?? null;
                if ($waId === null || $mid === null || $this->messaggioGiaRegistrato($mid)) {
                    continue;
                }

                $conv = $this->conversazione(CanaleMessaggio::WHATSAPP, $waId);
                if ($conv->getTelefono() === null) {
                    $conv->setTelefono('+' . ltrim($waId, '+'));
                }
                if (($nomi[$waId] ?? null) !== null && $conv->getNome() === null) {
                    $conv->setNome($nomi[$waId]);
                }
                $this->agganciaLead($conv);
                $this->registraWhatsApp($conv, $msg, DirezioneMessaggio::ENTRATA);
                ++$nuovi;
            }

            // aggiornamenti di stato dei messaggi inviati (sent/delivered/read/failed)
            foreach ((array) ($value['statuses'] ?? []) as $status) {
                $this->aggiornaStato($status['id'] ?? null, $status['status'] ?? null, $status['errors'][0]['message'] ?? null);
            }
        }

        return $nuovi;
    }

    /**
     * Registra un messaggio WhatsApp (in entrata dal cliente o echo di quelli
     * scritti dal telefono in coesistenza): stesso trattamento di testo e media.
     */
    private function registraWhatsApp(Conversazione $conv, array $msg, DirezioneMessaggio $direzione): void
    {
        $mid = (string) $msg['id'];
        $tipo = $msg['type'] ?? 'text';
        $dettaglio = (array) ($msg[$tipo] ?? []);
        $quando = $this->quando($msg['timestamp'] ?? null);

        if (\in_array($tipo, self::TIPI_MEDIA_WA, true)) {
            // audio con flag voice = nota vocale: etichetta e icona dedicate
            if ($tipo === 'audio' && (bool) ($dettaglio['voice'] ?? false)) {
                $tipo = 'voice';
            }
            $this->registraMedia(
                $conv,
                $tipo,
                $mid,
                $quando,
                (string) ($dettaglio['caption'] ?? ''),
                $this->client->scaricaMediaWhatsApp((string) ($dettaglio['id'] ?? '')),
                $dettaglio['filename'] ?? null,
                $direzione,
            );

            return;
        }

        $testo = match ($tipo) {
            'text' => (string) ($msg['text']['body'] ?? ''),
            'location' => $this->testoPosizione($dettaglio),
            'contacts' => $this->testoContatti((array) ($msg['contacts'] ?? [])),
            'reaction' => trim(($dettaglio['emoji'] ?? '👍') . ' (reazione a un messaggio)'),
            'interactive' => (string) ($dettaglio['button_reply']['title'] ?? $dettaglio['list_reply']['title'] ?? $this->placeholderAllegato($tipo, null)),
            'button' => (string) ($dettaglio['text'] ?? $this->placeholderAllegato($tipo, null)),
            default => $this->placeholderAllegato($tipo, null),
        };
        $this->registra($conv, $direzione, $testo, $tipo, $mid, $quando);
    }

    // ---- Messenger / Instagram Direct ----

    private function processaEntryMessenger(array $entry, CanaleMessaggio $canale): int
    {
        $nuovi = 0;
        foreach ((array) ($entry['messaging'] ?? []) as $evento) {
            $msg = (array) ($evento['message'] ?? []);
            $mid = $msg['mid'] ?? null;
            if ($mid === null || $this->messaggioGiaRegistrato($mid)) {
                continue;
            }

            // is_echo = messaggio inviato dalla pagina (anche da altri strumenti): il contatto è il destinatario
            $eco = (bool) ($msg['is_echo'] ?? false);
            $idContatto = $eco ? ($evento['recipient']['id'] ?? null) : ($evento['sender']['id'] ?? null);
            if ($idContatto === null) {
                continue;
            }

            $conv = $this->conversazione($canale, (string) $idContatto);
            if ($conv->getNome() === null) {
                $conv->setNome($this->client->nomeContatto($canale, (string) $idContatto));
            }

            $quando = isset($evento['timestamp']) ? $this->quando((int) round(((int) $evento['timestamp']) / 1000)) : new \DateTimeImmutable();
            $direzione = $eco ? DirezioneMessaggio::USCITA : DirezioneMessaggio::ENTRATA;
            $testo = (string) ($msg['text'] ?? '');
            $allegati = (array) ($msg['attachments'] ?? []);

            if ($allegati === []) {
                $this->registra($conv, $direzione, $testo, 'text', $mid, $quando);
                ++$nuovi;
                continue;
            }

            // ogni allegato diventa una bolla; il testo (se c'è) fa da didascalia del primo.
            // Gli allegati oltre il primo ottengono un id derivato dal mid (unique in tabella).
            foreach (array_values($allegati) as $i => $allegato) {
                $tipo = (string) (($allegato['type'] ?? '') ?: 'file');
                $url = (string) ($allegato['payload']['url'] ?? '');
                $idMsg = $i === 0 ? $mid : $mid . '#' . ($i + 1);
                $caption = $i === 0 ? $testo : '';

                if (\in_array($tipo, ['image', 'video', 'audio', 'file', 'sticker', 'story_mention', 'reel', 'ig_reel'], true)) {
                    $this->registraMedia(
                        $conv,
                        $tipo,
                        $idMsg,
                        $quando,
                        $caption,
                        $url !== '' ? $this->client->scaricaUrl($url) : null,
                        null,
                        $direzione,
                    );
                } else {
                    // share / template / fallback: niente file, ma il link condiviso si mostra
                    $testoAllegato = trim($this->placeholderAllegato($tipo, $caption !== '' ? $caption : null)
                        . ($url !== '' ? "\n" . $url : ''));
                    $this->registra($conv, $direzione, $testoAllegato, $tipo, $idMsg, $quando);
                }
                ++$nuovi;
            }
        }

        return $nuovi;
    }

    // ---- Helper comuni ----

    private function conversazione(CanaleMessaggio $canale, string $idEsterno): Conversazione
    {
        $chiave = $canale->value . ':' . $idEsterno;
        if (isset($this->bufferConversazioni[$chiave])) {
            return $this->bufferConversazioni[$chiave];
        }

        $conv = $this->conversazioni->trovaPerCanale($canale, $idEsterno);
        if ($conv === null) {
            $conv = (new Conversazione())->setCanale($canale)->setIdEsterno($idEsterno);
            $this->em->persist($conv);
        }

        return $this->bufferConversazioni[$chiave] = $conv;
    }

    private function registra(
        Conversazione $conv,
        DirezioneMessaggio $direzione,
        string $testo,
        string $tipo,
        string $idEsterno,
        \DateTimeImmutable $quando,
    ): Messaggio {
        $messaggio = (new Messaggio())
            ->setDirezione($direzione)
            ->setTesto($testo)
            ->setTipo($tipo)
            ->setIdEsterno($idEsterno)
            ->setStato($direzione === DirezioneMessaggio::ENTRATA ? 'ricevuto' : 'inviato')
            ->setCreatedAt($quando);
        $conv->addMessaggio($messaggio);
        $conv->setAnteprima($testo)->setUltimoMessaggioAt($quando);
        if ($direzione === DirezioneMessaggio::ENTRATA) {
            $conv->incrementaNonLetti();
        } else {
            // qui le USCITE arrivano solo dal webhook (echo): qualcuno ha risposto
            // dal telefono/WhatsApp Web o da un'app Meta → conversazione presa in
            // carico, il pallino non letti si spegne anche sul CRM
            $conv->segnaLetta($conv->getCanale() === CanaleMessaggio::WHATSAPP ? 'telefono/Web' : 'app Meta', $quando);
        }

        return $messaggio;
    }

    /**
     * Registra un messaggio con allegato: salva il file scaricato (se il download
     * è riuscito) e usa la didascalia come testo; senza file resta il placeholder.
     *
     * @param array{contenuto:string,mime:string,nome:?string}|null $scaricato
     */
    private function registraMedia(
        Conversazione $conv,
        string $tipo,
        string $idEsterno,
        \DateTimeImmutable $quando,
        string $caption,
        ?array $scaricato,
        ?string $nomeFile = null,
        DirezioneMessaggio $direzione = DirezioneMessaggio::ENTRATA,
    ): void {
        $file = $scaricato !== null
            ? $this->media->salva($scaricato['contenuto'], $scaricato['mime'], $idEsterno)
            : null;

        // col media visibile il testo è solo la didascalia; senza, resta il placeholder
        $testo = $file !== null ? $caption : $this->placeholderAllegato($tipo, $caption !== '' ? $caption : null);

        $messaggio = $this->registra($conv, $direzione, $testo, $tipo, $idEsterno, $quando);
        if ($file !== null) {
            $messaggio->setMediaFile($file)
                ->setMediaMime($scaricato['mime'])
                ->setMediaNome($nomeFile ?? $scaricato['nome']);
        }

        // in lista conversazioni l'anteprima dice sempre cosa è arrivato
        $conv->setAnteprima($this->placeholderAllegato($tipo, $caption !== '' ? $caption : null));
    }

    /** Posizione WhatsApp → testo con link a Google Maps. */
    private function testoPosizione(array $dettaglio): string
    {
        $lat = $dettaglio['latitude'] ?? null;
        $lng = $dettaglio['longitude'] ?? null;
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return $this->placeholderAllegato('location', null);
        }
        $nome = trim((string) ($dettaglio['name'] ?? '') . ' ' . (string) ($dettaglio['address'] ?? ''));

        return '📍 ' . ($nome !== '' ? $nome . "\n" : '')
            . 'https://maps.google.com/?q=' . $lat . ',' . $lng;
    }

    /** Contatti condivisi su WhatsApp → nomi e numeri leggibili. */
    private function testoContatti(array $contatti): string
    {
        $righe = [];
        foreach ($contatti as $contatto) {
            $nome = (string) ($contatto['name']['formatted_name'] ?? 'Contatto');
            $numeri = array_filter(array_map(
                static fn ($t) => (string) ($t['phone'] ?? ''),
                (array) ($contatto['phones'] ?? []),
            ));
            $righe[] = '👤 ' . $nome . ($numeri !== [] ? ' — ' . implode(', ', $numeri) : '');
        }

        return $righe !== [] ? implode("\n", $righe) : $this->placeholderAllegato('contacts', null);
    }

    private function messaggioGiaRegistrato(string $idEsterno): bool
    {
        return $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => $idEsterno]) !== null;
    }

    private function aggiornaStato(?string $idEsterno, ?string $stato, ?string $errore): void
    {
        if ($idEsterno === null || $stato === null) {
            return;
        }
        $messaggio = $this->em->getRepository(Messaggio::class)->findOneBy(['idEsterno' => $idEsterno]);
        if ($messaggio === null) {
            return;
        }
        $messaggio->setStato(match ($stato) {
            'sent' => 'inviato',
            'delivered' => 'consegnato',
            'read' => 'letto',
            'failed' => 'errore',
            default => $messaggio->getStato(),
        });
        if ($errore !== null) {
            $messaggio->setErrore($errore);
        }
        $this->em->flush();
    }

    /** Aggancia automaticamente il lead esistente con lo stesso telefono (solo WhatsApp). */
    private function agganciaLead(Conversazione $conv): void
    {
        if ($conv->getLead() !== null || $conv->getTelefono() === null) {
            return;
        }
        $lead = $this->leadRepository->trovaDuplicato(null, $conv->getTelefono());
        if ($lead !== null) {
            $conv->setLead($lead);
        }
    }

    private function placeholderAllegato(string $tipo, ?string $caption): string
    {
        $etichette = [
            'image' => 'Immagine', 'video' => 'Video', 'audio' => 'Audio', 'voice' => 'Vocale',
            'document' => 'Documento', 'sticker' => 'Sticker', 'location' => 'Posizione',
            'contacts' => 'Contatto', 'file' => 'File', 'share' => 'Contenuto condiviso',
            'story_mention' => 'Menzione in una storia', 'reel' => 'Reel',
        ];
        $etichetta = $etichette[$tipo] ?? ucfirst($tipo);

        return '[' . $etichetta . ']' . ($caption !== null && $caption !== '' ? ' ' . $caption : '');
    }

    private function quando(mixed $timestamp): \DateTimeImmutable
    {
        if (is_numeric($timestamp) && (int) $timestamp > 0) {
            return (new \DateTimeImmutable())->setTimestamp((int) $timestamp);
        }

        return new \DateTimeImmutable();
    }
}
