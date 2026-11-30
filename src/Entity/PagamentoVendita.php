<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Rata del piano pagamenti di una pratica di vendita (lato cliente).
 * Prevista finché non è incassata: da prevista alimenta le previsioni del
 * cash flow, da incassata genera un movimento di prima nota (1:1) e il
 * promemoria in Agenda risulta completato.
 */
#[ORM\Entity]
#[ORM\Table(name: 'vendita_pagamento')]
class PagamentoVendita
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Vendita::class, inversedBy: 'righePagamento')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Vendita $vendita = null;

    #[ORM\Column(length: 180)]
    private string $descrizione = '';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $importo = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $scadenza = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $incassato = false;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dataIncasso = null;

    #[ORM\ManyToOne(targetEntity: Conto::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Conto $conto = null;

    #[ORM\ManyToOne(targetEntity: MetodoPagamento::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?MetodoPagamento $metodo = null;

    /** Promemoria in Agenda della scadenza. */
    #[ORM\ManyToOne(targetEntity: Attivita::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Attivita $attivita = null;

    /** Movimento di prima nota dell'incasso (presente solo se incassato). */
    #[ORM\ManyToOne(targetEntity: Movimento::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Movimento $movimento = null;

    /** La fattura che ha fatturato questa rata: non la si fattura due volte. */
    #[ORM\ManyToOne(targetEntity: Fattura::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Fattura $fattura = null;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $ordine = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVendita(): ?Vendita
    {
        return $this->vendita;
    }

    public function setVendita(?Vendita $vendita): static
    {
        $this->vendita = $vendita;

        return $this;
    }

    public function getDescrizione(): string
    {
        return $this->descrizione;
    }

    public function setDescrizione(string $descrizione): static
    {
        $this->descrizione = $descrizione;

        return $this;
    }

    public function getImporto(): ?string
    {
        return $this->importo;
    }

    public function setImporto(?string $importo): static
    {
        $this->importo = $importo;

        return $this;
    }

    public function getScadenza(): ?\DateTimeImmutable
    {
        return $this->scadenza;
    }

    public function setScadenza(?\DateTimeImmutable $scadenza): static
    {
        $this->scadenza = $scadenza;

        return $this;
    }

    public function isIncassato(): bool
    {
        return $this->incassato;
    }

    public function setIncassato(bool $incassato): static
    {
        $this->incassato = $incassato;

        return $this;
    }

    public function getDataIncasso(): ?\DateTimeImmutable
    {
        return $this->dataIncasso;
    }

    public function setDataIncasso(?\DateTimeImmutable $dataIncasso): static
    {
        $this->dataIncasso = $dataIncasso;

        return $this;
    }

    public function getConto(): ?Conto
    {
        return $this->conto;
    }

    public function setConto(?Conto $conto): static
    {
        $this->conto = $conto;

        return $this;
    }

    public function getMetodo(): ?MetodoPagamento
    {
        return $this->metodo;
    }

    public function setMetodo(?MetodoPagamento $metodo): static
    {
        $this->metodo = $metodo;

        return $this;
    }

    public function getAttivita(): ?Attivita
    {
        return $this->attivita;
    }

    public function setAttivita(?Attivita $attivita): static
    {
        $this->attivita = $attivita;

        return $this;
    }

    public function getMovimento(): ?Movimento
    {
        return $this->movimento;
    }

    public function setMovimento(?Movimento $movimento): static
    {
        $this->movimento = $movimento;

        return $this;
    }

    public function getFattura(): ?Fattura
    {
        return $this->fattura;
    }

    public function setFattura(?Fattura $fattura): static
    {
        $this->fattura = $fattura;

        return $this;
    }

    public function eFatturato(): bool
    {
        return null !== $this->fattura;
    }

    public function getOrdine(): int
    {
        return $this->ordine;
    }

    public function setOrdine(int $ordine): static
    {
        $this->ordine = $ordine;

        return $this;
    }
}
