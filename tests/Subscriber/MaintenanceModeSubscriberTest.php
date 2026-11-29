<?php

namespace App\Tests\Subscriber;

use App\Subscriber\MaintenanceModeSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class MaintenanceModeSubscriberTest extends TestCase
{
    private function respondTo(string $path, string $maintenance): ?int
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/login');
        $subscriber = new MaintenanceModeSubscriber(new ParameterBag(['maintenance_mode' => $maintenance]), $this->createStub(Security::class), $urls);

        $request = Request::create($path);
        $request->setSession(new \Symfony\Component\HttpFoundation\Session\Session(new \Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
        $subscriber->onKerneRequest($event);

        return $event->getResponse()?->getStatusCode();
    }

    public function testTheQuotasApiIsToldToComeBackLater(): void
    {
        $this->assertSame(503, $this->respondTo('/api/quotas/performances', '1'));
    }

    public function testOtherPagesStillGoToTheLoginPage(): void
    {
        $this->assertSame(302, $this->respondTo('/reservation/spectacle', '1'));
    }

    public function testNothingChangesOutsideMaintenance(): void
    {
        $this->assertNull($this->respondTo('/api/quotas/performances', '0'));
    }
}
