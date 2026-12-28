<?php

declare(strict_types=1);

namespace InteractionDesignFoundation\GeoIP\Tests\Services;

use GeoIp2\Exception\AddressNotFoundException;
use InteractionDesignFoundation\GeoIP\Services\InternetData;
use InteractionDesignFoundation\GeoIP\Support\HttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(InternetData::class)]
final class InternetDataTest extends TestCase
{
    #[Test]
    public function it_maps_every_field(): void
    {
        $location = $this->createServiceWithMockedClient(json_encode([
            'ip' => '8.8.8.8',
            'location' => [
                'continent' => 'NA',
                'country' => 'US',
                'country_name' => 'United States',
                'region' => 'California',
                'region_code' => 'US-CA',
                'city' => 'Mountain View',
                'postal_code' => '94043',
                'latitude' => 37.38605,
                'longitude' => -122.08385,
                'timezone' => 'America/Los_Angeles',
                'currency_code' => 'USD',
            ],
        ], \JSON_THROW_ON_ERROR))->locate('8.8.8.8');

        $this->assertSame('8.8.8.8', $location->ip);
        $this->assertSame('US', $location->iso_code);
        $this->assertSame('United States', $location->country);
        $this->assertSame('Mountain View', $location->city);
        $this->assertSame('CA', $location->state);
        $this->assertSame('California', $location->state_name);
        $this->assertSame('94043', $location->postal_code);
        $this->assertSame(37.38605, $location->lat);
        $this->assertSame(-122.08385, $location->lon);
        $this->assertSame('America/Los_Angeles', $location->timezone);
        $this->assertSame('NA', $location->continent);
        $this->assertSame('USD', $location->currency);
        $this->assertFalse($location->default);
    }

    #[Test]
    public function it_leaves_out_what_the_key_does_not_answer(): void
    {
        $location = $this->createServiceWithMockedClient(
            '{"ip":"8.8.8.8","location":{"country":"US","country_name":"United States"}}'
        )->locate('8.8.8.8');

        $this->assertSame('US', $location->iso_code);
        $this->assertNull($location->state);
        $this->assertNull($location->city);
        $this->assertNull($location->lat);
    }

    #[Test]
    public function it_leaves_out_empty_fields(): void
    {
        $location = $this->createServiceWithMockedClient(
            '{"ip":"8.8.8.8","location":{"country":"US","country_name":"United States","region_code":"","city":"","currency_code":""}}'
        )->locate('8.8.8.8');

        $this->assertSame('US', $location->iso_code);
        $this->assertNull($location->state);
        $this->assertNull($location->city);
        $this->assertNull($location->currency);
    }

    #[Test]
    public function it_sends_the_key_in_a_header(): void
    {
        $this->assertSame(['Accept: application/json', 'Authorization: Bearer test-key'], $this->headers(['key' => 'test-key']));
        $this->assertSame(['Accept: application/json'], $this->headers(['key' => null]));
        $this->assertSame(['Accept: application/json'], $this->headers([]));
    }

    #[Test]
    public function it_throws_on_curl_error(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Request failed');

        $this->createServiceWithMockedClient('', 'Something went wrong')->locate('8.8.8.8');
    }

    #[Test]
    public function it_throws_when_the_address_has_no_data(): void
    {
        $this->expectException(AddressNotFoundException::class);
        $this->expectExceptionMessage('2a13:ffff::1');

        $this->createServiceWithMockedClient(
            '{"ip":"2a13:ffff::1","location":{"continent":"","country":"","country_name":"","timezone":"","currency_code":""}}'
        )->locate('2a13:ffff::1');
    }

    #[Test]
    #[TestWith(['{"ip":"8.8.8.8"}'])]
    #[TestWith(['{"ip":"8.8.8.8","location":""}'])]
    #[TestWith(['{"ip":"8.8.8.8","location":{"country":["US"]}}'])]
    #[TestWith(['{"ip":"8.8.8.8","location":{"country":"US","region_code":[]}}'])]
    #[TestWith(['{"ip":"8.8.8.8","location":{"country":"US","region_code":6}}'])]
    public function it_throws_when_the_location_is_missing_or_malformed(string $responseBody): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unexpected internetdata.io response');

        $this->createServiceWithMockedClient($responseBody)->locate('8.8.8.8');
    }

    #[Test]
    public function it_throws_on_invalid_json_response(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unexpected internetdata.io response');

        $this->createServiceWithMockedClient('not-json')->locate('8.8.8.8');
    }

    private function createServiceWithMockedClient(string $responseBody, ?string $error = null): InternetData
    {
        $client = $this->createStub(HttpClient::class);
        $client->method('get')->willReturn([$responseBody, []]);
        $client->method('getErrors')->willReturn($error);
        $client->method('getHttpCode')->willReturn(200);

        $service = new InternetData(['key' => 'test-key']);
        new \ReflectionProperty($service, 'client')->setValue($service, $client);

        return $service;
    }

    /**
     * @param array<string, mixed> $config
     * @return list<string>
     */
    private function headers(array $config): array
    {
        $service = new InternetData($config);
        $client = new \ReflectionProperty($service, 'client')->getValue($service);
        $this->assertInstanceOf(HttpClient::class, $client);

        /** @var array{headers: list<string>} $clientConfig */
        $clientConfig = new \ReflectionProperty($client, 'config')->getValue($client);

        return $clientConfig['headers'];
    }
}
