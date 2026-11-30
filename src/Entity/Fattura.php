<?php

namespace App\Entity;

use App\Enum\StatoFattura;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Fattura attiva dell'agenzia (da BILLICON, semplificata al mono-agenzia:
 * niente società né sezionali). Il numero si assegna SOLO all'emissione —
 * una bozza non brucia un progressivo, la numerazione fiscale non può avere
 * buchi — ed è unico per anno.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fattura')]
#[ORM\UniqueConstraint(name: 'uniq_fattura_progressivo_anno', columns: ['progressivo', 'anno'])]
class Fattura
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Forma leggibile («12»), assegnata all'emissione. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $numero = null;

    /** Il progressivo vero, in numero: su una stringa il MAX metterebbe il 9 dopo il 10. */
    #[ORM\Column(nullable: true)]
    private ?int $progressivo = null;

    #[ORM\Column]
    private int $anno;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $data;

    #[ORM\ManyToOne(targetEntity: Cliente::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Cliente $cliente = null;

    /** Pratica di origine, quando la fattura nasce da una vendita. */
    #[ORM\ManyToOne(targetEntity: Vendita::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Vendita $vendita = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => '0.00'])]
    private string $imponibile = '0.00';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => '0.00'])]
    private string $iva = '0.00';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => '0.00'])]
    private string $totale = '0.00';

    #[ORM\Column(enumType: StatoFattura::class, length: 20, options: ['default' => 'bozza'])]
    private StatoFattura $stato = StatoFattura::BOZZA;

    /** @var Collection<int, RigaFattura> */
    #[ORM\OneToMany(targetEntity: RigaFattura::class, mappedBy: 'fattura', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $righe;

    /** Identificativo assegnato dal provider (OpenAPI) dopo l'invio a SdI. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $identificativoSdi = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

    public function __construct()
    {
        $this->righe = new ArrayCollection();
        $this->data = new \DateTimeImmutable('today');
        $this->anno = (int) $this->data->format('Y');
    }

    public function __toString(): string
    {
        return sprintf('%s/%s', $this->numero ?? '?', $this->anno);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): ?string
    {
        return $this->numero;
    }

    public function getProgressivo(): ?int
    {
        return $this->progressivo;
    }

    /** Assegna il progressivo e ne deriva la forma leggibile. */
    public function numeraCon(int $progressivo): static
    {
        $this->progressivo = $progressivo;
        $this->numero = (string) $progressivo;

        return $this;
    }

    public function getAnno(): int
    {
        return $this->anno;
    }

    public function setAnno(int $anno): static
    {
        $this->anno = $anno;

        return $this;
    }

    public function getData(): \DateTimeImmutable
    {
        return $this->data;
    }

    public function setData(\DateTimeImmutable $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function getCliente(): ?Cliente
    {
        return $this->cliente;
    }

    public function setCliente(?Cliente $cliente): static
    {
        $this->cliente = $cliente;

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

    public function getImponibile(): string
    {
        return $this->imponibile;
    }

    public function getIva(): string
    {
        return $this->iva;
    }

    public function getTotale(): string
    {
        return $this->totale;
    }

    public function getStato(): StatoFattura
    {
        return $this->stato;
    }

    public function setStato(StatoFattura $stato): static
    {
        $this->stato = $stato;

        return $this;
    }

    /** @return Collection<int, RigaFattura> */
    public function getRighe(): Collection
    {
        return $this->righe;
    }

    public function addRiga(RigaFattura $riga): static
    {
        if (!$this->righe->contains($riga)) {
            $this->righe->add($riga);
            $riga->setFattura($this);
        }

        return $this;
    }

    public function removeRiga(RigaFattura $riga): static
    {
        $this->righe->removeElement($riga);

        return $this;
    }

    public function getIdentificativoSdi(): ?string
    {
        return $this->identificativoSdi;
    }

    public function setIdentificativoSdi(?string $identificativoSdi): static
    {
        $this->identificativoSdi = $identificativoSdi;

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

    /**
     * Ricalcola imponibile, IVA e totale sommando le righe, in centesimi
     * interi per evitare errori di arrotondamento sui float (da BILLICON).
     */
    public function ricalcolaTotali(): static
    {
        $imponibileCent = 0;
        $ivaCent = 0;

        foreach ($this->righe as $riga) {
            $imponibileRigaCent = $riga->imponibileCentesimi();
            $imponibileCent += $imponibileRigaCent;
            $ivaCent += (int) round($imponibileRigaCent * (float) $riga->getAliquotaIva() / 100);
        }

        $this->imponibile = number_format($imponibileCent / 100, 2, '.', '');
        $this->iva = number_format($ivaCent / 100, 2, '.', '');
        $this->totale = number_format(($imponibileCent + $ivaCent) / 100, 2, '.', '');

        return $this;
    }
}
