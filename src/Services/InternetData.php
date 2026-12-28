<?php

declare(strict_types=1);

namespace InteractionDesignFoundation\GeoIP\Services;

use GeoIp2\Exception\AddressNotFoundException;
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
     * @throws \GeoIp2\Exception\AddressNotFoundException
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

        /** @var mixed $json */
        $json = json_decode($data[0], true);

        /** @var mixed $location */
        $location = is_array($json) ? ($json['location'] ?? null) : null;

        // Used as strings below and in GeoIP::find(): a TypeError would bypass its default location.
        if (! is_array($location) || ! is_string($location['country'] ?? '') || ! is_string($location['region_code'] ?? '')) {
            throw new \RuntimeException('Unexpected internetdata.io response');
        }

        /** @var array{country?: string, country_name?: string, city?: string, region_code?: string, region?: string, postal_code?: string, latitude?: float, longitude?: float, timezone?: string, continent?: string, currency_code?: string} $location */
        $location = array_filter($location, static fn(mixed $value): bool => $value !== '');

        // An address without data is a 200 whose fields are empty strings.
        if (! isset($location['country'])) {
            throw $this->addressNotFound($ip);
        }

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

    /** `geoip2/geoip2` is only suggested: without it, its exception would be a fatal "class not found". */
    private function addressNotFound(string $ip): \Exception
    {
        $message = "The address {$ip} is not in the internetdata.io data.";

        return class_exists(AddressNotFoundException::class)
            ? new AddressNotFoundException($message)
            : new \RuntimeException($message);
    }
}
