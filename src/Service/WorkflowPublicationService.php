<?php

namespace App\Service;

use App\Entity\Link;
use App\Entity\LinkItem;
use App\Entity\Show;
use App\Entity\Workflow;
use App\Entity\WorkflowPublication;
use App\Kota\KotaApiException;
use App\Kota\KotaClient;
use App\Repository\ShowRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Puts the show of a workflow online on the platforms of Kota, and brings back the booking links once it is there.
 *
 * The show is first created in Kota from the site (once), with its sessions. Kota then says, platform by platform, what
 * is missing to create the show there, whether it is under way, and at which address it is online. Nothing is created
 * on a platform before the user asks; a booking link is made once, when its platform is online.
 */
class WorkflowPublicationService
{
    public function __construct(
        private readonly KotaClient $kota,
        private readonly EntityManagerInterface $em,
        private readonly ShowRepository $shows,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Where the show is completed in Kota, once Kota knows it. */
    public function kotaEditUrl(Workflow $workflow): ?string
    {
        $id = $workflow->getAssociatedShow()?->getKotaShowId();

        return null === $id ? null : $this->kota->showEditUrl($id);
    }

    public function isAvailable(): bool
    {
        return $this->kota->isConfigured();
    }

    /**
     * Makes sure the show exists in Kota (creating it from the site the first time), reads what each platform says about
     * it, and makes the booking links of the platforms that are online.
     *
     * @param bool $syncPerformances whether the sessions of the site are read again into Kota (the ones Kota lacks are added)
     *
     * @return list<string> what the user should know
     *
     * @throws KotaApiException
     */
    public function refresh(Workflow $workflow, bool $syncPerformances = true): array
    {
        $show = $workflow->getAssociatedShow();
        $notes = [];

        if (null === $show->getKotaShowId()) {
            $answer = $this->kota->bootstrapShow($this->sourcePlatformId(), (int) $show->getId());
            $id = $answer['show']['id'] ?? null;
            if (!is_int($id)) {
                throw new KotaApiException('Kota n\'a pas donné l\'identifiant du spectacle créé.');
            }
            $show->setKotaShowId($id);
            $this->em->flush();
            $notes = $this->performanceNotes($answer['performances'] ?? []);
        } elseif ($syncPerformances) {
            $notes = $this->performanceNotes($this->kota->importPerformances($show->getKotaShowId(), $this->sourcePlatformId()));
        }

        $this->record($workflow, $this->kota->getShowDiffusion($show->getKotaShowId()));
        $this->makeLinks($workflow);
        $this->em->flush();

        return $notes;
    }

    /** Whether what is chosen can be sent to Kota now: something is chosen, and all of it is ready (as Kota last said). */
    public function canPublish(Workflow $workflow): bool
    {
        $chosen = array_filter($workflow->getPublications()->toArray(), static fn (WorkflowPublication $p): bool => $p->isSelected() && !$p->isOnPlatform());

        return [] !== $chosen && [] === array_filter($chosen, static fn (WorkflowPublication $p): bool => !$p->isDiffusable());
    }

    /**
     * @param list<int> $kotaPlatformIds the platforms the user chose; the ones the show is already on stay as they are
     */
    public function select(Workflow $workflow, array $kotaPlatformIds): void
    {
        foreach ($workflow->getPublications() as $publication) {
            $publication->setSelected(in_array($publication->getKotaPlatformId(), $kotaPlatformIds, true) && !$publication->isOnPlatform());
        }
        $this->em->flush();
    }

    /**
     * Asks Kota to create the show, then its sessions, on the platforms that were chosen. Everything chosen must be ready
     * when Kota is asked: nothing is sent to some of them while others still lack something.
     *
     * @return int the number of platforms Kota was asked to create the show on
     *
     * @throws KotaApiException
     * @throws \DomainException when what was chosen cannot be diffused yet
     */
    public function publish(Workflow $workflow): int
    {
        $this->refresh($workflow);

        $chosen = array_filter($workflow->getPublications()->toArray(), static fn (WorkflowPublication $p): bool => $p->isSelected() && !$p->isOnPlatform());
        if ([] === $chosen) {
            throw new \DomainException('Choisissez au moins une plateforme sur laquelle le spectacle n\'est pas déjà.');
        }
        $notReady = array_filter($chosen, static fn (WorkflowPublication $p): bool => !$p->isDiffusable());
        if ([] !== $notReady) {
            throw new \DomainException(sprintf('Le spectacle ne peut pas encore être diffusé sur : %s.', implode(', ', array_map(static fn (WorkflowPublication $p): string => $p->getPlatformName(), $notReady))));
        }

        $ids = array_values(array_map(static fn (WorkflowPublication $p): int => $p->getKotaPlatformId(), $chosen));
        $this->kota->diffuseShow((int) $workflow->getAssociatedShow()->getKotaShowId(), $ids);
        $this->refresh($workflow, false);

        return count($ids);
    }

    /** Kota said a diffusion is over: the workflows of the show are brought up to date. Nothing here may fail the webhook. */
    public function refreshByKotaShowId(int $kotaShowId): int
    {
        $refreshed = 0;
        foreach ($this->shows->findBy(['kotaShowId' => $kotaShowId]) as $show) {
            foreach ($show->getWorkflows() as $workflow) {
                if ($workflow->isClosed() || $workflow->getPublications()->isEmpty()) {
                    continue;
                }
                try {
                    $this->refresh($workflow, false);
                    ++$refreshed;
                } catch (\Throwable $e) {
                    $this->logger->error('Workflow {workflow} : mise à jour depuis Kota impossible : {error}', ['workflow' => $workflow->getId(), 'error' => $e->getMessage(), 'exception' => $e]);
                }
            }
        }

        return $refreshed;
    }

    private function sourcePlatformId(): int
    {
        return $this->kota->findSourcePlatformId() ?? throw new KotaApiException('Kota n\'a aucune plateforme « site du théâtre » : ajoutez-la dans Kota.');
    }

    /**
     * @param array<string, mixed> $performances
     *
     * @return list<string>
     */
    private function performanceNotes(array $performances): array
    {
        $notes = [];
        if (is_numeric($performances['created'] ?? null) && (int) $performances['created'] > 0) {
            $notes[] = sprintf('%d séance(s) ajoutée(s) dans Kota.', (int) $performances['created']);
        }
        if (is_string($performances['note'] ?? null) && '' !== $performances['note']) {
            $notes[] = $performances['note'];
        }

        return $notes;
    }

    /** @param array<string, mixed> $diffusion */
    private function record(Workflow $workflow, array $diffusion): void
    {
        $known = [];
        foreach ($workflow->getPublications() as $publication) {
            $known[$publication->getKotaPlatformId()] = $publication;
        }

        foreach (is_array($diffusion['platforms'] ?? null) ? $diffusion['platforms'] : [] as $platform) {
            if (!is_array($platform) || !is_int($platform['platformId'] ?? null) || KotaClient::SOURCE_CONNECTOR_KEY === ($platform['connectorKey'] ?? null)) {
                continue;
            }
            $id = $platform['platformId'];
            $publication = $known[$id] ?? new WorkflowPublication($workflow, $id, (string) ($platform['name'] ?? 'Plateforme '.$id));
            $workflow->addPublication($publication);

            $publication->record(
                (string) ($platform['name'] ?? $publication->getPlatformName()),
                (string) ($platform['state'] ?? ''),
                array_values(array_filter(is_array($platform['missingFields'] ?? null) ? $platform['missingFields'] : [], 'is_string')),
                is_string($platform['message'] ?? null) ? $platform['message'] : null,
                is_string($platform['publicUrl'] ?? null) ? $platform['publicUrl'] : null,
                (bool) ($platform['dryRun'] ?? false),
            );
            if ($publication->isOnPlatform()) {
                $publication->setSelected(false);
            }
            $this->em->persist($publication);
        }
    }

    /** A platform online gives its booking link to the show, once; a link the show already has for that address is reused. */
    private function makeLinks(Workflow $workflow): void
    {
        $show = $workflow->getAssociatedShow();
        foreach ($workflow->getPublications() as $publication) {
            $url = $publication->getPublicUrl();
            if (!$publication->isOnline() || null === $url || null !== $publication->getLinkItem()) {
                continue;
            }

            $existing = $this->linkWithUrl($show, $url);
            if (null !== $existing) {
                $publication->setLinkItem($existing);

                continue;
            }

            $link = (new Link())->setTitle($publication->getPlatformName())->setUrl($url);
            $item = (new LinkItem())->setLink($link)->setPosition($show->getShopLinks()->count());
            $show->addShopLink($item);
            $publication->setLinkItem($item);
            $this->em->persist($link);
            $this->em->persist($item);
        }
    }

    private function linkWithUrl(Show $show, string $url): ?LinkItem
    {
        foreach ($show->getShopLinks() as $item) {
            if ($item->getLink()?->getUrl() === $url) {
                return $item;
            }
        }

        return null;
    }
}
