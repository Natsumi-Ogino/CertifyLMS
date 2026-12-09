<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\AiChat\GeminiGateway;
use App\Services\Certificate\MpdfCertificatePdfGenerator;
use App\Services\Contracts\CertificatePdfGeneratorContract;
use App\Services\Contracts\GeminiGatewayContract;
use App\Services\Contracts\GoogleCalendarClientFactoryContract;
use App\Services\Contracts\GoogleCalendarGatewayContract;
use App\Services\Contracts\StripeGatewayContract;
use App\Services\GoogleCalendar\GoogleCalendarClientFactory;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\Stripe\StripeGateway;
use App\View\Composers\EnrollmentSwitcherComposer;
use App\View\Composers\NotificationBadgeComposer;
use App\View\Composers\SectionPageMetaComposer;
use App\View\Composers\SidebarBadgeComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(GeminiGatewayContract::class, GeminiGateway::class);
        $this->app->bind(CertificatePdfGeneratorContract::class, MpdfCertificatePdfGenerator::class);
        $this->app->bind(GoogleCalendarClientFactoryContract::class, GoogleCalendarClientFactory::class);
        $this->app->bind(GoogleCalendarGatewayContract::class, GoogleCalendarGateway::class);
        $this->app->bind(StripeGatewayContract::class, StripeGateway::class);
    }

    public function boot(): void
    {
        View::composer('layouts._partials.sidebar-*', SidebarBadgeComposer::class);
        View::composer('layouts._partials.topbar', NotificationBadgeComposer::class);
        View::composer('components.enrollment-switcher', EnrollmentSwitcherComposer::class);
        View::composer('learning.sections.show', SectionPageMetaComposer::class);
    }
}
