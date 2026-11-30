<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Fatturazione PASSIVA: una fattura ricevuta da un fornitore (da BILLICON).
 * Il pagamento resta il movimento di prima nota a cui il documento si
 * abbina: se la ricevuta generasse un secondo movimento, il costo sarebbe
 * contato doppio nel cash flow. I dati del fornitore si tengono come TESTO:
 * sono quelli scritti sul documento, non la nostra rubrica.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fattura_ricevuta')]
#[ORM\UniqueConstraint(name: 'uniq_ricevuta_fornitore_numero_anno', columns: ['fornitore', 'numero', 'anno'])]
class FatturaRicevuta
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Ragione sociale di chi ha emesso il documento. */
    #[ORM\Column(length: 160)]
    private string $fornitore = '';

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $fornitorePiva = null;

    /** Numero assegnato dal fornitore: non lo decidiamo noi. */
    #[ORM\Column(length: 30)]
    private string $numero = '';

    #[ORM\Column]
    private int $anno;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $data;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => '0.00'])]
    private string $imponibile = '0.00';

    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => '22.00'])]
    private string $aliquotaIva = '22.00';

    /**
     * Il pagamento che questo documento giustifica. Vuoto = registrata ma non
     * ancora abbinata a un'uscita: è lavoro rimasto da fare, e si vede.
     */
    #[ORM\ManyToOne(targetEntity: Movimento::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Movimento $movimento = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    public function __construct()
    {
        $this->data = new \DateTimeImmutable('today');
        $this->anno = (int) $this->data->format('Y');
    }

    public function __toString(): string
    {
        return sprintf('%s %s/%s', $this->fornitore ?: '?', $this->numero ?: '?', $this->anno);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFornitore(): string
    {
        return $this->fornitore;
    }

    public function setFornitore(string $fornitore): static
    {
        $this->fornitore = $fornitore;

        return $this;
    }

    public function getFornitorePiva(): ?string
    {
        return $this->fornitorePiva;
    }

    public function setFornitorePiva(?string $fornitorePiva): static
    {
        $this->fornitorePiva = $fornitorePiva ?: null;

        return $this;
    }

    public function getNumero(): string
    {
        return $this->numero;
    }

    public function setNumero(string $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    public function getAnno(): int
    {
        return $this->anno;
    }

    public function getData(): \DateTimeImmutable
    {
        return $this->data;
    }

    /** La data detta anche l'anno: due campi che si contraddicono sono un bug in attesa. */
    public function setData(\DateTimeImmutable $data): static
    {
        $this->data = $data;
        $this->anno = (int) $data->format('Y');

        return $this;
    }

    public function getImponibile(): string
    {
        return $this->imponibile;
    }

    public function setImponibile(string $imponibile): static
    {
        $this->imponibile = $imponibile;

        return $this;
    }

    public function getAliquotaIva(): string
    {
        return $this->aliquotaIva;
    }

    public function setAliquotaIva(string $aliquotaIva): static
    {
        $this->aliquotaIva = $aliquotaIva;

        return $this;
    }

    public function getIva(): float
    {
        return (float) $this->imponibile * (float) $this->aliquotaIva / 100;
    }

    public function getTotale(): float
    {
        return (float) $this->imponibile + $this->getIva();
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

    public function eAbbinata(): bool
    {
        return null !== $this->movimento;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note ?: null;

        return $this;
    }
}
