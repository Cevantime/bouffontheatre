<?php

namespace App\Repository;

use App\Entity\BookingAvailabilityTariff;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<BookingAvailabilityTariff> */
class BookingAvailabilityTariffRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BookingAvailabilityTariff::class);
    }
}
