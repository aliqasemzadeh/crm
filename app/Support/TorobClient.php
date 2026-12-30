<?php

namespace App\Support;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use JsonException;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;

class TorobClient
{
    public function __construct(private readonly TorobChallengeGuard $challengeGuard) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function search(string $query): array
    {
        $payload = $this->getJson('https://api.torob.com/v4/base-product/search/', [
            'source' => 'next_desktop',
            'q' => $query,
            'page' => 0,
        ]);

        if ($this->searchLooksUnfiltered($payload, $query)) {
            $payload = $this->searchFromHtml($query);
        }

        $results = $payload['results'] ?? [];

        return is_array($results) ? array_values(array_filter($results, 'is_array')) : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function sellers(string $productKey): array
    {
        $offers = [];
        $page = 0;
        $pageCount = 1;

        while ($page < $pageCount && $page < 5) {
            $payload = $this->getJson('https://api.torob.com/v4/base-product/sellers/', [
                'source' => 'next_desktop',
                'prk' => $productKey,
                'page' => $page,
                'size' => 100,
            ]);

            foreach ($payload['results'] ?? [] as $offer) {
                if (is_array($offer)) {
                    $offers[] = $offer;
                }
            }

            $count = max(0, (int) ($payload['count'] ?? count($offers)));
            $pageCount = max(1, (int) ceil($count / 100));
            $page++;
        }

        return $offers;
    }

    public function extractProductKey(string $url): string
    {
        $url = trim($url);

        if ($url !== '' && ! preg_match('~^https?://~i', $url)) {
            $url = 'https://'.$url;
        }

        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (! in_array($host, ['torob.com', 'www.torob.com'], true)
            || ! preg_match('~^/p/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?:/|$)~i', $path, $matches)) {
            throw new RuntimeException('The supplied URL is not a valid Torob product URL.');
        }

        return strtolower($matches[1]);
    }

    public function productUrl(string $productKey, ?string $slug = null): string
    {
        $path = '/p/'.$productKey.'/';

        if (is_string($slug) && $slug !== '') {
            $path .= trim($slug, '/').'/';
        }

        return 'https://torob.com'.$path;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function getJson(string $endpoint, array $query): array
    {
        $this->challengeGuard->ensureRequestsAllowed();

        $url = $endpoint.'?'.http_build_query($query);
        $response = $this->httpGet($url);

        if ($this->isChallenge($response->status(), $response->body())) {
            $browser = $this->browserGet($url);

            if ($this->isChallenge($browser['status'], $browser['body'])) {
                throw $this->challengeGuard->activate();
            }

            return $this->decodePayload($browser['body']);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Torob request failed with status '.$response->status());
        }

        return $this->decodePayload($response->body());
    }

    private function httpGet(string $url): Response
    {
        return Http::withoutVerifying()
            ->timeout((int) config('services.torob.request_timeout', 20))
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'application/json',
                'Accept-Language' => 'fa-IR,fa;q=0.9,en;q=0.8',
                'Origin' => 'https://torob.com',
                'Referer' => 'https://torob.com/',
            ])
            ->get($url);
    }

    /**
     * @return array{status: int, body: string}
     */
    private function browserGet(string $url): array
    {
        $script = resource_path('js/torob-fetch.cjs');
        $node = trim((string) config('services.torob.node_binary', 'node')) ?: 'node';
        $timeout = max(10, (int) config('services.torob.request_timeout', 20));

        $result = Process::path(base_path())
            ->timeout($timeout + 30)
            ->run([
                $node,
                $script,
                '--url='.$url,
                '--timeout='.($timeout * 1000),
            ]);

        try {
            $payload = json_decode(trim($result->output()), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('Torob browser fetch returned invalid JSON.');
        }

        if (! is_array($payload)) {
            throw new RuntimeException('Torob browser fetch returned an unexpected response.');
        }

        return [
            'status' => (int) ($payload['status'] ?? 500),
            'body' => (string) ($payload['body'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodePayload(string $content): array
    {
        $json = trim($content);

        if (str_starts_with($json, '<')) {
            $crawler = new Crawler($json);
            $pre = $crawler->filter('pre');

            if ($pre->count() > 0) {
                $json = trim($pre->first()->text(''));
            } else {
                $visibleText = $crawler->filter('html')->count() > 0
                    ? $crawler->filter('html')->first()->text('', true)
                    : html_entity_decode(strip_tags($json), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if ($this->isChallenge(200, $visibleText)) {
                    throw $this->challengeGuard->activate();
                }

                $json = '';
            }
        }

        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Torob response did not contain valid JSON.', previous: $exception);
        }

        if (! is_array($payload)) {
            throw new RuntimeException('Torob response has an unexpected structure.');
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function searchLooksUnfiltered(array $payload, string $query): bool
    {
        if (trim($query) === '') {
            return false;
        }

        $initialQuery = trim((string) data_get($payload, 'spellcheck.initial_query', ''));
        $discoverMethod = (string) data_get($payload, 'results.0.more_info_url', '');

        return $initialQuery === '' || str_contains($discoverMethod, 'discover_method=browse');
    }

    /**
     * @return array<string, mixed>
     */
    private function searchFromHtml(string $query): array
    {
        $this->challengeGuard->ensureRequestsAllowed();

        $url = 'https://torob.com/search/?query='.urlencode($query);
        $response = Http::withoutVerifying()
            ->timeout((int) config('services.torob.request_timeout', 20))
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html',
                'Accept-Language' => 'fa-IR,fa;q=0.9,en;q=0.8',
                'Referer' => 'https://torob.com/',
            ])
            ->get($url);

        $html = $response->body();

        if ($this->isChallenge($response->status(), $html)) {
            $browser = $this->browserGet($url);

            if ($this->isChallenge($browser['status'], $browser['body'])) {
                throw $this->challengeGuard->activate();
            }

            $html = $browser['body'];
        } elseif (! $response->successful()) {
            throw new RuntimeException('Torob search page failed with status '.$response->status());
        }

        preg_match_all('/"random_key":"([0-9a-f-]{36})"/i', $html, $keys);
        preg_match_all('/"name1":"(.*?)"/u', $html, $names);
        $results = [];

        foreach (array_values(array_unique($keys[1] ?? [])) as $index => $key) {
            $results[] = [
                'random_key' => strtolower($key),
                'name1' => html_entity_decode(stripslashes((string) ($names[1][$index] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'name2' => '',
                'shop_text' => '',
                'is_adv' => false,
                'stock_status' => '',
            ];
        }

        return ['results' => $results];
    }

    private function isChallenge(int $status, string $content): bool
    {
        if ($status === 490) {
            return true;
        }

        $content = mb_strtolower(preg_replace('/\s+/u', ' ', trim($content)) ?? trim($content), 'UTF-8');

        foreach ([
            'arcaptcha',
            'من ربات نیستم',
            'آیا شما یک ربات هستید',
            'درخواست‌های مشکوک',
            'درخواست هاي مشکوک',
            'are you a robot',
        ] as $marker) {
            if (str_contains($content, $marker)) {
                return true;
            }
        }

        return false;
    }
}
