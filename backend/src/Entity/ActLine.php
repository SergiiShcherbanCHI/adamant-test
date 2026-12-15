<?php

namespace App\Entity;

use App\Repository\ActLineRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ActLineRepository::class)]
#[ORM\Table(name: 'act_lines')]
class ActLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Act::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Act $act = null;

    #[ORM\ManyToOne(targetEntity: EstimateLine::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?EstimateLine $estimateLine = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
    private string $qty = '0.000';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $unitPrice = '0.00';

    #[ORM\Column(type: 'decimal', precision: 14, scale: 2)]
    private string $lineTotal = '0.00';

    #[ORM\Column(length: 255)]
    private ?string $description = null;

    #[ORM\Column(length: 32)]
    private ?string $unit = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAct(): ?Act
    {
        return $this->act;
    }

    public function setAct(Act $act): static
    {
        $this->act = $act;

        return $this;
    }

    public function getEstimateLine(): ?EstimateLine
    {
        return $this->estimateLine;
    }

    public function setEstimateLine(EstimateLine $estimateLine): static
    {
        $this->estimateLine = $estimateLine;

        return $this;
    }

    public function getQty(): string
    {
        return $this->qty;
    }

    public function setQty(string $qty): static
    {
        $this->qty = $qty;

        return $this;
    }

    public function getUnitPrice(): string
    {
        return $this->unitPrice;
    }

    public function setUnitPrice(string $unitPrice): static
    {
        $this->unitPrice = $unitPrice;

        return $this;
    }

    public function getLineTotal(): string
    {
        return $this->lineTotal;
    }

    public function setLineTotal(string $lineTotal): static
    {
        $this->lineTotal = $lineTotal;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function setUnit(string $unit): static
    {
        $this->unit = $unit;

        return $this;
    }
}
