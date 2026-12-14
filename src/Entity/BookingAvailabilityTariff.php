<?php

namespace App\Entity;

use App\Repository\BookingAvailabilityTariffRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BookingAvailabilityTariffRepository::class)]
class BookingAvailabilityTariff
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'tariffs')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?BookingAvailabilityListing $listing = null;

    #[ORM\Column(length: 120)]
    private string $tariffKey = '';

    #[ORM\Column(length: 255)]
    private string $label = '';

    #[ORM\Column(nullable: true)]
    private ?int $sold = null;

    #[ORM\Column(nullable: true)]
    private ?int $quota = null;

    #[ORM\Column]
    private int $position = 0;

    public function getId(): ?int { return $this->id; }
    public function getListing(): ?BookingAvailabilityListing { return $this->listing; }
    public function setListing(?BookingAvailabilityListing $listing): static { $this->listing = $listing; return $this; }
    public function getTariffKey(): string { return $this->tariffKey; }
    public function setTariffKey(string $tariffKey): static { $this->tariffKey = $tariffKey; return $this; }
    public function getLabel(): string { return $this->label; }
    public function setLabel(string $label): static { $this->label = $label; return $this; }
    public function getSold(): ?int { return $this->sold; }
    public function setSold(?int $sold): static { $this->sold = $sold; return $this; }
    public function getQuota(): ?int { return $this->quota; }
    public function setQuota(?int $quota): static { $this->quota = $quota; return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }
}
