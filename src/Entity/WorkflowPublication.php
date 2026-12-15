<?php

namespace App\Entity;

use App\Repository\WorkflowPublicationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A platform of Kota the show of a workflow can be put online on, as Kota last said it stands: chosen or not, what it
 * lacks, under way, or online at some address. The booking link of the show is made from it once the platform is online.
 */
#[ORM\Entity(repositoryClass: WorkflowPublicationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_workflow_publication_platform', columns: ['workflow_id', 'kota_platform_id'])]
class WorkflowPublication
{
    /** The states Kota gives a platform. */
    public const STATE_READY = 'ready';
    public const STATE_MISSING = 'missing';
    public const STATE_QUEUED = 'queued';
    public const STATE_RUNNING = 'running';
    public const STATE_FAILED = 'failed';
    public const STATE_LINKED = 'linked';
    public const STATE_PENDING = 'pending';
    public const STATE_ONLINE = 'online';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'publications')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Workflow $workflow = null;

    #[ORM\Column]
    private int $kotaPlatformId;

    #[ORM\Column(length: 120)]
    private string $platformName;

    #[ORM\Column]
    private bool $selected = false;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $state = null;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $missingFields = [];

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $message = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $publicUrl = null;

    /** Whether Kota only simulates what it sends to the platform. */
    #[ORM\Column]
    private bool $dryRun = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastCheckedAt = null;

    /** The booking link made once the platform was online: it is made once, whatever the number of times Kota is asked. */
    #[ORM\OneToOne(cascade: ['persist'])]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?LinkItem $linkItem = null;

    public function __construct(Workflow $workflow, int $kotaPlatformId, string $platformName)
    {
        $this->workflow = $workflow;
        $this->kotaPlatformId = $kotaPlatformId;
        $this->platformName = $platformName;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWorkflow(): ?Workflow
    {
        return $this->workflow;
    }

    public function getKotaPlatformId(): int
    {
        return $this->kotaPlatformId;
    }

    public function getPlatformName(): string
    {
        return $this->platformName;
    }

    public function isSelected(): bool
    {
        return $this->selected;
    }

    public function setSelected(bool $selected): static
    {
        $this->selected = $selected;

        return $this;
    }

    public function getState(): ?string
    {
        return $this->state;
    }

    /** @return list<string> */
    public function getMissingFields(): array
    {
        return $this->missingFields;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getPublicUrl(): ?string
    {
        return $this->publicUrl;
    }

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    public function getLastCheckedAt(): ?\DateTimeImmutable
    {
        return $this->lastCheckedAt;
    }

    public function getLinkItem(): ?LinkItem
    {
        return $this->linkItem;
    }

    public function setLinkItem(?LinkItem $linkItem): static
    {
        $this->linkItem = $linkItem;

        return $this;
    }

    /**
     * @param list<string> $missingFields
     */
    public function record(string $platformName, string $state, array $missingFields, ?string $message, ?string $publicUrl, bool $dryRun, ?\DateTimeImmutable $now = null): static
    {
        $this->platformName = $platformName;
        $this->state = $state;
        $this->missingFields = $missingFields;
        $this->message = $message;
        $this->publicUrl = $publicUrl;
        $this->dryRun = $dryRun;
        $this->lastCheckedAt = $now ?? new \DateTimeImmutable();

        return $this;
    }

    /** Whether Kota can be asked to put the show on this platform now. */
    public function isDiffusable(): bool
    {
        return in_array($this->state, [self::STATE_READY, self::STATE_FAILED], true);
    }

    /** Created on the platform: nothing is left to ask of it, whatever the public sees. */
    public function isOnPlatform(): bool
    {
        return in_array($this->state, [self::STATE_LINKED, self::STATE_PENDING, self::STATE_ONLINE], true);
    }

    public function isUnderWay(): bool
    {
        return in_array($this->state, [self::STATE_QUEUED, self::STATE_RUNNING], true);
    }

    public function isOnline(): bool
    {
        return self::STATE_ONLINE === $this->state;
    }
}
