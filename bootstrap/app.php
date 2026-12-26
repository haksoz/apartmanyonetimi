<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            require __DIR__.'/../routes/payments.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\EnsurePromotedManagerMembership::class,
            \App\Http\Middleware\EnsureManagementCapacity::class,
        ]);

        $middleware->alias([
            'apartment'    => \App\Http\Middleware\RequireApartment::class,
            'owner'        => \App\Http\Middleware\EnsureOwner::class,
            'admin'        => \App\Http\Middleware\EnsureAdmin::class,
            'super_admin'  => \App\Http\Middleware\EnsureSuperAdmin::class,
            'subscriber'   => \App\Http\Middleware\EnsureSubscriber::class,
            'subscription.access' => \App\Http\Middleware\EnsureSubscriptionAccess::class,
            'subscriber.commerce' => \App\Http\Middleware\EnsureSubscriberCommerce::class,
            'building.panel' => \App\Http\Middleware\RedirectBuildingMembers::class,
            'feature'        => \App\Http\Middleware\EnsureSubscriptionFeature::class,
            'feature.export' => \App\Http\Middleware\EnsureReportExport::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
