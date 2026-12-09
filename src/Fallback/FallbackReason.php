<?php

namespace BeeDelivery\BeeMaps\Fallback;

/**
 * Por que uma tentativa nao serviu. Os valores sao estaveis: os apps os gravam
 * em contadores.
 */
enum FallbackReason: string
{
    /** Resposta vazia, sem rota ou sem solucao. Passa ao proximo. */
    case NotFound = 'not_found';

    /** Geocode abaixo do score minimo da politica. Passa ao proximo, guardando o resultado. */
    case WeakMatch = 'weak_match';

    /** Provedor indisponivel: 5xx, timeout, 429. Passa ao proximo. */
    case Error = 'error';

    /** Credencial, provedor nao registrado ou servico nao suportado. Passa ao proximo; o app deve logar. */
    case ConfigError = 'config_error';

    /** A requisicao foi recusada por este provedor (ex.: limite de matriz). Passa ao proximo; se ninguem servir, a primeira e relancada (depois de fraco e not_found). */
    case InvalidRequest = 'invalid_request';
}
