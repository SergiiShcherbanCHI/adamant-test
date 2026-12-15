<?php

namespace App\Entity;

use App\Repository\WorkConfirmationRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WorkConfirmationRepository::class)]
#[ORM\Table(name: 'work_confirmations')]
class WorkConfirmation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: WorkProposal::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private ?WorkProposal $proposal = null;

    #[ORM\ManyToOne(targetEntity: EstimateLine::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?EstimateLine $estimateLine = null;

    #[ORM\Column(length: 255)]
    private ?string $description = null;

    #[ORM\Column(length: 32)]
    private ?string $unit = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
    private string $qty = '0.000';

    #[ORM\Column(type: 'datetime_immutable')]
    private ?\DateTimeImmutable $confirmedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProposal(): ?WorkProposal
    {
        return $this->proposal;
    }

    public function setProposal(WorkProposal $proposal): static
    {
        $this->proposal = $proposal;

        return $this;
    }

    public function getEstimateLine(): ?EstimateLine
    {
        return $this->estimateLine;
    }

    public function setEstimateLine(?EstimateLine $estimateLine): static
    {
        $this->estimateLine = $estimateLine;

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

    public function getConfirmedAt(): ?\DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function setConfirmedAt(\DateTimeImmutable $confirmedAt): static
    {
        $this->confirmedAt = $confirmedAt;

        return $this;
    }
}
