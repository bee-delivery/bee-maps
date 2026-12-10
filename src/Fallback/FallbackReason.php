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

    /** Provedor indisponivel ou resposta fora do contrato: 5xx, timeout, 429, ProviderResponseException. Passa ao proximo; se ninguem servir, o primeiro e relancado (so o fraco vence). */
    case Error = 'error';

    /** Credencial, provedor nao registrado ou servico nao suportado. Passa ao proximo; o app deve logar. Se ninguem servir, o primeiro so sobe quando nao houve nada melhor. */
    case ConfigError = 'config_error';

    /** InvalidRequestException que nao e NoRouteException: requisicao recusada por este provedor ou malformada (ex.: limite de matriz), em qualquer servico. Passa ao proximo; se ninguem servir, a primeira e relancada (depois de fraco, error e not_found; antes de config_error). */
    case InvalidRequest = 'invalid_request';
}
