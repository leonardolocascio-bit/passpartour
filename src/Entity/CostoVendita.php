<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Costo fornitore di una pratica di vendita (dato interno, mai lato cliente):
 * acconto o saldo verso tour operator, compagnie, assicurazioni… Previsto
 * finché non è pagato: da previsto alimenta le uscite previste del cash flow,
 * da pagato genera un movimento di prima nota (1:1).
 */
#[ORM\Entity]
#[ORM\Table(name: 'vendita_costo')]
class CostoVendita
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Vendita::class, inversedBy: 'righeCosto')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Vendita $vendita = null;

    #[ORM\Column(length: 180)]
    private string $descrizione = '';

    #[ORM\ManyToOne(targetEntity: Fornitore::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Fornitore $fornitore = null;

    /** Imponibile, in euro. */
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $imponibile = null;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => '0'])]
    private string $iva = '0';

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $scadenza = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $pagato = false;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dataPagamento = null;

    #[ORM\ManyToOne(targetEntity: Conto::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Conto $conto = null;

    #[ORM\ManyToOne(targetEntity: MetodoPagamento::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?MetodoPagamento $metodo = null;

    /** Movimento di prima nota del pagamento (presente solo se pagato). */
    #[ORM\ManyToOne(targetEntity: Movimento::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Movimento $movimento = null;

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

    public function getFornitore(): ?Fornitore
    {
        return $this->fornitore;
    }

    public function setFornitore(?Fornitore $fornitore): static
    {
        $this->fornitore = $fornitore;

        return $this;
    }

    public function getImponibile(): ?string
    {
        return $this->imponibile;
    }

    public function setImponibile(?string $imponibile): static
    {
        $this->imponibile = $imponibile;

        return $this;
    }

    public function getIva(): string
    {
        return $this->iva;
    }

    public function setIva(string $iva): static
    {
        $this->iva = $iva;

        return $this;
    }

    /** Il lordo: quanto esce davvero verso il fornitore. */
    public function lordo(): float
    {
        return (float) $this->imponibile * (1 + (float) $this->iva / 100);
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

    public function isPagato(): bool
    {
        return $this->pagato;
    }

    public function setPagato(bool $pagato): static
    {
        $this->pagato = $pagato;

        return $this;
    }

    public function getDataPagamento(): ?\DateTimeImmutable
    {
        return $this->dataPagamento;
    }

    public function setDataPagamento(?\DateTimeImmutable $dataPagamento): static
    {
        $this->dataPagamento = $dataPagamento;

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

    public function getMovimento(): ?Movimento
    {
        return $this->movimento;
    }

    public function setMovimento(?Movimento $movimento): static
    {
        $this->movimento = $movimento;

        return $this;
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
