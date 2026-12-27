<?php

declare(strict_types=1);

namespace InteractionDesignFoundation\GeoIP\Services;

use Illuminate\Support\Str;
use InteractionDesignFoundation\GeoIP\Support\HttpClient;

/**
 * @psalm-api
 * @internal
 */
class InternetData extends AbstractService
{
    protected HttpClient $client;

    #[\Override]
    public function boot(): void
    {
        $headers = ['Accept: application/json'];

        $key = (string) $this->config('key');
        if ($key !== '') {
            $headers[] = 'Authorization: Bearer '.$key;
        }

        $this->client = new HttpClient([
            'base_uri' => 'https://api.internetdata.io/',
            'headers' => $headers,
            ...$this->timeoutConfig(),
        ]);
    }

    /**
     * {@inheritDoc}
     * @throws \RuntimeException
     */
    #[\Override]
    public function locate($ip): \InteractionDesignFoundation\GeoIP\Location
    {
        $ip = $this->assertValidIp($ip);

        $data = $this->client->get($ip);

        if ($this->client->getErrors() !== null) {
            throw new \RuntimeException('Request failed ('.($this->client->getErrors() ?? '').')');
        }

        $this->ensureSuccessfulResponse($this->client, 'internetdata.io');

        $json = json_decode($data[0], true);

        if (! is_array($json)) {
            throw new \RuntimeException('Unexpected internetdata.io response');
        }

        /** @var array{country?: string, country_name?: string, city?: string, region_code?: string, region?: string, postal_code?: string, latitude?: float, longitude?: float, timezone?: string, continent?: string, currency_code?: string} $location */
        $location = $json['location'] ?? [];

        return $this->hydrate([
            'ip' => $ip,
            'iso_code' => $location['country'] ?? null,
            'country' => $location['country_name'] ?? null,
            'city' => $location['city'] ?? null,
            // An ISO 3166-2 code, "US-CA": the other services answer "CA".
            'state' => isset($location['region_code']) ? Str::after($location['region_code'], '-') : null,
            'state_name' => $location['region'] ?? null,
            'postal_code' => $location['postal_code'] ?? null,
            'lat' => $location['latitude'] ?? null,
            'lon' => $location['longitude'] ?? null,
            'timezone' => $location['timezone'] ?? null,
            'continent' => $location['continent'] ?? null,
            'currency' => $location['currency_code'] ?? null,
        ]);
    }
}
