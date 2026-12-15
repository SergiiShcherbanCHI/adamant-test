<?php

namespace App\Entity;

use App\Repository\ActAdditionalWorkRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ActAdditionalWorkRepository::class)]
#[ORM\Table(
    name: 'act_additional_works',
    uniqueConstraints: [
        new ORM\UniqueConstraint(
            name: 'uniq_act_additional_work_confirmation',
            columns: ['act_id', 'work_confirmation_id']
        ),
    ]
)]
class ActAdditionalWork
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Act::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Act $act = null;

    #[ORM\ManyToOne(targetEntity: WorkConfirmation::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?WorkConfirmation $workConfirmation = null;

    #[ORM\Column(length: 255)]
    private ?string $description = null;

    #[ORM\Column(length: 32)]
    private ?string $unit = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
    private string $qty = '0.000';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $unitPrice = '0.00';

    #[ORM\Column(type: 'decimal', precision: 14, scale: 2)]
    private string $lineTotal = '0.00';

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

    public function getWorkConfirmation(): ?WorkConfirmation
    {
        return $this->workConfirmation;
    }

    public function setWorkConfirmation(WorkConfirmation $workConfirmation): static
    {
        $this->workConfirmation = $workConfirmation;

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
}
