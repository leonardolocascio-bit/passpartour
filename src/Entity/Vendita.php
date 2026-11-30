<?php

namespace App\Entity;

use App\Enum\StatoVendita;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Pratica di vendita: nasce da un preventivo accettato e segue la pipeline
 * fino alla conclusione. Il piano pagamenti (PagamentoVendita) e i costi
 * fornitore (CostoVendita) sono entità figlie: ogni scadenza genera un
 * promemoria in Agenda, ogni riga incassata/pagata un movimento di prima nota.
 */
#[ORM\Entity]
#[ORM\Table(name: 'vendita')]
class Vendita
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    private string $titolo = '';

    #[ORM\OneToOne(targetEntity: Preventivo::class)]
    #[ORM\JoinColumn(nullable: true, unique: true, onDelete: 'SET NULL')]
    private ?Preventivo $preventivo = null;

    #[ORM\ManyToOne(targetEntity: Lead::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Lead $lead = null;

    #[ORM\ManyToOne(targetEntity: Cliente::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Cliente $cliente = null;

    #[ORM\Column(length: 20, enumType: StatoVendita::class)]
    private StatoVendita $stato = StatoVendita::APERTA;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $importoTotale = null;

    /** Costo fornitore/tour operator della pratica (quota netta). */
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $costoFornitore = null;

    /** Margine d'agenzia (markup + commissione TO); precompilato dal preventivo. */
    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $margine = null;

    /** @var Collection<int, PagamentoVendita> */
    #[ORM\OneToMany(targetEntity: PagamentoVendita::class, mappedBy: 'vendita', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['ordine' => 'ASC', 'id' => 'ASC'])]
    private Collection $righePagamento;

    /** @var Collection<int, CostoVendita> */
    #[ORM\OneToMany(targetEntity: CostoVendita::class, mappedBy: 'vendita', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['ordine' => 'ASC', 'id' => 'ASC'])]
    private Collection $righeCosto;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $conclusaIl = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->righePagamento = new ArrayCollection();
        $this->righeCosto = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitolo(): string
    {
        return $this->titolo;
    }

    public function setTitolo(string $titolo): static
    {
        $this->titolo = $titolo;

        return $this;
    }

    public function getPreventivo(): ?Preventivo
    {
        return $this->preventivo;
    }

    public function setPreventivo(?Preventivo $preventivo): static
    {
        $this->preventivo = $preventivo;

        return $this;
    }

    public function getLead(): ?Lead
    {
        return $this->lead;
    }

    public function setLead(?Lead $lead): static
    {
        $this->lead = $lead;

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

    public function getStato(): StatoVendita
    {
        return $this->stato;
    }

    public function setStato(StatoVendita $stato): static
    {
        $this->stato = $stato;
        if ($stato === StatoVendita::CONCLUSA && $this->conclusaIl === null) {
            $this->conclusaIl = new \DateTimeImmutable();
        }

        return $this;
    }

    public function getImportoTotale(): ?string
    {
        return $this->importoTotale;
    }

    public function setImportoTotale(?string $importoTotale): static
    {
        $this->importoTotale = $importoTotale;

        return $this;
    }

    public function getCostoFornitore(): ?string
    {
        return $this->costoFornitore;
    }

    public function setCostoFornitore(?string $costoFornitore): static
    {
        $this->costoFornitore = $costoFornitore;

        return $this;
    }

    public function getMargine(): ?string
    {
        return $this->margine;
    }

    public function setMargine(?string $margine): static
    {
        $this->margine = $margine;

        return $this;
    }

    /** @return Collection<int, PagamentoVendita> */
    public function getRighePagamento(): Collection
    {
        return $this->righePagamento;
    }

    public function addRigaPagamento(PagamentoVendita $riga): static
    {
        if (!$this->righePagamento->contains($riga)) {
            $this->righePagamento->add($riga);
            $riga->setVendita($this);
        }

        return $this;
    }

    public function removeRigaPagamento(PagamentoVendita $riga): static
    {
        $this->righePagamento->removeElement($riga);

        return $this;
    }

    /** @return Collection<int, CostoVendita> */
    public function getRigheCosto(): Collection
    {
        return $this->righeCosto;
    }

    public function addRigaCosto(CostoVendita $riga): static
    {
        if (!$this->righeCosto->contains($riga)) {
            $this->righeCosto->add($riga);
            $riga->setVendita($this);
        }

        return $this;
    }

    public function removeRigaCosto(CostoVendita $riga): static
    {
        $this->righeCosto->removeElement($riga);

        return $this;
    }

    /**
     * Il piano pagamenti nella forma array dell'editor JS (stesso formato
     * della vecchia colonna JSON): [{id, descrizione, importo, scadenza,
     * incassato, attivitaId}].
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPagamenti(): array
    {
        return array_map(static fn (PagamentoVendita $r): array => [
            'id' => $r->getId(),
            'descrizione' => $r->getDescrizione(),
            'importo' => $r->getImporto(),
            'scadenza' => $r->getScadenza()?->format('Y-m-d'),
            'incassato' => $r->isIncassato(),
            'attivitaId' => $r->getAttivita()?->getId(),
        ], $this->righePagamento->toArray());
    }

    /**
     * I costi fornitore nella forma array dell'editor JS: [{id, descrizione,
     * fornitoreId, imponibile, iva, scadenza, pagato}].
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCosti(): array
    {
        return array_map(static fn (CostoVendita $r): array => [
            'id' => $r->getId(),
            'descrizione' => $r->getDescrizione(),
            'fornitoreId' => $r->getFornitore()?->getId(),
            'imponibile' => $r->getImponibile(),
            'iva' => $r->getIva(),
            'scadenza' => $r->getScadenza()?->format('Y-m-d'),
            'pagato' => $r->isPagato(),
        ], $this->righeCosto->toArray());
    }

    public function totalePagamenti(): float
    {
        $totale = 0.0;
        foreach ($this->righePagamento as $r) {
            $totale += (float) $r->getImporto();
        }

        return $totale;
    }

    public function totaleIncassato(): float
    {
        $totale = 0.0;
        foreach ($this->righePagamento as $r) {
            if ($r->isIncassato()) {
                $totale += (float) $r->getImporto();
            }
        }

        return $totale;
    }

    /** Totale lordo dei costi fornitore della pratica. */
    public function totaleCosti(): float
    {
        $totale = 0.0;
        foreach ($this->righeCosto as $r) {
            $totale += $r->lordo();
        }

        return $totale;
    }

    /** Quanto è già stato pagato ai fornitori (lordo). */
    public function totaleCostiPagati(): float
    {
        $totale = 0.0;
        foreach ($this->righeCosto as $r) {
            if ($r->isPagato()) {
                $totale += $r->lordo();
            }
        }

        return $totale;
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

    public function getConclusaIl(): ?\DateTimeImmutable
    {
        return $this->conclusaIl;
    }
}
