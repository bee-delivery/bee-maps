<?php

namespace BeeDelivery\BeeMaps\Tests\Unit\Exceptions;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Exceptions\BeeMapsException;
use BeeDelivery\BeeMaps\Exceptions\InvalidRequestException;
use BeeDelivery\BeeMaps\Exceptions\NoRouteException;
use BeeDelivery\BeeMaps\Exceptions\ProviderRequestException;
use BeeDelivery\BeeMaps\Exceptions\ProviderResponseException;
use BeeDelivery\BeeMaps\Exceptions\ProviderRateLimitException;
use BeeDelivery\BeeMaps\Exceptions\ServiceNotSupportedByProviderException;
use BeeDelivery\BeeMaps\Tests\TestCase;

final class ExceptionsTest extends TestCase
{
    public function test_every_package_exception_descends_from_the_base(): void
    {
        $e = ServiceNotSupportedByProviderException::make(Provider::Here, Service::RouteOptimization);

        $this->assertInstanceOf(BeeMapsException::class, $e);
        $this->assertStringContainsString('here', $e->getMessage());
        $this->assertStringContainsString('route_optimization', $e->getMessage());
    }

    public function test_a_provider_error_carries_context_for_the_log(): void
    {
        $e = new ProviderRateLimitException(Provider::Google, Service::Geocoding, 'quota estourada', 429, 'OVER_QUERY_LIMIT');

        $this->assertSame(Provider::Google, $e->provider());
        $this->assertSame(Service::Geocoding, $e->service());
        $this->assertSame(429, $e->httpStatus());
        $this->assertSame('OVER_QUERY_LIMIT', $e->providerCode());
    }

    public function test_no_route_is_still_an_invalid_request_for_existing_catches(): void
    {
        $e = new NoRouteException('sem rota');

        $this->assertInstanceOf(InvalidRequestException::class, $e);
        $this->assertSame('sem rota', $e->getMessage());
    }

    public function test_a_broken_provider_response_is_a_provider_request_error_with_context(): void
    {
        $e = new ProviderResponseException(Provider::Here, Service::RouteOptimization, 'resposta quebrada', 200);

        $this->assertInstanceOf(ProviderRequestException::class, $e);
        $this->assertNotInstanceOf(InvalidRequestException::class, $e);
        $this->assertSame(Provider::Here, $e->provider());
        $this->assertSame(Service::RouteOptimization, $e->service());
        $this->assertSame(200, $e->httpStatus());
    }
}
