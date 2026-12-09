<?php

namespace BeeDelivery\BeeMaps\Fallback;

use BeeDelivery\BeeMaps\Enums\Provider;
use Throwable;

final readonly class FallbackAttempt
{
    /**
     * @param FallbackReason|null $failure   Null quando este provedor respondeu.
     * @param Throwable|null      $exception A excecao que motivou a falha, quando houve.
     */
    public function __construct(
        public Provider $provider,
        public ?FallbackReason $failure,
        public ?Throwable $exception,
    ) {
    }
}
