<?php

namespace App\Controller\Api;

use App\Service\KotaWebhookHandler;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class KotaWebhookController extends AbstractController
{
    public function __construct(
        private readonly KotaWebhookHandler $handler,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(KOTA_WEBHOOK_SECRET)%')]
        private readonly string $secret,
    ) {
    }

    #[Route('/api/webhooks/kota', name: 'api_webhooks_kota', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $timestamp = (string) $request->headers->get('X-Kota-Timestamp', '');
        $signature = (string) $request->headers->get('X-Kota-Signature', '');

        if (!$this->isSignatureValid($rawBody, $timestamp, $signature)) {
            $this->logger->warning('Rejected Kota webhook: invalid signature.');

            return $this->json(['error' => 'Invalid signature.'], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->json(['error' => 'Invalid JSON.'], Response::HTTP_BAD_REQUEST);
        }

        if (!is_array($payload)) {
            return $this->json(['error' => 'Invalid payload.'], Response::HTTP_BAD_REQUEST);
        }

        $result = $this->handler->handle($payload);

        return $this->json($result, Response::HTTP_OK);
    }

    private function isSignatureValid(string $rawBody, string $timestamp, string $signature): bool
    {
        $secret = trim($this->secret);
        if ('' === $secret || '' === $timestamp || '' === $signature) {
            return false;
        }

        $time = (int) $timestamp;
        if ($time <= 0 || abs(time() - $time) > 300) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        return hash_equals($expected, $signature);
    }
}
