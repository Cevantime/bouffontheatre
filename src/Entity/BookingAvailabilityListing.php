<?php

namespace App\Entity;

use App\Repository\BookingAvailabilityListingRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BookingAvailabilityListingRepository::class)]
class BookingAvailabilityListing
{
    public const STATUS_OK = 'ok';
    public const STATUS_KO = 'ko';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'listings')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?BookingAvailabilitySnapshot $snapshot = null;

    #[ORM\Column(length: 120)]
    private string $platformName = '';

    #[ORM\Column(nullable: true)]
    private ?int $kotaPlatformId = null;

    #[ORM\Column(nullable: true)]
    private ?int $kotaPerformanceId = null;

    #[ORM\Column(nullable: true)]
    private ?int $kotaListingId = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $capacity = null;

    #[ORM\Column(nullable: true)]
    private ?int $sold = null;

    #[ORM\Column(nullable: true)]
    private ?int $remaining = null;

    #[ORM\Column]
    private bool $overbooked = false;

    #[ORM\Column(length: 10)]
    private string $platformStatus = self::STATUS_OK;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $platformLastSyncAt = null;

    #[ORM\Column]
    private int $position = 0;

    /** @var Collection<int, BookingAvailabilityTariff> */
    #[ORM\OneToMany(mappedBy: 'listing', targetEntity: BookingAvailabilityTariff::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'label' => 'ASC'])]
    private Collection $tariffs;

    public function __construct()
    {
        $this->tariffs = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getSnapshot(): ?BookingAvailabilitySnapshot { return $this->snapshot; }
    public function setSnapshot(?BookingAvailabilitySnapshot $snapshot): static { $this->snapshot = $snapshot; return $this; }
    public function getPlatformName(): string { return $this->platformName; }
    public function setPlatformName(string $platformName): static { $this->platformName = $platformName; return $this; }
    public function getKotaPlatformId(): ?int { return $this->kotaPlatformId; }
    public function setKotaPlatformId(?int $kotaPlatformId): static { $this->kotaPlatformId = $kotaPlatformId; return $this; }
    public function getKotaPerformanceId(): ?int { return $this->kotaPerformanceId; }
    public function setKotaPerformanceId(?int $kotaPerformanceId): static { $this->kotaPerformanceId = $kotaPerformanceId; return $this; }
    public function getKotaListingId(): ?int { return $this->kotaListingId; }
    public function setKotaListingId(?int $kotaListingId): static { $this->kotaListingId = $kotaListingId; return $this; }
    public function getStartsAt(): ?\DateTimeImmutable { return $this->startsAt; }
    public function setStartsAt(\DateTimeImmutable $startsAt): static { $this->startsAt = $startsAt; return $this; }
    public function getCapacity(): ?int { return $this->capacity; }
    public function setCapacity(?int $capacity): static { $this->capacity = $capacity; return $this; }
    public function getSold(): ?int { return $this->sold; }
    public function setSold(?int $sold): static { $this->sold = $sold; return $this; }
    public function getRemaining(): ?int { return $this->remaining; }
    public function setRemaining(?int $remaining): static { $this->remaining = $remaining; return $this; }
    public function isOverbooked(): bool { return $this->overbooked; }
    public function setOverbooked(bool $overbooked): static { $this->overbooked = $overbooked; return $this; }
    public function getPlatformStatus(): string { return $this->platformStatus; }
    public function setPlatformStatus(string $platformStatus): static { $this->platformStatus = $platformStatus; return $this; }
    public function getPlatformLastSyncAt(): ?\DateTimeImmutable { return $this->platformLastSyncAt; }
    public function setPlatformLastSyncAt(?\DateTimeImmutable $platformLastSyncAt): static { $this->platformLastSyncAt = $platformLastSyncAt; return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }

    /** @return Collection<int, BookingAvailabilityTariff> */
    public function getTariffs(): Collection { return $this->tariffs; }

    public function addTariff(BookingAvailabilityTariff $tariff): static
    {
        if (!$this->tariffs->contains($tariff)) {
            $this->tariffs->add($tariff);
            $tariff->setListing($this);
        }

        return $this;
    }
}
