<?php

namespace App\Entity;

use App\Enum\TipoMovimento;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Canone ricorrente: un importo fisso mensile (affitto, gestionale, portale…)
 * attivo in una finestra data inizio → data fine (aperta se senza fine).
 * Alimenta la linea di previsione del cash flow nei mesi in cui è attivo.
 *
 * L'importo è l'IMPONIBILE, come in tutta la prima nota: il lordo esiste solo
 * se il canone è soggetto a IVA (l'affitto fra privati non lo è, una licenza
 * software sì), quindi l'IVA è una spunta e non un campo che vale sempre.
 */
#[ORM\Entity]
#[ORM\Table(name: 'contabilita_canone')]
class Canone
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'La descrizione è obbligatoria.')]
    private ?string $descrizione = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull(message: 'La data di inizio è obbligatoria.')]
    private ?\DateTimeImmutable $dataInizio = null;

    /** Fine validità (vuota = a tempo indeterminato). */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dataFine = null;

    /** PAGAMENTO (lo paghi) o INCASSO (lo incassi, es. una fee ricorrente). */
    #[ORM\Column(enumType: TipoMovimento::class, length: 20, options: ['default' => 'pagamento'])]
    private TipoMovimento $tipo = TipoMovimento::PAGAMENTO;

    /** Importo mensile (imponibile). */
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => '0'])]
    private string $importo = '0';

    #[ORM\Column(options: ['default' => false])]
    private bool $conIva = false;

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => '22'])]
    private string $iva = '22';

    #[ORM\ManyToOne(targetEntity: CategoriaMovimento::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?CategoriaMovimento $categoria = null;

    #[ORM\ManyToOne(targetEntity: Conto::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Conto $conto = null;

    #[ORM\ManyToOne(targetEntity: MetodoPagamento::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?MetodoPagamento $metodo = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getDataInizio(): ?\DateTimeImmutable
    {
        return $this->dataInizio;
    }

    public function setDataInizio(?\DateTimeImmutable $dataInizio): static
    {
        $this->dataInizio = $dataInizio;

        return $this;
    }

    public function getDataFine(): ?\DateTimeImmutable
    {
        return $this->dataFine;
    }

    public function setDataFine(?\DateTimeImmutable $dataFine): static
    {
        $this->dataFine = $dataFine;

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

    public function getImporto(): string
    {
        return $this->importo;
    }

    public function setImporto(string $importo): static
    {
        $this->importo = $importo;

        return $this;
    }

    public function isConIva(): bool
    {
        return $this->conIva;
    }

    public function setConIva(bool $conIva): static
    {
        $this->conIva = $conIva;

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

    /** L'aliquota che si applica davvero: zero se il canone non è soggetto a IVA. */
    public function aliquotaEffettiva(): float
    {
        return $this->conIva ? (float) $this->iva : 0.0;
    }

    /** L'IVA mensile in euro. */
    public function importoIva(): float
    {
        return (float) $this->importo * $this->aliquotaEffettiva() / 100;
    }

    /** Il lordo mensile: quanto entra o esce davvero dal conto. */
    public function totale(): float
    {
        return (float) $this->importo + $this->importoIva();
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

    /** Canone attivo: un'entrata ricorrente. */
    public function eAttivo(): bool
    {
        return TipoMovimento::INCASSO === $this->tipo;
    }

    /** Il canone è attivo nel mese [inizioMese, fineMese]? */
    public function attivoNelPeriodo(\DateTimeImmutable $inizioMese, \DateTimeImmutable $fineMese): bool
    {
        return (null === $this->dataInizio || $this->dataInizio <= $fineMese)
            && (null === $this->dataFine || $this->dataFine >= $inizioMese);
    }
}
