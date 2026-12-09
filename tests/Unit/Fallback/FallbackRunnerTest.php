<?php

namespace BeeDelivery\BeeMaps\Tests\Unit\Fallback;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Exceptions\InvalidRequestException;
use BeeDelivery\BeeMaps\Exceptions\MatrixTooLargeException;
use BeeDelivery\BeeMaps\Exceptions\MissingCredentialsException;
use BeeDelivery\BeeMaps\Exceptions\ProviderAuthenticationException;
use BeeDelivery\BeeMaps\Exceptions\ProviderRateLimitException;
use BeeDelivery\BeeMaps\Exceptions\ProviderUnavailableException;
use BeeDelivery\BeeMaps\Exceptions\ServiceNotSupportedByProviderException;
use BeeDelivery\BeeMaps\Fallback\FallbackReason;
use BeeDelivery\BeeMaps\Fallback\FallbackReport;
use BeeDelivery\BeeMaps\Fallback\FallbackRunner;
use BeeDelivery\BeeMaps\Fallback\ProviderChain;
use BeeDelivery\BeeMaps\Tests\TestCase;
use RuntimeException;
use Throwable;

final class FallbackRunnerTest extends TestCase
{
    /** @var list<FallbackReport> */
    private array $reports = [];

    private function runner(): FallbackRunner
    {
        $this->reports = [];

        return new FallbackRunner(function (FallbackReport $report) {
            $this->reports[] = $report;
        });
    }

    private function chain(): ProviderChain
    {
        return ProviderChain::of(Provider::Here, Provider::Google);
    }

    /**
     * Roda a cadeia com um comportamento por provedor: valor devolvido ou
     * Throwable lancada. O juiz trata a string 'vazio' como not_found e
     * 'fraco' como weak_match.
     *
     * @param array<string, mixed> $behaviour chave = Provider->value
     */
    private function runChain(Service $service, array $behaviour): mixed
    {
        return $this->runner()->run(
            $service,
            $this->chain(),
            function (Provider $provider) use ($behaviour) {
                $value = $behaviour[$provider->value];

                if ($value instanceof Throwable) {
                    throw $value;
                }

                return $value;
            },
            fn (mixed $result) => match ($result) {
                'vazio' => FallbackReason::NotFound,
                'fraco' => FallbackReason::WeakMatch,
                default => null,
            },
        );
    }

    private function onlyReport(): FallbackReport
    {
        $this->assertCount(1, $this->reports);

        return $this->reports[0];
    }

    /** @return list<?FallbackReason> */
    private function failures(FallbackReport $report): array
    {
        return array_map(fn ($attempt) => $attempt->failure, $report->attempts);
    }

    private function unavailable(Provider $provider): ProviderUnavailableException
    {
        return new ProviderUnavailableException($provider, Service::Routing, 'fora do ar', 503);
    }

    public function test_first_provider_answers_and_the_second_is_not_called(): void
    {
        $result = $this->runChain(Service::Geocoding, ['here' => 'ok-here', 'google' => new RuntimeException('nao devia chamar')]);

        $this->assertSame('ok-here', $result);
        $report = $this->onlyReport();
        $this->assertSame(Provider::Here, $report->answeredBy);
        $this->assertTrue($report->answeredByFirst());
    }

    public function test_not_found_passes_to_the_next(): void
    {
        $result = $this->runChain(Service::Geocoding, ['here' => 'vazio', 'google' => 'ok-google']);

        $this->assertSame('ok-google', $result);
        $report = $this->onlyReport();
        $this->assertSame(Provider::Google, $report->answeredBy);
        $this->assertSame([FallbackReason::NotFound, null], $this->failures($report));
    }

    public function test_provider_errors_pass_to_the_next(): void
    {
        foreach ([
            $this->unavailable(Provider::Here),
            new ProviderRateLimitException(Provider::Here, Service::Routing, 'limite', 429),
        ] as $exception) {
            $result = $this->runChain(Service::Routing, ['here' => $exception, 'google' => 'ok-google']);

            $this->assertSame('ok-google', $result);
            $this->assertSame([FallbackReason::Error, null], $this->failures($this->onlyReport()));
            $this->assertSame($exception, $this->onlyReport()->attempts[0]->exception);
        }
    }

    public function test_configuration_errors_pass_to_the_next_as_config_error(): void
    {
        foreach ([
            MissingCredentialsException::make(Provider::Here, 'bee-maps.here.api_key'),
            ServiceNotSupportedByProviderException::make(Provider::Here, Service::Routing),
            new ProviderAuthenticationException(Provider::Here, Service::Routing, 'chave invalida', 401),
        ] as $exception) {
            $result = $this->runChain(Service::Routing, ['here' => $exception, 'google' => 'ok-google']);

            $this->assertSame('ok-google', $result);
            $this->assertSame([FallbackReason::ConfigError, null], $this->failures($this->onlyReport()));
        }
    }

    public function test_invalid_request_is_not_found_in_routing_and_optimization(): void
    {
        foreach ([Service::Routing, Service::RouteOptimization] as $service) {
            $result = $this->runChain($service, ['here' => new InvalidRequestException('sem rota'), 'google' => 'ok-google']);

            $this->assertSame('ok-google', $result);
            $this->assertSame([FallbackReason::NotFound, null], $this->failures($this->onlyReport()));
        }
    }

    public function test_invalid_request_in_other_services_aborts_the_chain(): void
    {
        $exception = new InvalidRequestException('requisicao invalida');

        try {
            $this->runChain(Service::PlaceSearch, ['here' => $exception, 'google' => new RuntimeException('nao devia chamar')]);
            $this->fail('Devia relancar a InvalidRequestException.');
        } catch (InvalidRequestException $caught) {
            $this->assertSame($exception, $caught);
        }

        $report = $this->onlyReport();
        $this->assertTrue($report->aborted());
        $this->assertNull($report->answeredBy);
    }

    public function test_matrix_too_large_aborts_even_in_routing(): void
    {
        $this->expectException(MatrixTooLargeException::class);

        $this->runChain(Service::Routing, [
            'here' => MatrixTooLargeException::make(Provider::Here, 200, 100),
            'google' => new RuntimeException('nao devia chamar'),
        ]);
    }

    public function test_unknown_throwables_are_not_swallowed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('bug');

        $this->runChain(Service::Geocoding, ['here' => new RuntimeException('bug'), 'google' => 'ok-google']);
    }

    public function test_exhausted_with_a_weak_result_returns_the_first_weak(): void
    {
        $result = $this->runChain(Service::Geocoding, ['here' => 'fraco', 'google' => 'vazio']);

        $this->assertSame('fraco', $result);
        $report = $this->onlyReport();
        $this->assertNull($report->answeredBy);
        $this->assertSame(Provider::Here, $report->weakResultFrom);
    }

    public function test_exhausted_with_not_found_returns_the_empty_value(): void
    {
        $result = $this->runChain(Service::Geocoding, ['here' => $this->unavailable(Provider::Here), 'google' => 'vazio']);

        $this->assertSame('vazio', $result);
        $this->assertNull($this->onlyReport()->answeredBy);
    }

    public function test_exhausted_with_not_found_from_an_exception_rethrows_it(): void
    {
        $noRoute = new InvalidRequestException('sem rota');

        try {
            $this->runChain(Service::Routing, ['here' => $noRoute, 'google' => $this->unavailable(Provider::Google)]);
            $this->fail('Devia relancar o sem rota.');
        } catch (InvalidRequestException $caught) {
            $this->assertSame($noRoute, $caught);
        }

        $this->assertSame([FallbackReason::NotFound, FallbackReason::Error], $this->failures($this->onlyReport()));
    }

    public function test_exhausted_with_only_errors_rethrows_the_last(): void
    {
        $last = $this->unavailable(Provider::Google);

        try {
            $this->runChain(Service::Routing, ['here' => $this->unavailable(Provider::Here), 'google' => $last]);
            $this->fail('Devia relancar o erro do ultimo.');
        } catch (ProviderUnavailableException $caught) {
            $this->assertSame($last, $caught);
        }

        $this->assertNull($this->onlyReport()->answeredBy);
    }

    public function test_a_null_result_judged_not_found_is_returned_as_null(): void
    {
        // O lookup devolve null quando nao acha: o runner precisa distinguir
        // "nao houve not_found" de "o not_found foi null".
        $result = (new FallbackRunner(null))->run(
            Service::Geocoding,
            ProviderChain::of(Provider::Here),
            fn () => null,
            fn (mixed $result) => $result === null ? FallbackReason::NotFound : null,
        );

        $this->assertNull($result);
    }

    public function test_works_without_on_report(): void
    {
        $result = (new FallbackRunner(null))->run(
            Service::Geocoding,
            ProviderChain::of(Provider::Here),
            fn () => 'ok',
            fn () => null,
        );

        $this->assertSame('ok', $result);
    }
}
