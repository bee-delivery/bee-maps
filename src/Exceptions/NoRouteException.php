<?php

namespace BeeDelivery\BeeMaps\Exceptions;

/**
 * O provedor respondeu, mas nao ha rota (ou solucao de otimizacao) entre os
 * pontos. E subclasse de InvalidRequestException para nao quebrar quem ja
 * captura essa classe nos apps; na cadeia de provedores conta como not_found.
 */
final class NoRouteException extends InvalidRequestException
{
}
