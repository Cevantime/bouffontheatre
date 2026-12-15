<?php

namespace App\Service;

use App\Entity\ProcessedWebhookEvent;
use App\Repository\ProcessedWebhookEventRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class KotaWebhookHandler
{
    public function __construct(
        private readonly ProcessedWebhookEventRepository $processed,
        private readonly KotaAvailabilitySynchronizer $synchronizer,
        private readonly WorkflowPublicationService $publications,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $event
     * @return array{handled: bool, reason: string}
     */
    public function handle(array $event): array
    {
        $eventId = isset($event['id']) && is_string($event['id']) ? $event['id'] : null;
        $type = isset($event['type']) && is_string($event['type']) ? $event['type'] : null;
        if (null === $eventId || '' === $eventId || null === $type) {
            return ['handled' => false, 'reason' => 'invalid_payload'];
        }

        if (null !== $this->processed->findOneByEventId($eventId)) {
            return ['handled' => false, 'reason' => 'duplicate'];
        }

        $this->em->persist(new ProcessedWebhookEvent($eventId, $type));
        $this->em->flush();

        $data = is_array($event['data'] ?? null) ? $event['data'] : [];

        try {
            match ($type) {
                'platform.sync.succeeded', 'platform.sync.failed' => $this->handleSyncEvent($data),
                'incident.opened', 'incident.resolved' => $this->handleIncidentEvent($data),
                'show.diffusion.succeeded', 'show.diffusion.failed' => $this->handleDiffusionEvent($data),
                default => $this->logger->info('Ignoring Kota webhook event type {type}.', ['type' => $type, 'eventId' => $eventId]),
            };
        } catch (\Throwable $e) {
            // Event is already marked processed to keep idempotence; log for manual recovery.
            $this->logger->error('Kota webhook {eventId} ({type}) processing failed: {error}', [
                'eventId' => $eventId,
                'type' => $type,
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);

            return ['handled' => false, 'reason' => 'processing_error'];
        }

        return ['handled' => true, 'reason' => 'ok'];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function handleSyncEvent(array $data): void
    {
        $showIds = is_array($data['showIds'] ?? null) ? $data['showIds'] : [];
        $synced = 0;
        foreach ($showIds as $kotaShowId) {
            if (!is_numeric($kotaShowId)) {
                continue;
            }
            $snapshot = $this->synchronizer->syncByKotaShowId((int) $kotaShowId);
            if (null !== $snapshot) {
                ++$synced;
            }
        }

        if ([] === $showIds) {
            // No specific show scope: refresh everything (safe fallback).
            $this->synchronizer->syncAll();
        }

        $this->logger->info('Kota webhook sync processed ({count} show(s) refreshed).', ['count' => $synced]);
    }

    /**
     * A diffusion asked for by a workflow is over: its platforms are read again, so that the states and the links show.
     *
     * @param array<string, mixed> $data
     */
    private function handleDiffusionEvent(array $data): void
    {
        if (!is_numeric($data['showId'] ?? null)) {
            return;
        }

        $refreshed = $this->publications->refreshByKotaShowId((int) $data['showId']);
        $this->logger->info('Kota diffusion webhook processed ({count} workflow(s) refreshed).', ['count' => $refreshed]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function handleIncidentEvent(array $data): void
    {
        // Incident affects a platform; refresh all mapped shows so platform status badges update.
        $this->synchronizer->syncAll();
        $this->logger->info('Kota incident webhook processed, snapshots refreshed.', [
            'platformId' => $data['platformId'] ?? null,
            'status' => $data['status'] ?? null,
        ]);
    }
}
