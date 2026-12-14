<?php

namespace App\Entity;

use App\Repository\BookingAvailabilitySnapshotRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BookingAvailabilitySnapshotRepository::class)]
class BookingAvailabilitySnapshot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'bookingAvailabilitySnapshot', cascade: ['persist'])]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Show $show = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $fetchedAt = null;

    #[ORM\Column(length: 30)]
    private string $source = 'kota';

    /** @var Collection<int, BookingAvailabilityListing> */
    #[ORM\OneToMany(mappedBy: 'snapshot', targetEntity: BookingAvailabilityListing::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['startsAt' => 'ASC', 'platformName' => 'ASC'])]
    private Collection $listings;

    public function __construct()
    {
        $this->listings = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getShow(): ?Show { return $this->show; }
    public function setShow(Show $show): static { $this->show = $show; return $this; }
    public function getFetchedAt(): ?\DateTimeImmutable { return $this->fetchedAt; }
    public function setFetchedAt(\DateTimeImmutable $fetchedAt): static { $this->fetchedAt = $fetchedAt; return $this; }
    public function getSource(): string { return $this->source; }
    public function setSource(string $source): static { $this->source = $source; return $this; }

    /** @return Collection<int, BookingAvailabilityListing> */
    public function getListings(): Collection { return $this->listings; }

    public function addListing(BookingAvailabilityListing $listing): static
    {
        if (!$this->listings->contains($listing)) {
            $this->listings->add($listing);
            $listing->setSnapshot($this);
        }

        return $this;
    }

    public function clearListings(): void
    {
        foreach ($this->listings->toArray() as $listing) {
            $this->listings->removeElement($listing);
        }
    }
}
