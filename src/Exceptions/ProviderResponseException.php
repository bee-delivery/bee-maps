<?php

namespace BeeDelivery\BeeMaps\Exceptions;

/**
 * O provedor respondeu (HTTP 200) com um corpo fora do contrato: faltam campos
 * ou a ordem devolvida nao fecha com o que foi enviado. Nao e "sem rota" nem
 * requisicao malformada; na cadeia de provedores conta como error. Lancada no
 * mapper, depois da resposta, entao nao passa pelo retry HTTP.
 */
final class ProviderResponseException extends ProviderRequestException
{
}
