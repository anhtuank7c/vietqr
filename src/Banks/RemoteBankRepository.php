<?php

declare(strict_types=1);

namespace anhtuank7c\VietQR\Banks;

use anhtuank7c\VietQR\Contracts\BankRepository;
use anhtuank7c\VietQR\Exceptions\BankListException;
use Exception;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as Http;
use Psr\Log\LoggerInterface;

/**
 * The live bank list from api.vietqr.io, kept in the application cache.
 *
 * A request never waits on the API more than once per retry window: a failed fetch is remembered
 * and the bundled snapshot is served meanwhile. Run `php artisan vietqr:banks-sync` on a schedule
 * shorter than the cache lifetime and requests never call the API at all.
 */
final class RemoteBankRepository extends IndexedBankRepository
{
    private const MAX_BANKS = 1000;

    /**
     * @param  BankRepository  $fallback  Served while the live list is unavailable.
     * @param  int  $ttl  Seconds a fetched list stays cached.
     * @param  int  $retryAfter  Seconds before a failed fetch is tried again.
     * @param  float  $timeout  Seconds for the whole request.
     * @param  float  $connectTimeout  Seconds to establish the connection.
     * @param  int  $maxBytes  Largest response body accepted; the real list is about 25 kB.
     */
    public function __construct(
        private readonly Http $http,
        private readonly Cache $cache,
        private readonly BankRepository $fallback,
        private readonly string $url = 'https://api.vietqr.io/v2/banks',
        private readonly string $cacheKey = 'vietqr:banks',
        private readonly int $ttl = 86400,
        private readonly int $retryAfter = 300,
        private readonly float $timeout = 2.0,
        private readonly float $connectTimeout = 1.0,
        private readonly ?LoggerInterface $logger = null,
        private readonly int $maxBytes = 2 * 1024 * 1024,
    ) {
    }

    /**
     * Fetch the list from the API now and cache it.
     *
     * @return list<Bank>
     *
     * @throws BankListException
     */
    public function refresh(): array
    {
        $banks = $this->fetch();

        // Plain arrays, not objects: nothing in the cache needs unserializing into classes.
        $this->cache->put($this->cacheKey, array_map(static fn (Bank $bank): array => $bank->toArray(), $banks), max(1, $this->ttl));
        $this->remember($banks);

        return $banks;
    }

    protected function load(): array
    {
        $cached = $this->cache->get($this->cacheKey);
        if (is_array($cached)) {
            // An empty list marks a recent failed fetch. Entries are checked again on the way out:
            // a cache store can be shared with other applications.
            $banks = array_values(array_filter(array_map(Bank::fromArray(...), $cached)));

            return $banks !== [] ? $banks : $this->fallback->all();
        }

        // Let one process fetch; the others use the snapshot until the result is cached.
        if (! $this->cache->add($this->cacheKey.':fetching', true, (int) ceil($this->timeout) + 5)) {
            return $this->fallback->all();
        }

        try {
            return $this->refresh();
        } catch (BankListException $e) {
            $this->cache->put($this->cacheKey, [], max(1, $this->retryAfter));
            $this->logger?->warning('VietQR: the live bank list is unavailable, using the bundled list.', ['reason' => $e->getMessage()]);

            return $this->fallback->all();
        } finally {
            $this->cache->forget($this->cacheKey.':fetching');
        }
    }

    /**
     * @return list<Bank>
     *
     * @throws BankListException
     */
    private function fetch(): array
    {
        if (! str_starts_with($this->url, 'https://')) {
            throw new BankListException('The bank list URL must use https.');
        }

        try {
            // Timeouts are passed as options: the timeout() helpers only take whole seconds before Laravel 11.
            $response = $this->http
                ->acceptJson()
                ->withOptions([
                    'timeout' => $this->timeout,
                    'connect_timeout' => $this->connectTimeout,
                    'allow_redirects' => ['max' => 3, 'protocols' => ['https']],
                    // Stop a download that is larger than a bank list can be, instead of buffering it.
                    'progress' => function ($expected, $downloaded): void {
                        if ($expected > $this->maxBytes || $downloaded > $this->maxBytes) {
                            throw new BankListException('The response is larger than expected.');
                        }
                    },
                ])
                ->get($this->url);
        } catch (BankListException $e) {
            throw $e;
        } catch (Exception $e) {
            // Exception, not Throwable: a TypeError or other programming error must not look like an outage.
            throw new BankListException('Request failed: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            throw new BankListException('Unexpected HTTP status '.$response->status().'.');
        }
        if (strlen($response->body()) > $this->maxBytes) {
            throw new BankListException('The response is larger than expected.');
        }

        $payload = $response->json();
        $rows = is_array($payload) && ($payload['code'] ?? null) === '00' ? ($payload['data'] ?? null) : null;
        if (! is_array($rows) || $rows === [] || count($rows) > self::MAX_BANKS) {
            throw new BankListException('The response is not a bank list.');
        }

        $banks = array_values(array_filter(array_map(Bank::fromArray(...), $rows)));
        if ($banks === []) {
            throw new BankListException('The response holds no usable bank.');
        }

        return $banks;
    }
}
