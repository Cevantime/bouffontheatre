<?php

namespace App\Service;

use App\Entity\BookingAvailabilityListing;
use App\Entity\BookingAvailabilitySnapshot;
use App\Entity\BookingAvailabilityTariff;
use App\Entity\Show;
use App\Kota\KotaClient;
use App\Repository\BookingAvailabilitySnapshotRepository;
use App\Repository\ShowRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class KotaAvailabilitySynchronizer
{
    public function __construct(
        private readonly KotaClient $kota,
        private readonly BookingAvailabilitySnapshotRepository $snapshots,
        private readonly ShowRepository $shows,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function syncShow(Show $show): ?BookingAvailabilitySnapshot
    {
        $kotaShowId = $show->getKotaShowId();
        if (null === $kotaShowId || !$this->kota->isConfigured()) {
            return null;
        }

        $platformStatuses = $this->fetchPlatformStatuses();

        $showData = $this->kota->getShow($kotaShowId);
        $performances = is_array($showData['performances'] ?? null) ? $showData['performances'] : [];

        $snapshot = $this->snapshots->findOneByShow($show);
        if (null === $snapshot) {
            $snapshot = new BookingAvailabilitySnapshot();
            $snapshot->setShow($show);
            $this->em->persist($snapshot);
            $show->setBookingAvailabilitySnapshot($snapshot);
        }

        $snapshot->setFetchedAt(new \DateTimeImmutable());
        $snapshot->setSource('kota');
        $snapshot->clearListings();
        $this->em->flush(); // orphan removal removes old listings/tariffs

        $position = 0;
        foreach ($performances as $performanceSummary) {
            $performanceId = $this->int($performanceSummary['id'] ?? null);
            if (null === $performanceId) {
                continue;
            }

            $performance = $this->kota->getPerformance($performanceId);
            $startsAt = $this->parseDate($performance['startsAt'] ?? $performanceSummary['startsAt'] ?? null);
            if (null === $startsAt) {
                continue;
            }

            $listings = is_array($performance['listings'] ?? null) ? $performance['listings'] : [];
            foreach ($listings as $listingData) {
                $platform = is_array($listingData['platform'] ?? null) ? $listingData['platform'] : [];
                $platformId = $this->int($platform['id'] ?? null);
                $platformName = (string) ($platform['name'] ?? 'Billeterie');
                $status = $platformStatuses[$platformId ?? 0] ?? ['status' => BookingAvailabilityListing::STATUS_OK, 'lastSyncAt' => null];

                $listing = new BookingAvailabilityListing();
                $listing->setPlatformName($platformName);
                $listing->setKotaPlatformId($platformId);
                $listing->setKotaPerformanceId($performanceId);
                $listing->setKotaListingId($this->int($listingData['id'] ?? null));
                $listing->setStartsAt($startsAt);
                $listing->setCapacity($this->int($performance['capacity'] ?? null));
                $listing->setSold($this->int($listingData['sold'] ?? $performance['sold'] ?? null));
                $listing->setRemaining($this->int($performance['remaining'] ?? null));
                $listing->setOverbooked((bool) ($performance['overbooked'] ?? false));
                $listing->setPlatformStatus($status['status']);
                $listing->setPlatformLastSyncAt($status['lastSyncAt']);
                $listing->setPosition($position++);
                $snapshot->addListing($listing);

                $tariffPosition = 0;
                $quotas = is_array($listingData['quotas'] ?? null) ? $listingData['quotas'] : [];
                foreach ($quotas as $quota) {
                    $tariff = new BookingAvailabilityTariff();
                    $tariff->setTariffKey((string) ($quota['key'] ?? ''));
                    $tariff->setLabel((string) ($quota['label'] ?? $quota['key'] ?? 'Tarif'));
                    $tariff->setSold($this->int($quota['sold'] ?? null));
                    $tariff->setQuota($this->int($quota['wanted'] ?? $quota['current'] ?? $quota['cap'] ?? null));
                    $tariff->setPosition($tariffPosition++);
                    $listing->addTariff($tariff);
                }
            }
        }

        $this->em->flush();
        $this->logger->info('Kota availability snapshot refreshed for show {show} (kota #{kotaShowId}).', [
            'show' => $show->getName(),
            'kotaShowId' => $kotaShowId,
            'performances' => count($performances),
        ]);

        return $snapshot;
    }

    /** @return int */
    public function syncAll(bool $onlyUpcoming = true): int
    {
        $count = 0;
        $shows = $onlyUpcoming
            ? $this->shows->findMappedWithUpcomingPerformances()
            : $this->shows->findAll();

        foreach ($shows as $show) {
            if (!$show instanceof Show || null === $show->getKotaShowId()) {
                continue;
            }
            try {
                $this->syncShow($show);
                ++$count;
            } catch (\Throwable $e) {
                $this->logger->error('Kota sync failed for show {show}: {error}', [
                    'show' => $show->getName(),
                    'error' => $e->getMessage(),
                    'exception' => $e,
                ]);
            }
        }

        return $count;
    }

    public function syncByKotaShowId(int $kotaShowId): ?BookingAvailabilitySnapshot
    {
        $show = $this->shows->findOneBy(['kotaShowId' => $kotaShowId]);
        if (!$show instanceof Show) {
            $this->logger->info('No local show mapped to Kota show #{id}.', ['id' => $kotaShowId]);

            return null;
        }

        return $this->syncShow($show);
    }

    /**
     * @return array<int, array{status: string, lastSyncAt: ?\DateTimeImmutable}>
     */
    private function fetchPlatformStatuses(): array
    {
        $map = [];
        try {
            $payload = $this->kota->getPlatforms();
            $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
            foreach ($items as $item) {
                $id = $this->int($item['id'] ?? null);
                if (null === $id) {
                    continue;
                }
                $health = is_array($item['health'] ?? null) ? $item['health'] : [];
                $healthStatus = (string) ($health['status'] ?? 'healthy');
                $status = in_array($healthStatus, ['broken', 'silent', 'suspected'], true)
                    ? BookingAvailabilityListing::STATUS_KO
                    : BookingAvailabilityListing::STATUS_OK;
                $lastSyncAt = $this->parseDate($item['lastSuccessfulSyncAt'] ?? $health['lastSuccessAt'] ?? null);
                $map[$id] = ['status' => $status, 'lastSyncAt' => $lastSyncAt];
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Unable to fetch Kota platform statuses: {error}', ['error' => $e->getMessage()]);
        }

        return $map;
    }

    private function parseDate(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || '' === trim($value)) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
