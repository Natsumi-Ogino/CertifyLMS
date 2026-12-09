<?php

declare(strict_types=1);

namespace Tests;

use App\Services\Contracts\GoogleCalendarClientFactoryContract;
use App\Services\GoogleCalendar\GoogleCalendarClientFactory;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Tests\Support\NoNetworkGoogleCalendarClientFactory;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->app->bind(
            GoogleCalendarClientFactoryContract::class,
            fn (): NoNetworkGoogleCalendarClientFactory => new NoNetworkGoogleCalendarClientFactory(
                new GoogleCalendarClientFactory,
            ),
        );
    }
}
