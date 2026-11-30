<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Come passa il denaro: bonifico, contanti, POS, carta… Il vocabolario con cui
 * si registrano incassi e pagamenti in prima nota.
 */
#[ORM\Entity]
#[ORM\Table(name: 'contabilita_metodo')]
class MetodoPagamento
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120, unique: true)]
    #[Assert\NotBlank(message: 'Il nome del metodo è obbligatorio.')]
    private ?string $nome = null;

    public function __construct(?string $nome = null)
    {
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
}
