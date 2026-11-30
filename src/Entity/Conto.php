<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Conto dell'agenzia (banca o cassa). Il saldo iniziale, facoltativo, è quanto
 * c'era sul conto al giorno indicato prima dei movimenti registrati nel CRM:
 * entra nel saldo del conto, non nelle entrate.
 */
#[ORM\Entity]
#[ORM\Table(name: 'contabilita_conto')]
class Conto
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Il nome del conto è obbligatorio.')]
    private ?string $nome = null;

    #[ORM\Column(length: 34, nullable: true)]
    private ?string $iban = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $saldoIniziale = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $saldoInizialeAl = null;

    public function __toString(): string
    {
        return $this->nome ?? '—';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNome(): ?string
    {
        return $this->nome;
    }

    public function setNome(string $nome): static
    {
        $this->nome = $nome;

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

    public function getSaldoIniziale(): ?string
    {
        return $this->saldoIniziale;
    }

    public function getSaldoInizialeAl(): ?\DateTimeImmutable
    {
        return $this->saldoInizialeAl;
    }

    public function setSaldoIniziale(?string $importo, ?\DateTimeImmutable $al): static
    {
        $this->saldoIniziale = null !== $importo && '' !== $importo ? number_format((float) $importo, 2, '.', '') : null;
        $this->saldoInizialeAl = null !== $this->saldoIniziale ? $al : null;

        return $this;
    }

    /** Il saldo iniziale che vale al giorno indicato (0 se manca o è successivo). */
    public function saldoInizialeAlGiorno(\DateTimeImmutable $giorno): float
    {
        if (null === $this->saldoIniziale || (null !== $this->saldoInizialeAl && $this->saldoInizialeAl > $giorno)) {
            return 0.0;
        }

        return (float) $this->saldoIniziale;
    }
}
