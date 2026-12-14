<?php

namespace App\Entity;

use App\Repository\ProcessedWebhookEventRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProcessedWebhookEventRepository::class)]
#[ORM\Table(name: 'processed_webhook_event')]
#[ORM\UniqueConstraint(name: 'uniq_processed_webhook_event_event_id', columns: ['event_id'])]
class ProcessedWebhookEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $eventId;

    #[ORM\Column(length: 120)]
    private string $type;

    #[ORM\Column]
    private \DateTimeImmutable $processedAt;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $payloadHash = null;

    public function __construct(string $eventId, string $type, ?\DateTimeImmutable $processedAt = null)
    {
        $this->eventId = $eventId;
        $this->type = $type;
        $this->processedAt = $processedAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEventId(): string { return $this->eventId; }
    public function getType(): string { return $this->type; }
    public function getProcessedAt(): \DateTimeImmutable { return $this->processedAt; }
}
