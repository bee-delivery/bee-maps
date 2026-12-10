<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Exceptions\ConfigurationException;
use BeeDelivery\BeeMaps\Exceptions\InvalidRequestException;
use BeeDelivery\BeeMaps\Exceptions\MatrixTooLargeException;
use BeeDelivery\BeeMaps\Exceptions\NoRouteException;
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
    private ?FallbackReport $lastReport = null;

    private readonly ?Closure $onReport;

    /** @param (callable(FallbackReport): void)|null $onReport */
    public function __construct(?callable $onReport)
    {
        $this->onReport = $onReport === null ? null : $onReport(...);
    }

    /**
     * Relatorio da ultima chamada concluida. O relatorio e da instancia: todos
     * os servicos que compartilham este runner gravam no mesmo lugar. Uma
     * chamada feita de dentro do onReport nao sobrescreve o da chamada externa.
     * Null antes da primeira e quando a ultima terminou numa excecao
     * desconhecida (bug), que sai sem relatorio. Para uso concorrente ou numa
     * instancia reaproveitada, crie uma instancia por chamada com withFallback().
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
     * @param (callable(T): ?float)|null         $score Desempata os WeakMatch: com a cadeia
     *                                                  esgotada, volta o de maior score. Empate,
     *                                                  score null ou sem funcao: fica o primeiro.
     *
     * @return T
     */
    public function run(Service $service, ProviderChain $chain, callable $call, callable $judge, ?callable $score = null): mixed
    {
        $this->lastReport = null;

        /** @var list<FallbackAttempt> $attempts */
        $attempts = [];
        $weakFrom = null;
        $weakResult = null;
        $weakScore = null;
        $hasNotFound = false;
        $notFoundResult = null;
        $notFoundException = null;
        /** @var array<string, Throwable> $firstException A primeira de cada FallbackReason, na ordem da cadeia. */
        $firstException = [];

        foreach ($chain->providers() as $provider) {
            try {
                $result = $call($provider);
            } catch (Throwable $exception) {
                $reason = $this->classify($exception);

                if ($reason === null) {
                    throw $exception;
                }

                $attempts[] = new FallbackAttempt($provider, $reason, $exception);

                $firstException[$reason->value] ??= $exception;

                if ($reason === FallbackReason::NotFound && ! $hasNotFound) {
                    $hasNotFound = true;
                    $notFoundException = $exception;
                }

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
                $resultScore = $score === null ? null : $score($result);

                // Troca so com score estritamente maior que o guardado. Empate,
                // ou score null de qualquer lado, nao tem como comparar: fica
                // o primeiro, como antes de existir o desempate.
                if ($weakFrom === null
                    || ($resultScore !== null && $weakScore !== null && $resultScore > $weakScore)) {
                    $weakFrom = $provider;
                    $weakResult = $result;
                    $weakScore = $resultScore;
                }

                continue;
            }

            if (! $hasNotFound) {
                $hasNotFound = true;
                $notFoundResult = $result;
            }
        }

        $this->report(new FallbackReport($service, $attempts, null, $weakFrom));

        // Cadeia esgotada. Prioridade: fraco > error (falha do provedor) > not_found >
        // invalid_request > config_error, sempre o PRIMEIRO de cada categoria
        // na ordem da cadeia, para o resultado nao depender de quem veio por
        // ultimo. Erro vence not_found porque "o provedor caiu" nao pode chegar
        // ao app como "o endereco nao existe"; e vence config_error porque a
        // falta de credencial do reserva esconderia a queda do principal.
        if ($weakFrom !== null) {
            return $weakResult;
        }

        if (isset($firstException[FallbackReason::Error->value])) {
            throw $firstException[FallbackReason::Error->value];
        }

        if ($hasNotFound) {
            if ($notFoundException !== null) {
                throw $notFoundException;
            }

            return $notFoundResult;
        }

        // A cadeia nunca e vazia e todo caminho acima ou retorna ou registra
        // uma excecao: sobra invalid_request ou config_error.
        throw $firstException[FallbackReason::InvalidRequest->value]
            ?? $firstException[FallbackReason::ConfigError->value];
    }

    /**
     * Null = excecao desconhecida, que nao e engolida. So a NoRouteException
     * conta como not_found: requisicao malformada (InvalidRequestException) e
     * resposta quebrada (ProviderResponseException, uma ProviderRequestException)
     * nao dizem que a rota nao existe.
     */
    private function classify(Throwable $exception): ?FallbackReason
    {
        return match (true) {
            $exception instanceof NoRouteException => FallbackReason::NotFound,
            $exception instanceof MatrixTooLargeException,
            $exception instanceof InvalidRequestException => FallbackReason::InvalidRequest,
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

            // Uma chamada feita na mesma instancia de dentro do onReport ja
            // gravou o proprio relatorio por cima: o da chamada externa, que
            // so termina agora, e o que deve prevalecer.
            $this->lastReport = $report;
        }
    }
}
