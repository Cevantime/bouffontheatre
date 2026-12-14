<?php

namespace App\Repository;

use App\Entity\BookingAvailabilitySnapshot;
use App\Entity\Show;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<BookingAvailabilitySnapshot> */
class BookingAvailabilitySnapshotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BookingAvailabilitySnapshot::class);
    }

    public function findOneByShow(Show $show): ?BookingAvailabilitySnapshot
    {
        return $this->findOneBy(['show' => $show]);
    }
}
