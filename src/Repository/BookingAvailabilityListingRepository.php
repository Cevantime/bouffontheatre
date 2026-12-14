<?php

namespace App\Repository;

use App\Entity\BookingAvailabilityListing;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<BookingAvailabilityListing> */
class BookingAvailabilityListingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BookingAvailabilityListing::class);
    }
}
