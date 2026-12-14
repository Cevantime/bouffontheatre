<?php

namespace App\Kota;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Minimal read-only client for the Kota (Quotas) API.
 * Intentionally small and dependency-light so it can be extracted later.
 */
class KotaClient
{
    public function __construct(
        #[Autowire('%env(KOTA_API_BASE_URL)%')]
        private readonly string $baseUrl,
        #[Autowire('%env(KOTA_API_TOKEN)%')]
        private readonly string $token,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim($this->baseUrl) && '' !== trim($this->token);
    }

    /** @return array<string, mixed> */
    public function getShow(int $id): array
    {
        return $this->get('/api/v1/shows/'.$id);
    }

    /** @return array<string, mixed> */
    public function getShows(int $limit = 500): array
    {
        $limit = max(1, min(500, $limit));

        return $this->get('/api/v1/shows?limit='.$limit);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPerformancesForShow(int $showId): array
    {
        // The show detail endpoint includes performances; we also fetch each performance detail
        // when needed through getPerformance().
        $show = $this->getShow($showId);

        return is_array($show['performances'] ?? null) ? $show['performances'] : [];
    }

    /** @return array<string, mixed> */
    public function getPerformance(int $id): array
    {
        return $this->get('/api/v1/performances/'.$id);
    }

    /** @return array<string, mixed> */
    public function getPlatforms(): array
    {
        return $this->get('/api/v1/platforms');
    }

    /** @return array<string, mixed> */
    private function get(string $path): array
    {
        $url = rtrim($this->baseUrl, '/').$path;
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", [
                    'Accept: application/json',
                    'Authorization: Bearer '.$this->token,
                    'User-Agent: BouffonTheatre-KotaClient/1',
                ]),
                'ignore_errors' => true,
                'timeout' => 15,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        $statusLine = $http_response_header[0] ?? '';
        $status = 0;
        if (preg_match('#HTTP/\S+\s+(\d{3})#', $statusLine, $m)) {
            $status = (int) $m[1];
        }

        if (false === $body) {
            throw new \RuntimeException(sprintf('Kota API request failed (%s).', $url));
        }
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException(sprintf('Kota API %s returned HTTP %d: %s', $path, $status, mb_substr($body, 0, 500)));
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException(sprintf('Kota API %s returned invalid JSON.', $path));
        }

        return $decoded;
    }
}
