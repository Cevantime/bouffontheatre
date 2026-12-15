<?php

namespace App\Kota;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Minimal client for the Kota (Quotas) API: it reads the shows, and asks for a show to be created and diffused.
 * Intentionally small and dependency-light so it can be extracted later.
 */
class KotaClient
{
    /** The connector of Kota that is the theatre's own site. */
    public const SOURCE_CONNECTOR_KEY = 'bouffon_theatre';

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

    /** The page of Kota where a show is completed (the API and the pages are served from the same address). */
    public function showEditUrl(int $kotaShowId): ?string
    {
        return $this->isConfigured() ? rtrim($this->baseUrl, '/').'/spectacles/'.$kotaShowId.'/modifier' : null;
    }

    /** The id of the platform that is the theatre's own site, where the shows are first made. */
    public function findSourcePlatformId(): ?int
    {
        $items = $this->getPlatforms()['items'] ?? [];
        foreach (is_array($items) ? $items : [] as $platform) {
            if (is_array($platform) && self::SOURCE_CONNECTOR_KEY === ($platform['connectorKey'] ?? null) && is_numeric($platform['id'] ?? null)) {
                return (int) $platform['id'];
            }
        }

        return null;
    }

    /**
     * Creates the show in Kota from the theatre's site (or finds it, if it is already there), with its coming sessions.
     *
     * @return array<string, mixed>
     */
    public function bootstrapShow(int $platformId, int $siteShowId): array
    {
        return $this->send('POST', '/api/v1/shows/bootstrap', ['platformId' => $platformId, 'externalShowId' => (string) $siteShowId]);
    }

    /**
     * Reads again the sessions of the site into the show of Kota.
     *
     * @return array<string, mixed>
     */
    public function importPerformances(int $kotaShowId, int $platformId): array
    {
        return $this->send('POST', '/api/v1/shows/'.$kotaShowId.'/performances/import', ['platformId' => $platformId]);
    }

    /**
     * Where the show stands on each platform that can hold it.
     *
     * @return array<string, mixed>
     */
    public function getShowDiffusion(int $kotaShowId): array
    {
        return $this->get('/api/v1/shows/'.$kotaShowId.'/diffusion');
    }

    /**
     * Asks for the show to be created on these platforms, then its sessions. Kota does it in the background.
     *
     * @param list<int> $platformIds
     *
     * @return array<string, mixed>
     */
    public function diffuseShow(int $kotaShowId, array $platformIds): array
    {
        return $this->send('POST', '/api/v1/shows/'.$kotaShowId.'/diffusion', ['platformIds' => array_values($platformIds)]);
    }

    /** @return array<string, mixed> */
    private function get(string $path): array
    {
        return $this->send('GET', $path);
    }

    /**
     * @param array<string, mixed>|null $json
     *
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, ?array $json = null): array
    {
        $url = rtrim($this->baseUrl, '/').$path;
        $headers = [
            'Accept: application/json',
            'Authorization: Bearer '.$this->token,
            'User-Agent: BouffonTheatre-KotaClient/1',
        ];
        $http = ['method' => $method, 'ignore_errors' => true, 'timeout' => 30];
        if (null !== $json) {
            $headers[] = 'Content-Type: application/json';
            $http['content'] = json_encode($json, JSON_THROW_ON_ERROR);
        }
        $http['header'] = implode("\r\n", $headers);

        $body = @file_get_contents($url, false, stream_context_create(['http' => $http]));
        $statusLine = $http_response_header[0] ?? '';
        $status = 0;
        if (preg_match('#HTTP/\S+\s+(\d{3})#', $statusLine, $m)) {
            $status = (int) $m[1];
        }

        if (false === $body) {
            throw new KotaApiException(sprintf('Kota API request failed (%s).', $url));
        }
        if ($status < 200 || $status >= 300) {
            throw new KotaApiException(sprintf('Kota API %s returned HTTP %d: %s', $path, $status, $this->problemDetail($body)), $status);
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new KotaApiException(sprintf('Kota API %s returned invalid JSON.', $path), $status);
        }

        return $decoded;
    }

    /** What Kota says went wrong (problem+json), or the start of the answer. */
    private function problemDetail(string $body): string
    {
        $problem = json_decode($body, true);
        if (is_array($problem) && is_string($problem['detail'] ?? null)) {
            return $problem['detail'];
        }

        return mb_substr($body, 0, 500);
    }
}
