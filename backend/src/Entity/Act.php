<?php

namespace App\Entity;

use App\Repository\ActRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ActRepository::class)]
#[ORM\Table(name: 'acts')]
class Act
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Estimate::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Estimate $estimate = null;

    #[ORM\Column(unique: true)]
    private ?int $number = null;

    #[ORM\Column(length: 20)]
    private string $status = 'draft';

    #[ORM\Column(type: 'date_immutable')]
    private ?\DateTimeImmutable $periodFrom = null;

    #[ORM\Column(type: 'date_immutable')]
    private ?\DateTimeImmutable $periodTo = null;

    #[ORM\Column(type: 'decimal', precision: 14, scale: 2)]
    private string $subtotal = '0.00';

    #[ORM\Column(type: 'decimal', precision: 5, scale: 4)]
    private string $vatRate = '0.2000';

    #[ORM\Column(type: 'decimal', precision: 14, scale: 2)]
    private string $vatAmount = '0.00';

    #[ORM\Column(type: 'decimal', precision: 14, scale: 2)]
    private string $total = '0.00';

    #[ORM\Column(type: 'datetime_immutable')]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $approvedAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\OneToMany(
        targetEntity: ActLine::class,
        mappedBy: 'act',
        cascade: ['persist'],
        orphanRemoval: true
    )]
    private Collection $lines;

    #[ORM\OneToMany(
        targetEntity: ActAdditionalWork::class,
        mappedBy: 'act',
        cascade: ['persist'],
        orphanRemoval: true
    )]
    private Collection $additionalWorks;

    public function __construct()
    {
        $this->lines = new ArrayCollection();
        $this->additionalWorks = new ArrayCollection();
    }

    /**
     * @return Collection<int, ActLine>
     */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    /**
     * @return Collection<int, ActAdditionalWork>
     */
    public function getAdditionalWorks(): Collection
    {
        return $this->additionalWorks;
    }

    public function addAdditionalWork(ActAdditionalWork $work): static
    {
        if (!$this->additionalWorks->contains($work)) {
            $this->additionalWorks->add($work);
            $work->setAct($this);
        }

        return $this;
    }

    public function addLine(ActLine $line): static
    {
        if (!$this->lines->contains($line)) {
            $this->lines->add($line);
            $line->setAct($this);
        }

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEstimate(): ?Estimate
    {
        return $this->estimate;
    }

    public function setEstimate(Estimate $estimate): static
    {
        $this->estimate = $estimate;

        return $this;
    }

    public function getNumber(): ?int
    {
        return $this->number;
    }

    public function setNumber(int $number): static
    {
        $this->number = $number;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getPeriodFrom(): ?\DateTimeImmutable
    {
        return $this->periodFrom;
    }

    public function setPeriodFrom(\DateTimeImmutable $periodFrom): static
    {
        $this->periodFrom = $periodFrom;

        return $this;
    }

    public function getPeriodTo(): ?\DateTimeImmutable
    {
        return $this->periodTo;
    }

    public function setPeriodTo(\DateTimeImmutable $periodTo): static
    {
        $this->periodTo = $periodTo;

        return $this;
    }

    public function getSubtotal(): string
    {
        return $this->subtotal;
    }

    public function setSubtotal(string $subtotal): static
    {
        $this->subtotal = $subtotal;

        return $this;
    }

    public function getVatRate(): string
    {
        return $this->vatRate;
    }

    public function setVatRate(string $vatRate): static
    {
        $this->vatRate = $vatRate;

        return $this;
    }

    public function getVatAmount(): string
    {
        return $this->vatAmount;
    }

    public function setVatAmount(string $vatAmount): static
    {
        $this->vatAmount = $vatAmount;

        return $this;
    }

    public function getTotal(): string
    {
        return $this->total;
    }

    public function setTotal(string $total): static
    {
        $this->total = $total;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getSentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function setSentAt(?\DateTimeImmutable $sentAt): static
    {
        $this->sentAt = $sentAt;

        return $this;
    }

    public function getApprovedAt(): ?\DateTimeImmutable
    {
        return $this->approvedAt;
    }

    public function setApprovedAt(?\DateTimeImmutable $approvedAt): static
    {
        $this->approvedAt = $approvedAt;

        return $this;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function setCancelledAt(?\DateTimeImmutable $cancelledAt): static
    {
        $this->cancelledAt = $cancelledAt;

        return $this;
    }
}
