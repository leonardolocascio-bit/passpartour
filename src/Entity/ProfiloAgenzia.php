<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * I dati dell'agenzia che emette le fatture (cedente/prestatore): una riga
 * sola, gestita da Impostazioni. Serve all'intestazione della fattura, al
 * PDF e alla FatturaPA; finché è incompleta la fatturazione lo segnala.
 */
#[ORM\Entity]
#[ORM\Table(name: 'profilo_agenzia')]
class ProfiloAgenzia
{
    /** Il regime di default delle righe fattura. */
    public const REGIMI = [
        '74ter' => 'Regime 74-ter (pacchetti): IVA 0 · natura N5',
        'intermediazione' => 'Intermediazione: IVA 22%',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160, nullable: true)]
    private ?string $denominazione = null;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $partitaIva = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $codiceFiscale = null;

    #[ORM\Column(length: 160, nullable: true)]
    private ?string $indirizzo = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $cap = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $comune = null;

    #[ORM\Column(length: 4, nullable: true)]
    private ?string $provincia = null;

    #[ORM\Column(length: 4, options: ['default' => 'IT'])]
    private string $nazione = 'IT';

    #[ORM\Column(length: 34, nullable: true)]
    private ?string $iban = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $pec = null;

    /** Regime fiscale FatturaPA del cedente (RF01 ordinario…). */
    #[ORM\Column(length: 6, options: ['default' => 'RF01'])]
    private string $regimeFiscale = 'RF01';

    /** Regime di default per le righe generate dalle pratiche. */
    #[ORM\Column(length: 20, options: ['default' => '74ter'])]
    private string $regimeFatturazione = '74ter';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDenominazione(): ?string
    {
        return $this->denominazione;
    }

    public function setDenominazione(?string $denominazione): static
    {
        $this->denominazione = $denominazione ?: null;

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

    public function getCodiceFiscale(): ?string
    {
        return $this->codiceFiscale;
    }

    public function setCodiceFiscale(?string $codiceFiscale): static
    {
        $this->codiceFiscale = $codiceFiscale ?: null;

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

    public function getComune(): ?string
    {
        return $this->comune;
    }

    public function setComune(?string $comune): static
    {
        $this->comune = $comune ?: null;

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

    public function setNazione(string $nazione): static
    {
        $this->nazione = strtoupper($nazione) ?: 'IT';

        return $this;
    }

    public function getIban(): ?string
    {
        return $this->iban;
    }

    public function setIban(?string $iban): static
    {
        $iban = strtoupper(preg_replace('/\s+/', '', (string) $iban) ?? '');
        $this->iban = '' === $iban ? null : mb_substr($iban, 0, 34);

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

    public function getRegimeFiscale(): string
    {
        return $this->regimeFiscale;
    }

    public function setRegimeFiscale(string $regimeFiscale): static
    {
        $this->regimeFiscale = $regimeFiscale ?: 'RF01';

        return $this;
    }

    public function getRegimeFatturazione(): string
    {
        return $this->regimeFatturazione;
    }

    public function setRegimeFatturazione(string $regime): static
    {
        $this->regimeFatturazione = isset(self::REGIMI[$regime]) ? $regime : '74ter';

        return $this;
    }

    /** I dati minimi per intestare una fattura ci sono? */
    public function eCompleto(): bool
    {
        return null !== $this->denominazione && null !== $this->partitaIva;
    }
}
