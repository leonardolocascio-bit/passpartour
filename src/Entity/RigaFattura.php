<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Riga di dettaglio di una fattura (linea DettaglioLinee in FatturaPA).
 * Per il regime 74-ter l'aliquota è 0 con natura N5 (regime del margine);
 * per l'intermediazione è l'aliquota ordinaria senza natura.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fattura_riga')]
class RigaFattura
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Fattura::class, inversedBy: 'righe')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Fattura $fattura = null;

    #[ORM\Column(length: 255)]
    private string $descrizione = '';

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, options: ['default' => '1.00'])]
    private string $quantita = '1.00';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => '0.00'])]
    private string $prezzoUnitario = '0.00';

    /** Aliquota IVA in percentuale (es. 22.00); 0 con una natura per le esenti. */
    #[ORM\Column(type: 'decimal', precision: 5, scale: 2, options: ['default' => '0.00'])]
    private string $aliquotaIva = '0.00';

    /** Natura dell'operazione a IVA zero (N1…N7); per il 74-ter è N5. */
    #[ORM\Column(length: 4, nullable: true)]
    private ?string $natura = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getDescrizione(): string
    {
        return $this->descrizione;
    }

    public function setDescrizione(string $descrizione): static
    {
        $this->descrizione = $descrizione;

        return $this;
    }

    public function getQuantita(): string
    {
        return $this->quantita;
    }

    public function setQuantita(string $quantita): static
    {
        $this->quantita = $quantita;

        return $this;
    }

    public function getPrezzoUnitario(): string
    {
        return $this->prezzoUnitario;
    }

    public function setPrezzoUnitario(string $prezzoUnitario): static
    {
        $this->prezzoUnitario = $prezzoUnitario;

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

    public function getNatura(): ?string
    {
        return $this->natura;
    }

    public function setNatura(?string $natura): static
    {
        $this->natura = $natura ?: null;

        return $this;
    }

    /** Imponibile della riga (quantità × prezzo) in centesimi interi. */
    public function imponibileCentesimi(): int
    {
        return (int) round((float) $this->quantita * (float) $this->prezzoUnitario * 100);
    }

    /** Imponibile della riga come stringa decimale "xxxx.xx". */
    public function getImponibileRiga(): string
    {
        return number_format($this->imponibileCentesimi() / 100, 2, '.', '');
    }
}
