<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Exceptions\ConfigurationException;
use BeeDelivery\BeeMaps\Exceptions\InvalidRequestException;
use BeeDelivery\BeeMaps\Exceptions\MatrixTooLargeException;
use BeeDelivery\BeeMaps\Exceptions\ProviderAuthenticationException;
use BeeDelivery\BeeMaps\Exceptions\ProviderRequestException;
use Closure;
use Throwable;

/**
 * Tenta cada provedor da cadeia ate um servir. E aqui, e so aqui, que se decide
 * o que conta como falha e o que a chamada devolve quando ninguem serve.
 */
final class FallbackRunner
{
    /**
     * Servicos em que InvalidRequestException significa "sem rota/sem solucao"
     * (contratos Routing e RouteOptimization), e nao requisicao malformada.
     */
    private const NOT_FOUND_BY_EXCEPTION = [Service::Routing, Service::RouteOptimization];

    private ?FallbackReport $lastReport = null;

    private readonly ?Closure $onReport;

    /** @param (callable(FallbackReport): void)|null $onReport */
    public function __construct(?callable $onReport)
    {
        $this->onReport = $onReport === null ? null : $onReport(...);
    }

    /**
     * Relatorio da ultima chamada. Null antes da primeira e quando a ultima
     * terminou numa excecao desconhecida (bug), que sai sem relatorio.
     */
    public function lastReport(): ?FallbackReport
    {
        return $this->lastReport;
    }

    /**
     * @template T
     *
     * @param callable(Provider): T              $call
     * @param callable(T): ?FallbackReason       $judge So NotFound, WeakMatch ou null (serviu).
     *
     * @return T
     */
    public function run(Service $service, ProviderChain $chain, callable $call, callable $judge): mixed
    {
        $this->lastReport = null;

        /** @var list<FallbackAttempt> $attempts */
        $attempts = [];
        $weakFrom = null;
        $weakResult = null;
        $hasNotFound = false;
        $notFoundResult = null;
        $notFoundException = null;
        $invalidException = null;
        $lastError = null;

        foreach ($chain->providers() as $provider) {
            try {
                $result = $call($provider);
            } catch (Throwable $exception) {
                $reason = $this->classify($service, $exception);

                if ($reason === null) {
                    throw $exception;
                }

                $attempts[] = new FallbackAttempt($provider, $reason, $exception);

                if ($reason === FallbackReason::InvalidRequest && $invalidException === null) {
                    $invalidException = $exception;
                }

                if ($reason === FallbackReason::NotFound && ! $hasNotFound) {
                    $hasNotFound = true;
                    $notFoundException = $exception;
                }

                $lastError = $exception;

                continue;
            }

            $reason = $judge($result);

            if ($reason === null) {
                $attempts[] = new FallbackAttempt($provider, null, null);
                $this->report(new FallbackReport($service, $attempts, $provider, null));

                return $result;
            }

            $attempts[] = new FallbackAttempt($provider, $reason, null);

            if ($reason === FallbackReason::WeakMatch) {
                if ($weakFrom === null) {
                    $weakFrom = $provider;
                    $weakResult = $result;
                }

                continue;
            }

            if (! $hasNotFound) {
                $hasNotFound = true;
                $notFoundResult = $result;
            }
        }

        $this->report(new FallbackReport($service, $attempts, null, $weakFrom));

        if ($weakFrom !== null) {
            return $weakResult;
        }

        if ($hasNotFound) {
            if ($notFoundException !== null) {
                throw $notFoundException;
            }

            return $notFoundResult;
        }

        if ($invalidException !== null) {
            throw $invalidException;
        }

        // A cadeia nunca e vazia e todo caminho acima ou retorna ou registra
        // um erro: aqui $lastError e sempre a excecao do ultimo provedor.
        throw $lastError;
    }

    /**
     * Null = excecao desconhecida, que nao e engolida.
     */
    private function classify(Service $service, Throwable $exception): ?FallbackReason
    {
        return match (true) {
            $exception instanceof MatrixTooLargeException => FallbackReason::InvalidRequest,
            $exception instanceof InvalidRequestException => in_array($service, self::NOT_FOUND_BY_EXCEPTION, true)
                ? FallbackReason::NotFound
                : FallbackReason::InvalidRequest,
            $exception instanceof ConfigurationException,
            $exception instanceof ProviderAuthenticationException => FallbackReason::ConfigError,
            $exception instanceof ProviderRequestException => FallbackReason::Error,
            default => null,
        };
    }

    private function report(FallbackReport $report): void
    {
        $this->lastReport = $report;

        if ($this->onReport !== null) {
            ($this->onReport)($report);
        }
    }
}
