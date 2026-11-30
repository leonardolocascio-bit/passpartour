<?php

namespace App\Service\Meta;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Storage dei media dell'inbox (foto, vocali, video, documenti dei clienti).
 * I file vivono in var/inbox_media, FUORI da public/: sono conversazioni
 * private e si servono solo dalla rotta autenticata app_inbox_media.
 */
class MediaInbox
{
    private const ESTENSIONI = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
        'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/aac' => 'aac',
        'audio/amr' => 'amr', 'audio/wav' => 'wav',
        'video/mp4' => 'mp4', 'video/3gpp' => '3gp', 'video/quicktime' => 'mov', 'video/webm' => 'webm',
        'application/pdf' => 'pdf',
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/inbox_media')] private readonly string $directory,
    ) {
    }

    /**
     * Salva il contenuto e ritorna il nome file da mettere su Messaggio.mediaFile.
     * Il nome deriva dall'id esterno del messaggio: rigiocare lo stesso webhook
     * sovrascrive lo stesso file invece di accumularne copie.
     */
    public function salva(string $contenuto, string $mime, string $idEsterno): ?string
    {
        if ($contenuto === '') {
            return null;
        }

        $mime = strtolower(trim(explode(';', $mime)[0]));
        $estensione = self::ESTENSIONI[$mime] ?? 'bin';
        $file = hash('sha256', $idEsterno) . '.' . $estensione;

        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            return null;
        }
        if (@file_put_contents($this->directory . '/' . $file, $contenuto) === false) {
            return null;
        }

        return $file;
    }

    /** Percorso assoluto di un file salvato, o null se non esiste (o il nome è sospetto). */
    public function percorso(?string $file): ?string
    {
        if ($file === null || $file === '' || !preg_match('/^[a-f0-9]{64}\.[a-z0-9]{1,5}$/', $file)) {
            return null;
        }
        $percorso = $this->directory . '/' . $file;

        return is_file($percorso) ? $percorso : null;
    }
}
