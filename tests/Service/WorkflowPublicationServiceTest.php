<?php

namespace App\Tests\Service;

use App\Entity\Link;
use App\Entity\LinkItem;
use App\Entity\Project;
use App\Entity\Show;
use App\Entity\Workflow;
use App\Kota\KotaApiException;
use App\Kota\KotaClient;
use App\Repository\ShowRepository;
use App\Service\WorkflowPublicationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** Putting the show of a workflow online through Kota: what is asked of Kota, and what comes back as links. */
class WorkflowPublicationServiceTest extends TestCase
{
    private const SITE_PLATFORM = 1;
    private const BILLETREDUC = 2;
    private const TICKETNUNC = 3;

    private KotaClient&MockObject $kota;
    private ShowRepository&MockObject $shows;
    private WorkflowPublicationService $service;
    private Show $show;
    private Workflow $workflow;

    protected function setUp(): void
    {
        $this->kota = $this->createMock(KotaClient::class);
        $this->kota->method('findSourcePlatformId')->willReturn(self::SITE_PLATFORM);
        $this->shows = $this->createMock(ShowRepository::class);
        $this->service = new WorkflowPublicationService($this->kota, $this->createMock(EntityManagerInterface::class), $this->shows, new NullLogger());

        $this->show = new Show();
        (new \ReflectionProperty(Project::class, 'id'))->setValue($this->show, 12);
        $this->workflow = (new Workflow())->setAssociatedShow($this->show);
    }

    /**
     * @param array<int, array<string, mixed>> $states what Kota says of each platform, by its id
     *
     * @return array<string, mixed>
     */
    private static function diffusion(array $states): array
    {
        $platforms = [['platformId' => self::SITE_PLATFORM, 'name' => 'Site', 'connectorKey' => 'bouffon_theatre', 'dryRun' => false, 'state' => 'linked', 'missingFields' => []]];
        foreach ($states as $id => $state) {
            $platforms[] = $state + ['platformId' => $id, 'name' => 'Plateforme '.$id, 'connectorKey' => 'other', 'dryRun' => false, 'state' => 'ready', 'missingFields' => []];
        }

        return ['platforms' => $platforms];
    }

    public function testTheShowIsCreatedInKotaFromTheSiteTheFirstTime(): void
    {
        $this->kota->expects(self::once())->method('bootstrapShow')->with(self::SITE_PLATFORM, 12)
            ->willReturn(['show' => ['id' => 77], 'performances' => ['found' => 2, 'created' => 2, 'note' => null]]);
        $this->kota->expects(self::never())->method('importPerformances');
        $this->kota->method('getShowDiffusion')->with(77)->willReturn(self::diffusion([self::BILLETREDUC => []]));

        $notes = $this->service->refresh($this->workflow);

        self::assertSame(77, $this->show->getKotaShowId());
        self::assertSame(['2 séance(s) ajoutée(s) dans Kota.'], $notes);
        self::assertCount(1, $this->workflow->getPublications(), 'the site itself is not a platform to put the show on');
        self::assertSame('ready', $this->workflow->getPublications()->first()->getState());
    }

    public function testAShowKnownToKotaHasItsSessionsReadAgainInsteadOfBeingCreated(): void
    {
        $this->show->setKotaShowId(77);
        $this->kota->expects(self::never())->method('bootstrapShow');
        $this->kota->expects(self::once())->method('importPerformances')->with(77, self::SITE_PLATFORM)->willReturn(['found' => 1, 'created' => 0, 'note' => 'Le spectacle n\'a pas de salle.']);
        $this->kota->method('getShowDiffusion')->willReturn(self::diffusion([]));

        self::assertSame(['Le spectacle n\'a pas de salle.'], $this->service->refresh($this->workflow));
    }

    public function testAnOnlinePlatformGivesTheShowItsBookingLinkOnlyOnce(): void
    {
        $this->show->setKotaShowId(77);
        $this->show->addShopLink((new LinkItem())->setLink((new Link())->setTitle('Manuel')->setUrl('https://manual.example/1'))->setPosition(0));
        $this->kota->method('importPerformances')->willReturn([]);
        $this->kota->method('getShowDiffusion')->willReturn(self::diffusion([
            self::BILLETREDUC => ['state' => 'online', 'publicUrl' => 'https://www.billetreduc.com/spectacle/flament-ose-9001'],
            self::TICKETNUNC => ['state' => 'pending'],
        ]));

        $this->service->refresh($this->workflow);
        $this->service->refresh($this->workflow);

        self::assertCount(2, $this->show->getShopLinks(), 'one link was there, one was made, and asking again made nothing');
        $made = $this->show->getShopLinks()->last();
        self::assertSame('https://www.billetreduc.com/spectacle/flament-ose-9001', $made->getLink()->getUrl());
        self::assertSame('Plateforme 2', $made->getLink()->getTitle());
        self::assertSame(1, $made->getPosition(), 'the first link, the one the site features, stays the first');
        self::assertSame('Manuel', $this->show->getShopLinks()->first()->getLink()->getTitle());
    }

    public function testALinkTheShowAlreadyHasForTheAddressIsReused(): void
    {
        $this->show->setKotaShowId(77);
        $existing = (new LinkItem())->setLink((new Link())->setTitle('Billetreduc')->setUrl('https://www.billetreduc.com/spectacle/flament-ose-9001'))->setPosition(0);
        $this->show->addShopLink($existing);
        $this->kota->method('importPerformances')->willReturn([]);
        $this->kota->method('getShowDiffusion')->willReturn(self::diffusion([self::BILLETREDUC => ['state' => 'online', 'publicUrl' => 'https://www.billetreduc.com/spectacle/flament-ose-9001']]));

        $this->service->refresh($this->workflow);

        self::assertCount(1, $this->show->getShopLinks());
        self::assertSame($existing, $this->workflow->getPublications()->first()->getLinkItem());
    }

    public function testKotaIsAskedOnlyWhenEverythingChosenIsReady(): void
    {
        $this->show->setKotaShowId(77);
        $this->kota->method('importPerformances')->willReturn([]);
        $this->kota->method('getShowDiffusion')->willReturn(self::diffusion([
            self::BILLETREDUC => ['state' => 'ready'],
            self::TICKETNUNC => ['state' => 'missing', 'missingFields' => ['Catégories']],
        ]));
        $this->service->refresh($this->workflow);

        self::assertFalse($this->service->canPublish($this->workflow), 'nothing is chosen');

        $this->service->select($this->workflow, [self::BILLETREDUC, self::TICKETNUNC]);
        self::assertFalse($this->service->canPublish($this->workflow), 'one of them still lacks something');
        $this->kota->expects(self::never())->method('diffuseShow');
        try {
            $this->service->publish($this->workflow);
            self::fail('The diffusion should be refused.');
        } catch (\DomainException $e) {
            self::assertStringContainsString('Plateforme 3', $e->getMessage());
        }
    }

    public function testTheChosenPlatformsAreHandedToKotaOnceReady(): void
    {
        $this->show->setKotaShowId(77);
        $this->kota->method('importPerformances')->willReturn([]);
        $this->kota->method('getShowDiffusion')->willReturn(self::diffusion([self::BILLETREDUC => ['state' => 'ready'], self::TICKETNUNC => ['state' => 'ready']]));
        $this->service->refresh($this->workflow);
        $this->service->select($this->workflow, [self::TICKETNUNC]);

        self::assertTrue($this->service->canPublish($this->workflow));
        $this->kota->expects(self::once())->method('diffuseShow')->with(77, [self::TICKETNUNC])->willReturn(['queued' => true]);

        self::assertSame(1, $this->service->publish($this->workflow));
    }

    public function testAPlatformTheShowIsAlreadyOnCannotBeChosenAgain(): void
    {
        $this->show->setKotaShowId(77);
        $this->kota->method('importPerformances')->willReturn([]);
        $this->kota->method('getShowDiffusion')->willReturn(self::diffusion([self::BILLETREDUC => ['state' => 'pending']]));
        $this->service->refresh($this->workflow);

        $this->service->select($this->workflow, [self::BILLETREDUC]);

        self::assertFalse($this->workflow->getPublications()->first()->isSelected());
    }

    public function testASiteMissingFromKotaIsReported(): void
    {
        $kota = $this->createMock(KotaClient::class);
        $kota->method('findSourcePlatformId')->willReturn(null);
        $service = new WorkflowPublicationService($kota, $this->createMock(EntityManagerInterface::class), $this->shows, new NullLogger());

        $this->expectException(KotaApiException::class);
        $service->refresh($this->workflow);
    }

    public function testAWebhookRefreshesTheOpenWorkflowsOfTheShowOnly(): void
    {
        $this->show->setKotaShowId(77);
        $this->kota->method('importPerformances')->willReturn([]);
        $this->kota->method('getShowDiffusion')->willReturn(self::diffusion([self::BILLETREDUC => ['state' => 'ready']]));
        $this->service->refresh($this->workflow);

        $closed = (new Workflow())->setAssociatedShow($this->show)->setClosed(true);
        $this->show->addWorkflow($this->workflow);
        $this->show->addWorkflow($closed);
        $this->shows->method('findBy')->with(['kotaShowId' => 77])->willReturn([$this->show]);

        self::assertSame(1, $this->service->refreshByKotaShowId(77));
    }
}
