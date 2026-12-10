<?php

namespace BeeDelivery\BeeMaps\Fallback;

/**
 * Por que uma tentativa nao serviu. Os valores sao estaveis: os apps os gravam
 * em contadores.
 */
enum FallbackReason: string
{
    /** Resposta vazia, ou NoRouteException (sem rota ou sem solucao). Passa ao proximo. */
    case NotFound = 'not_found';

    /** Geocode abaixo do score minimo da politica. Passa ao proximo, guardando o resultado. */
    case WeakMatch = 'weak_match';

    /**
     * Falha do provedor, nao so queda transitoria: 5xx, timeout ou erro de
     * conexao, 429, os outros 4xx que nao sao de credencial (401/403 sao
     * config_error) e ProviderResponseException (corpo 200 fora do contrato).
     * Passa ao proximo; se ninguem servir, o primeiro e relancado (so o fraco
     * vence).
     */
    case Error = 'error';

    /** Credencial, provedor nao registrado ou servico nao suportado. Passa ao proximo; o app deve logar. Se ninguem servir, o primeiro so sobe quando nao houve nada melhor. */
    case ConfigError = 'config_error';

    /** InvalidRequestException que nao e NoRouteException: requisicao recusada por este provedor ou malformada (ex.: limite de matriz), em qualquer servico. Passa ao proximo; se ninguem servir, a primeira e relancada (depois de fraco, error e not_found; antes de config_error). */
    case InvalidRequest = 'invalid_request';
}
