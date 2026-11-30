<?php

namespace App\Entity;

use App\Enum\DirezioneMessaggio;
use Doctrine\ORM\Mapping as ORM;

/**
 * Singolo messaggio di una conversazione Meta.
 * idEsterno = message id del canale (mid / wamid), usato per la deduplica dei webhook.
 */
#[ORM\Entity]
#[ORM\Table(name: 'messaggio')]
#[ORM\UniqueConstraint(name: 'uniq_msg_id_esterno', columns: ['id_esterno'])]
class Messaggio
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Conversazione::class, inversedBy: 'messaggi')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Conversazione $conversazione = null;

    #[ORM\Column(enumType: DirezioneMessaggio::class)]
    private DirezioneMessaggio $direzione = DirezioneMessaggio::ENTRATA;

    #[ORM\Column(type: 'text')]
    private string $testo = '';

    #[ORM\Column(length: 20, options: ['default' => 'text'])]
    private string $tipo = 'text';

    // 255: i mid di Instagram Direct sono stringhe base64 che superano i 128 caratteri.
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $idEsterno = null;

    /** ricevuto | inviato | consegnato | letto | errore */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $stato = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $errore = null;

    /** Nome del file media salvato in var/inbox_media (null = nessun allegato scaricato). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $mediaFile = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $mediaMime = null;

    /** Nome originale dell'allegato (per i documenti). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $mediaNome = null;

    #[ORM\ManyToOne(targetEntity: Utente::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Utente $autore = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConversazione(): ?Conversazione
    {
        return $this->conversazione;
    }

    public function setConversazione(?Conversazione $conversazione): static
    {
        $this->conversazione = $conversazione;

        return $this;
    }

    public function getDirezione(): DirezioneMessaggio
    {
        return $this->direzione;
    }

    public function setDirezione(DirezioneMessaggio $direzione): static
    {
        $this->direzione = $direzione;

        return $this;
    }

    public function getTesto(): string
    {
        return $this->testo;
    }

    public function setTesto(string $testo): static
    {
        $this->testo = $testo;

        return $this;
    }

    public function getTipo(): string
    {
        return $this->tipo;
    }

    public function setTipo(string $tipo): static
    {
        $this->tipo = $tipo;

        return $this;
    }

    public function getIdEsterno(): ?string
    {
        return $this->idEsterno;
    }

    public function setIdEsterno(?string $idEsterno): static
    {
        $this->idEsterno = $idEsterno;

        return $this;
    }

    public function getStato(): ?string
    {
        return $this->stato;
    }

    public function setStato(?string $stato): static
    {
        $this->stato = $stato;

        return $this;
    }

    public function getErrore(): ?string
    {
        return $this->errore;
    }

    public function setErrore(?string $errore): static
    {
        $this->errore = $errore;

        return $this;
    }

    public function getMediaFile(): ?string
    {
        return $this->mediaFile;
    }

    public function setMediaFile(?string $mediaFile): static
    {
        $this->mediaFile = $mediaFile;

        return $this;
    }

    public function getMediaMime(): ?string
    {
        return $this->mediaMime;
    }

    public function setMediaMime(?string $mediaMime): static
    {
        $this->mediaMime = $mediaMime;

        return $this;
    }

    public function getMediaNome(): ?string
    {
        return $this->mediaNome;
    }

    public function setMediaNome(?string $mediaNome): static
    {
        $this->mediaNome = $mediaNome;

        return $this;
    }

    public function hasMedia(): bool
    {
        return $this->mediaFile !== null;
    }

    /**
     * Come va mostrato l'allegato nella chat: immagine | audio | video | documento.
     * Decide dal MIME (fonte più affidabile), col tipo messaggio come riserva.
     */
    public function getMediaCategoria(): string
    {
        $mime = (string) $this->mediaMime;

        return match (true) {
            str_starts_with($mime, 'image/') => 'immagine',
            str_starts_with($mime, 'audio/') => 'audio',
            str_starts_with($mime, 'video/') => 'video',
            default => match ($this->tipo) {
                'image', 'sticker' => 'immagine',
                'audio', 'voice' => 'audio',
                'video' => 'video',
                default => 'documento',
            },
        };
    }

    public function getAutore(): ?Utente
    {
        return $this->autore;
    }

    public function setAutore(?Utente $autore): static
    {
        $this->autore = $autore;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
}
