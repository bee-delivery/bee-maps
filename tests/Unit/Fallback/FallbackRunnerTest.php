<?php

namespace BeeDelivery\BeeMaps\Tests\Unit\Fallback;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Exceptions\InvalidRequestException;
use BeeDelivery\BeeMaps\Exceptions\MatrixTooLargeException;
use BeeDelivery\BeeMaps\Exceptions\MissingCredentialsException;
use BeeDelivery\BeeMaps\Exceptions\NoRouteException;
use BeeDelivery\BeeMaps\Exceptions\ProviderAuthenticationException;
use BeeDelivery\BeeMaps\Exceptions\ProviderRateLimitException;
use BeeDelivery\BeeMaps\Exceptions\ProviderResponseException;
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

    public function test_no_route_is_not_found_in_any_service(): void
    {
        foreach ([Service::Routing, Service::RouteOptimization, Service::RouteMatrix, Service::Geocoding] as $service) {
            $result = $this->runChain($service, ['here' => new NoRouteException('sem rota'), 'google' => 'ok-google']);

            $this->assertSame('ok-google', $result);
            $this->assertSame([FallbackReason::NotFound, null], $this->failures($this->onlyReport()));
        }
    }

    public function test_plain_invalid_request_is_invalid_request_even_in_routing_and_optimization(): void
    {
        // Requisicao malformada nao e "sem rota": nao pode virar not_found e
        // fazer o app concluir que o trajeto nao existe.
        foreach ([Service::Routing, Service::RouteOptimization] as $service) {
            $result = $this->runChain($service, ['here' => new InvalidRequestException('malformada'), 'google' => 'ok-google']);

            $this->assertSame('ok-google', $result);
            $this->assertSame([FallbackReason::InvalidRequest, null], $this->failures($this->onlyReport()));
        }
    }

    public function test_a_broken_provider_response_is_an_error(): void
    {
        $broken = new ProviderResponseException(Provider::Here, Service::RouteOptimization, 'resposta quebrada', 200);

        $result = $this->runChain(Service::RouteOptimization, ['here' => $broken, 'google' => 'ok-google']);

        $this->assertSame('ok-google', $result);
        $this->assertSame([FallbackReason::Error, null], $this->failures($this->onlyReport()));
    }

    public function test_a_broken_provider_response_outranks_a_later_no_route(): void
    {
        $broken = new ProviderResponseException(Provider::Here, Service::Routing, 'resposta quebrada', 200);

        try {
            $this->runChain(Service::Routing, ['here' => $broken, 'google' => new NoRouteException('sem rota')]);
            $this->fail('Devia relancar a resposta quebrada.');
        } catch (ProviderResponseException $caught) {
            $this->assertSame($broken, $caught);
        }
    }

    public function test_invalid_request_in_other_services_passes_to_the_next(): void
    {
        $result = $this->runChain(Service::PlaceSearch, ['here' => new InvalidRequestException('requisicao invalida'), 'google' => 'ok-google']);

        $this->assertSame('ok-google', $result);
        $report = $this->onlyReport();
        $this->assertSame(Provider::Google, $report->answeredBy);
        $this->assertSame([FallbackReason::InvalidRequest, null], $this->failures($report));
    }

    public function test_matrix_too_large_passes_to_the_next_as_invalid_request_even_in_routing(): void
    {
        $result = $this->runChain(Service::Routing, [
            'here' => MatrixTooLargeException::make(Provider::Here, 200, 100),
            'google' => 'ok-google',
        ]);

        $this->assertSame('ok-google', $result);
        $this->assertSame([FallbackReason::InvalidRequest, null], $this->failures($this->onlyReport()));
    }

    public function test_all_invalid_request_rethrows_the_first(): void
    {
        $first = new InvalidRequestException('primeira');

        try {
            $this->runChain(Service::PlaceSearch, ['here' => $first, 'google' => new InvalidRequestException('segunda')]);
            $this->fail('Devia relancar a primeira.');
        } catch (InvalidRequestException $caught) {
            $this->assertSame($first, $caught);
        }

        $this->assertSame([FallbackReason::InvalidRequest, FallbackReason::InvalidRequest], $this->failures($this->onlyReport()));
    }

    public function test_error_outranks_an_earlier_invalid_request(): void
    {
        $error = $this->unavailable(Provider::Google);

        try {
            $this->runChain(Service::PlaceSearch, ['here' => new InvalidRequestException('invalida'), 'google' => $error]);
            $this->fail('Devia relancar o erro.');
        } catch (ProviderUnavailableException $caught) {
            $this->assertSame($error, $caught);
        }
    }

    public function test_jorzel_case_error_then_config_error_rethrows_the_error(): void
    {
        // Cadeia [here, google]: HERE 503 e Google sem api_key. O app tem que
        // ver a queda (transitoria), nao a falta de credencial do reserva.
        $error = $this->unavailable(Provider::Here);

        try {
            $this->runChain(Service::Geocoding, [
                'here' => $error,
                'google' => MissingCredentialsException::make(Provider::Google, 'bee-maps.google.api_key'),
            ]);
            $this->fail('Devia relancar o 503.');
        } catch (ProviderUnavailableException $caught) {
            $this->assertSame($error, $caught);
        }

        $this->assertSame([FallbackReason::Error, FallbackReason::ConfigError], $this->failures($this->onlyReport()));
    }

    public function test_jorzel_case_error_then_empty_rethrows_the_error(): void
    {
        // Cadeia [google, here]: Google 503 e HERE vazio. Devolver a colecao
        // vazia faria o app concluir que o endereco nao existe.
        $error = $this->unavailable(Provider::Google);

        try {
            $this->runner()->run(
                Service::Geocoding,
                ProviderChain::of(Provider::Google, Provider::Here),
                fn (Provider $provider) => $provider === Provider::Google ? throw $error : 'vazio',
                fn (mixed $result) => $result === 'vazio' ? FallbackReason::NotFound : null,
            );
            $this->fail('Devia relancar o 503.');
        } catch (ProviderUnavailableException $caught) {
            $this->assertSame($error, $caught);
        }

        $this->assertSame([FallbackReason::Error, FallbackReason::NotFound], $this->failures($this->onlyReport()));
    }

    public function test_error_outranks_a_not_found_by_exception(): void
    {
        $error = $this->unavailable(Provider::Google);

        try {
            $this->runChain(Service::Routing, ['here' => new NoRouteException('sem rota'), 'google' => $error]);
            $this->fail('Devia relancar o erro.');
        } catch (ProviderUnavailableException $caught) {
            $this->assertSame($error, $caught);
        }
    }

    public function test_error_outranks_a_later_config_error_and_an_earlier_one(): void
    {
        $error = $this->unavailable(Provider::Google);

        try {
            $this->runChain(Service::Routing, [
                'here' => MissingCredentialsException::make(Provider::Here, 'bee-maps.here.api_key'),
                'google' => $error,
            ]);
            $this->fail('Devia relancar o erro.');
        } catch (ProviderUnavailableException $caught) {
            $this->assertSame($error, $caught);
        }
    }

    public function test_not_found_by_exception_outranks_a_later_invalid_request(): void
    {
        $noRoute = new NoRouteException('sem rota');

        try {
            $this->runChain(Service::Routing, ['here' => $noRoute, 'google' => MatrixTooLargeException::make(Provider::Google, 700, 625)]);
            $this->fail('Devia relancar o sem rota.');
        } catch (InvalidRequestException $caught) {
            $this->assertSame($noRoute, $caught);
        }

        $this->assertSame([FallbackReason::NotFound, FallbackReason::InvalidRequest], $this->failures($this->onlyReport()));
    }

    public function test_invalid_request_outranks_a_config_error(): void
    {
        foreach ([
            ['config' => 'here', 'invalid' => 'google'],
            ['config' => 'google', 'invalid' => 'here'],
        ] as $order) {
            $invalid = new InvalidRequestException('invalida');

            try {
                $this->runChain(Service::PlaceSearch, [
                    $order['config'] => MissingCredentialsException::make(Provider::Here, 'bee-maps.here.api_key'),
                    $order['invalid'] => $invalid,
                ]);
                $this->fail('Devia relancar a InvalidRequest.');
            } catch (InvalidRequestException $caught) {
                $this->assertSame($invalid, $caught);
            }
        }
    }

    public function test_only_errors_rethrow_the_first_error_even_after_a_rate_limit(): void
    {
        $first = new ProviderRateLimitException(Provider::Here, Service::Routing, 'limite', 429);

        try {
            $this->runChain(Service::Routing, ['here' => $first, 'google' => $this->unavailable(Provider::Google)]);
            $this->fail('Devia relancar o primeiro erro.');
        } catch (ProviderRateLimitException $caught) {
            $this->assertSame($first, $caught);
        }
    }

    public function test_not_found_outranks_a_later_invalid_request(): void
    {
        $result = $this->runChain(Service::Geocoding, ['here' => 'vazio', 'google' => new InvalidRequestException('invalida')]);

        $this->assertSame('vazio', $result);
        $this->assertSame([FallbackReason::NotFound, FallbackReason::InvalidRequest], $this->failures($this->onlyReport()));
    }

    public function test_weak_result_outranks_a_later_error(): void
    {
        $result = $this->runChain(Service::Geocoding, ['here' => 'fraco', 'google' => $this->unavailable(Provider::Google)]);

        $this->assertSame('fraco', $result);
        $this->assertSame(Provider::Here, $this->onlyReport()->weakResultFrom);
    }

    public function test_weak_result_outranks_an_earlier_error(): void
    {
        $result = $this->runChain(Service::Geocoding, ['here' => $this->unavailable(Provider::Here), 'google' => 'fraco']);

        $this->assertSame('fraco', $result);
        $this->assertSame(Provider::Google, $this->onlyReport()->weakResultFrom);
    }

    public function test_weak_result_outranks_a_later_not_found_by_exception(): void
    {
        $result = $this->runChain(Service::Routing, ['here' => 'fraco', 'google' => new NoRouteException('sem rota')]);

        $this->assertSame('fraco', $result);
    }

    public function test_first_not_found_by_value_wins_over_a_later_not_found_by_exception(): void
    {
        $result = $this->runChain(Service::Routing, ['here' => 'vazio', 'google' => new NoRouteException('sem rota')]);

        $this->assertSame('vazio', $result);
    }

    public function test_all_config_errors_rethrow_the_first(): void
    {
        $first = MissingCredentialsException::make(Provider::Here, 'bee-maps.here.api_key');

        try {
            $this->runChain(Service::Routing, [
                'here' => $first,
                'google' => new ProviderAuthenticationException(Provider::Google, Service::Routing, 'chave invalida', 401),
            ]);
            $this->fail('Devia relancar o primeiro.');
        } catch (MissingCredentialsException $caught) {
            $this->assertSame($first, $caught);
        }
    }

    public function test_last_report_is_null_before_any_call_and_after_an_unknown_throwable(): void
    {
        $runner = new FallbackRunner(null);
        $this->assertNull($runner->lastReport());

        $chain = $this->chain();
        $runner->run(Service::Geocoding, $chain, fn () => 'ok', fn () => null);
        $this->assertNotNull($runner->lastReport());

        try {
            $runner->run(Service::Geocoding, $chain, fn () => throw new RuntimeException('bug'), fn () => null);
            $this->fail('Devia relancar o bug.');
        } catch (RuntimeException) {
        }

        $this->assertNull($runner->lastReport());
    }

    public function test_last_report_is_the_report_of_the_latest_call(): void
    {
        $runner = new FallbackRunner(null);
        $judge = fn (mixed $result) => $result === 'vazio' ? FallbackReason::NotFound : null;

        $runner->run(Service::Geocoding, $this->chain(), fn () => 'ok', $judge);
        $first = $runner->lastReport();
        $this->assertSame(Provider::Here, $first?->answeredBy);

        $runner->run(Service::Geocoding, $this->chain(), fn (Provider $p) => $p === Provider::Here ? 'vazio' : 'ok', $judge);
        $second = $runner->lastReport();

        $this->assertNotSame($first, $second);
        $this->assertSame(Provider::Google, $second?->answeredBy);
    }

    public function test_a_call_made_inside_on_report_does_not_overwrite_the_outer_last_report(): void
    {
        $runner = null;
        $inner = null;
        $runner = new FallbackRunner(function (FallbackReport $report) use (&$runner, &$inner) {
            // Ex.: o app grava o cache e, para isso, faz outra chamada de mapas
            // na mesma instancia de dentro do onReport.
            if ($report->service === Service::Geocoding) {
                $runner->run(Service::Routing, ProviderChain::of(Provider::Google), fn () => 'rota', fn () => null);
                $inner = $runner->lastReport();
            }
        });

        $runner->run(Service::Geocoding, $this->chain(), fn () => 'ok', fn () => null);

        $this->assertSame(Service::Routing, $inner?->service);
        $this->assertSame(Service::Geocoding, $runner->lastReport()?->service);
        $this->assertSame(Provider::Here, $runner->lastReport()?->answeredBy);
    }

    public function test_last_report_is_set_when_the_chain_is_exhausted(): void
    {
        $runner = new FallbackRunner(null);

        try {
            $runner->run(Service::Routing, $this->chain(), fn () => throw $this->unavailable(Provider::Here), fn () => null);
        } catch (ProviderUnavailableException) {
        }

        $this->assertNull($runner->lastReport()?->answeredBy);
        $this->assertCount(2, $runner->lastReport()->attempts);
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

    /**
     * @param array<string, mixed>        $behaviour chave = Provider->value
     * @param array<string, float|null>   $scores    score de cada resultado fraco
     */
    private function runWeakChain(array $behaviour, array $scores): mixed
    {
        return $this->runner()->run(
            Service::Geocoding,
            $this->chain(),
            fn (Provider $provider) => $behaviour[$provider->value],
            fn (mixed $result) => str_starts_with((string) $result, 'fraco') ? FallbackReason::WeakMatch : null,
            fn (mixed $result) => $scores[$result] ?? null,
        );
    }

    public function test_among_weak_results_the_highest_score_is_kept(): void
    {
        $result = $this->runWeakChain(
            ['here' => 'fraco-here', 'google' => 'fraco-google'],
            ['fraco-here' => 0.3, 'fraco-google' => 0.79],
        );

        $this->assertSame('fraco-google', $result);
        $this->assertSame(Provider::Google, $this->onlyReport()->weakResultFrom);
    }

    public function test_among_weak_results_a_lower_later_score_keeps_the_first(): void
    {
        $result = $this->runWeakChain(
            ['here' => 'fraco-here', 'google' => 'fraco-google'],
            ['fraco-here' => 0.7, 'fraco-google' => 0.5],
        );

        $this->assertSame('fraco-here', $result);
        $this->assertSame(Provider::Here, $this->onlyReport()->weakResultFrom);
    }

    public function test_among_weak_results_a_tie_or_a_null_score_keeps_the_first(): void
    {
        foreach ([
            ['fraco-here' => 0.5, 'fraco-google' => 0.5],
            ['fraco-here' => null, 'fraco-google' => 0.5],
            ['fraco-here' => 0.5, 'fraco-google' => null],
        ] as $scores) {
            $result = $this->runWeakChain(['here' => 'fraco-here', 'google' => 'fraco-google'], $scores);

            $this->assertSame('fraco-here', $result);
            $this->assertSame(Provider::Here, $this->onlyReport()->weakResultFrom);
        }
    }

    public function test_exhausted_with_not_found_returns_the_empty_value(): void
    {
        $result = $this->runChain(Service::Geocoding, [
            'here' => MissingCredentialsException::make(Provider::Here, 'bee-maps.here.api_key'),
            'google' => 'vazio',
        ]);

        $this->assertSame('vazio', $result);
        $this->assertNull($this->onlyReport()->answeredBy);
    }

    public function test_exhausted_with_not_found_from_an_exception_rethrows_it(): void
    {
        $noRoute = new NoRouteException('sem rota');

        try {
            $this->runChain(Service::Routing, [
                'here' => $noRoute,
                'google' => MissingCredentialsException::make(Provider::Google, 'bee-maps.google.api_key'),
            ]);
            $this->fail('Devia relancar o sem rota.');
        } catch (InvalidRequestException $caught) {
            $this->assertSame($noRoute, $caught);
        }

        $this->assertSame([FallbackReason::NotFound, FallbackReason::ConfigError], $this->failures($this->onlyReport()));
    }

    public function test_exhausted_with_only_errors_rethrows_the_first(): void
    {
        $first = $this->unavailable(Provider::Here);

        try {
            $this->runChain(Service::Routing, ['here' => $first, 'google' => $this->unavailable(Provider::Google)]);
            $this->fail('Devia relancar o erro do primeiro.');
        } catch (ProviderUnavailableException $caught) {
            $this->assertSame($first, $caught);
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
