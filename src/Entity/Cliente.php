<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cliente')]
class Cliente
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $nome = '';

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $cognome = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $telefono = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $codiceFiscale = null;

    // ---- Dati di fatturazione (facoltativi finché non si emette fattura) ----

    /** Ragione sociale, se il cliente è un'azienda (vuota per i privati). */
    #[ORM\Column(length: 160, nullable: true)]
    private ?string $ragioneSociale = null;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $partitaIva = null;

    #[ORM\Column(length: 160, nullable: true)]
    private ?string $indirizzo = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $cap = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $citta = null;

    #[ORM\Column(length: 4, nullable: true)]
    private ?string $provincia = null;

    #[ORM\Column(length: 4, options: ['default' => 'IT'])]
    private string $nazione = 'IT';

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $pec = null;

    /** Codice destinatario SdI (7 caratteri); vuoto = '0000000' (PEC o cassetto fiscale). */
    #[ORM\Column(length: 7, nullable: true)]
    private ?string $codiceDestinatario = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Preventivo> */
    #[ORM\OneToMany(targetEntity: Preventivo::class, mappedBy: 'cliente')]
    private Collection $preventivi;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->preventivi = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNome(): string
    {
        return $this->nome;
    }

    public function setNome(string $nome): static
    {
        $this->nome = $nome;

        return $this;
    }

    public function getCognome(): ?string
    {
        return $this->cognome;
    }

    public function setCognome(?string $cognome): static
    {
        $this->cognome = $cognome;

        return $this;
    }

    public function getNomeCompleto(): string
    {
        return trim($this->nome . ' ' . ($this->cognome ?? ''));
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getTelefono(): ?string
    {
        return $this->telefono;
    }

    public function setTelefono(?string $telefono): static
    {
        $this->telefono = $telefono;

        return $this;
    }

    public function getCodiceFiscale(): ?string
    {
        return $this->codiceFiscale;
    }

    public function setCodiceFiscale(?string $codiceFiscale): static
    {
        $this->codiceFiscale = $codiceFiscale;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, Preventivo> */
    public function getPreventivi(): Collection
    {
        return $this->preventivi;
    }

    public function getRagioneSociale(): ?string
    {
        return $this->ragioneSociale;
    }

    public function setRagioneSociale(?string $ragioneSociale): static
    {
        $this->ragioneSociale = $ragioneSociale ?: null;

        return $this;
    }

    public function getPartitaIva(): ?string
    {
        return $this->partitaIva;
    }

    public function setPartitaIva(?string $partitaIva): static
    {
        $this->partitaIva = $partitaIva ?: null;

        return $this;
    }

    public function getIndirizzo(): ?string
    {
        return $this->indirizzo;
    }

    public function setIndirizzo(?string $indirizzo): static
    {
        $this->indirizzo = $indirizzo ?: null;

        return $this;
    }

    public function getCap(): ?string
    {
        return $this->cap;
    }

    public function setCap(?string $cap): static
    {
        $this->cap = $cap ?: null;

        return $this;
    }

    public function getCitta(): ?string
    {
        return $this->citta;
    }

    public function setCitta(?string $citta): static
    {
        $this->citta = $citta ?: null;

        return $this;
    }

    public function getProvincia(): ?string
    {
        return $this->provincia;
    }

    public function setProvincia(?string $provincia): static
    {
        $this->provincia = $provincia ? strtoupper($provincia) : null;

        return $this;
    }

    public function getNazione(): string
    {
        return $this->nazione;
    }

    public function setNazione(?string $nazione): static
    {
        $nazione = strtoupper(trim((string) $nazione));
        $this->nazione = '' === $nazione ? 'IT' : $nazione;

        return $this;
    }

    public function getPec(): ?string
    {
        return $this->pec;
    }

    public function setPec(?string $pec): static
    {
        $this->pec = $pec ?: null;

        return $this;
    }

    public function getCodiceDestinatario(): ?string
    {
        return $this->codiceDestinatario;
    }

    public function setCodiceDestinatario(?string $codice): static
    {
        $codice = strtoupper(trim((string) $codice));
        $this->codiceDestinatario = '' === $codice ? null : mb_substr($codice, 0, 7);

        return $this;
    }

    /** L'intestazione della fattura: ragione sociale per le aziende, «Cognome Nome» per le persone. */
    public function denominazione(): string
    {
        return $this->ragioneSociale ?? trim(($this->cognome ?? '') . ' ' . $this->nome);
    }

    /** Ha i dati minimi per essere messo in fattura (elettronica)? */
    public function eFatturabile(): bool
    {
        $identificato = null !== $this->partitaIva || null !== $this->codiceFiscale;

        return $identificato && null !== $this->indirizzo && null !== $this->citta;
    }
}
