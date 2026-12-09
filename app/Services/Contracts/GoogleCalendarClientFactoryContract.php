<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use Google\Client as GoogleClient;

interface GoogleCalendarClientFactoryContract
{
    public function make(): GoogleClient;
}
