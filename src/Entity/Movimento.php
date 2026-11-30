<?php

namespace App\Entity;

use App\Enum\TipoMovimento;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Movimento di prima nota (il consuntivo del cash flow). L'importo è
 * l'IMPONIBILE; il lordo si ricava applicando l'IVA. Gli incassi e i costi
 * generati da una vendita hanno `vendita` valorizzata (sync dalla pratica).
 */
#[ORM\Entity]
#[ORM\Table(name: 'contabilita_movimento')]
class Movimento
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Dal 2000 al 2100: fuori da lì è un refuso (e PostgreSQL non regge l'anno 1). */
    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull(message: 'Scegli la data.')]
    #[Assert\Range(min: '2000-01-01', max: '2100-12-31', notInRangeMessage: 'La data deve essere tra il 2000 e il 2100.')]
    private ?\DateTimeImmutable $data = null;

    #[ORM\Column(enumType: TipoMovimento::class, length: 20)]
    private TipoMovimento $tipo = TipoMovimento::INCASSO;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank(message: 'La descrizione è obbligatoria.')]
    private ?string $descrizione = null;

    /** Imponibile, in euro. */
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => '0'])]
    #[Assert\Positive(message: "L'importo deve essere maggiore di zero.")]
    private string $importo = '0';

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => '22'])]
    private string $iva = '22';

    #[ORM\ManyToOne(targetEntity: Conto::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Conto $conto = null;

    #[ORM\ManyToOne(targetEntity: CategoriaMovimento::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?CategoriaMovimento $categoria = null;

    #[ORM\ManyToOne(targetEntity: MetodoPagamento::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?MetodoPagamento $metodo = null;

    /** Controparte lato costi, se applicabile. */
    #[ORM\ManyToOne(targetEntity: Fornitore::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Fornitore $fornitore = null;

    /** Pratica di origine, se il movimento nasce da una vendita. */
    #[ORM\ManyToOne(targetEntity: Vendita::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Vendita $vendita = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getData(): ?\DateTimeImmutable
    {
        return $this->data;
    }

    public function setData(?\DateTimeImmutable $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function getTipo(): TipoMovimento
    {
        return $this->tipo;
    }

    public function setTipo(TipoMovimento $tipo): static
    {
        $this->tipo = $tipo;

        return $this;
    }

    public function getDescrizione(): ?string
    {
        return $this->descrizione;
    }

    public function setDescrizione(?string $descrizione): static
    {
        $this->descrizione = $descrizione;

        return $this;
    }

    public function getImporto(): string
    {
        return $this->importo;
    }

    public function setImporto(string $importo): static
    {
        $this->importo = $importo;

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

    /** L'IVA in euro. */
    public function importoIva(): float
    {
        return (float) $this->importo * (float) $this->iva / 100;
    }

    /** Il lordo: quanto entra o esce davvero dal conto. */
    public function lordo(): float
    {
        return (float) $this->importo + $this->importoIva();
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

    public function getCategoria(): ?CategoriaMovimento
    {
        return $this->categoria;
    }

    public function setCategoria(?CategoriaMovimento $categoria): static
    {
        $this->categoria = $categoria;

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

    public function getFornitore(): ?Fornitore
    {
        return $this->fornitore;
    }

    public function setFornitore(?Fornitore $fornitore): static
    {
        $this->fornitore = $fornitore;

        return $this;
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

    /** La controparte da mostrare in tabella: fornitore o cliente della pratica. */
    public function controparte(): ?string
    {
        if (null !== $this->fornitore) {
            return $this->fornitore->getRagioneSociale();
        }
        $cliente = $this->vendita?->getCliente();
        if (null !== $cliente) {
            return trim($cliente->getNome() . ' ' . $cliente->getCognome());
        }

        return null;
    }
}
