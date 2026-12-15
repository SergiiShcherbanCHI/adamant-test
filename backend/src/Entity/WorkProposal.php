<?php

namespace App\Entity;

use App\Repository\WorkProposalRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WorkProposalRepository::class)]
#[ORM\Table(name: 'work_proposals')]
class WorkProposal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ChatMessage::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?ChatMessage $chatMessage = null;

    #[ORM\ManyToOne(targetEntity: ExtractionRun::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?ExtractionRun $extractionRun = null;

    #[ORM\ManyToOne(targetEntity: EstimateLine::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?EstimateLine $estimateLine = null;

    #[ORM\Column(length: 20)]
    private string $workType = 'unclassified';

    #[ORM\Column(length: 20)]
    private string $status = 'pending';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
    private string $proposedQty = '0.000';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $rawText = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $question = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: 'json')]
    private array $sourceMessageIds = [];

    public function getSourceMessageIds(): array
    {
        return $this->sourceMessageIds;
    }

    public function setSourceMessageIds(array $sourceMessageIds): static
    {
        $this->sourceMessageIds = $sourceMessageIds;

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getChatMessage(): ?ChatMessage
    {
        return $this->chatMessage;
    }

    public function setChatMessage(ChatMessage $chatMessage): static
    {
        $this->chatMessage = $chatMessage;

        return $this;
    }

    public function getExtractionRun(): ?ExtractionRun
    {
        return $this->extractionRun;
    }

    public function setExtractionRun(ExtractionRun $extractionRun): static
    {
        $this->extractionRun = $extractionRun;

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

    public function getWorkType(): string
    {
        return $this->workType;
    }

    public function setWorkType(string $workType): static
    {
        $this->workType = $workType;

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

    public function getProposedQty(): string
    {
        return $this->proposedQty;
    }

    public function setProposedQty(string $proposedQty): static
    {
        $this->proposedQty = $proposedQty;

        return $this;
    }

    public function getRawText(): ?string
    {
        return $this->rawText;
    }

    public function setRawText(?string $rawText): static
    {
        $this->rawText = $rawText;

        return $this;
    }

    public function getQuestion(): ?string
    {
        return $this->question;
    }

    public function setQuestion(?string $question): static
    {
        $this->question = $question;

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
}
