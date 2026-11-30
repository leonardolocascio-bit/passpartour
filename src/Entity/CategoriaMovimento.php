<?php

namespace App\Entity;

use App\Enum\TipoMovimento;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Voce del piano dei conti dell'agenzia, con il suo verso: una categoria di
 * entrata (incassi pratiche, commissioni…) o di uscita (fornitori, sede,
 * marketing…). Un solo livello: basta per l'analitica di un'agenzia viaggi.
 */
#[ORM\Entity]
#[ORM\Table(name: 'contabilita_categoria')]
#[ORM\UniqueConstraint(columns: ['tipo', 'nome'])]
class CategoriaMovimento
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Il nome della categoria è obbligatorio.')]
    private ?string $nome = null;

    #[ORM\Column(enumType: TipoMovimento::class, length: 20)]
    private TipoMovimento $tipo = TipoMovimento::PAGAMENTO;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $ordine = 0;

    public function __construct(?TipoMovimento $tipo = null, ?string $nome = null)
    {
        if (null !== $tipo) {
            $this->tipo = $tipo;
        }
        $this->nome = $nome;
    }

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

    public function getTipo(): TipoMovimento
    {
        return $this->tipo;
    }

    public function setTipo(TipoMovimento $tipo): static
    {
        $this->tipo = $tipo;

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
