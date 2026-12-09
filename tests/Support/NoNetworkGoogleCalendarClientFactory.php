<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Contracts\GoogleCalendarClientFactoryContract;
use Google\Client as GoogleClient;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;

final class NoNetworkGoogleCalendarClientFactory implements GoogleCalendarClientFactoryContract
{
    public function __construct(private readonly GoogleCalendarClientFactoryContract $inner) {}

    public function make(): GoogleClient
    {
        $client = $this->inner->make();
        $client->setHttpClient(new GuzzleClient(['handler' => new MockHandler]));

        return $client;
    }
}
