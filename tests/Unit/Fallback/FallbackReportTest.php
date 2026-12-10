<?php

namespace BeeDelivery\BeeMaps\Tests\Unit\Fallback;

use BeeDelivery\BeeMaps\Enums\Provider;
use BeeDelivery\BeeMaps\Enums\Service;
use BeeDelivery\BeeMaps\Fallback\FallbackAttempt;
use BeeDelivery\BeeMaps\Fallback\FallbackReason;
use BeeDelivery\BeeMaps\Fallback\FallbackReport;
use BeeDelivery\BeeMaps\Tests\TestCase;

final class FallbackReportTest extends TestCase
{
    public function test_answered_by_first(): void
    {
        $report = new FallbackReport(Service::Routing, [
            new FallbackAttempt(Provider::Here, null, null),
        ], Provider::Here, null);

        $this->assertTrue($report->answeredByFirst());
        $this->assertFalse($report->weakResultKept());
    }

    public function test_answered_by_second_is_not_first(): void
    {
        $report = new FallbackReport(Service::Routing, [
            new FallbackAttempt(Provider::Here, FallbackReason::NotFound, null),
            new FallbackAttempt(Provider::Google, null, null),
        ], Provider::Google, null);

        $this->assertFalse($report->answeredByFirst());
    }

    public function test_weak_result_kept(): void
    {
        $report = new FallbackReport(Service::Geocoding, [
            new FallbackAttempt(Provider::Here, FallbackReason::WeakMatch, null),
            new FallbackAttempt(Provider::Google, FallbackReason::NotFound, null),
        ], null, Provider::Here);

        $this->assertTrue($report->weakResultKept());
        $this->assertFalse($report->answeredByFirst());
    }
}
