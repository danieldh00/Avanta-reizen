<?php

use App\Domains\Audit\PurgeAuditLogCommand;
use App\Domains\Identity\RejectAuthenticated;
use App\Domains\Identity\RejectBlockedUser;
use App\Domains\Identity\RequireTwoFactor;
use App\Domains\System\PruneCacheCommand;
use App\Support\Http\RejectBrokenText;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Pure JSON API: no web routes and no Blade. Everything lives under /api, plus the /up health check.
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([PurgeAuditLogCommand::class, PruneCacheCommand::class])
    ->withMiddleware(function (Middleware $middleware): void {
        // A login while logged in answers 409 in JSON instead of a redirect.
        $middleware->alias(['guest' => RejectAuthenticated::class]);
        // Sanctum SPA mode: requests from the SPA's own origin get the session cookie and CSRF protection.
        $middleware->statefulApi();
        // The web group only serves /sanctum/csrf-cookie (no web routes); Laravel itself limits it, not only nginx.
        $middleware->appendToGroup('web', 'throttle:csrf-cookie');
        // Text the database cannot store in a search or filter is a 422, not a 500.
        $middleware->appendToGroup('api', RejectBrokenText::class);
        // A blocked user is out at once, also with a login that was still waiting for the two-factor code.
        $middleware->appendToGroup('api', RejectBlockedUser::class);
        // Mandatory two-factor authentication (setting): until it is set up, only the setup routes answer.
        $middleware->appendToGroup('api', RequireTwoFactor::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => true);
        // A record that is gone: Laravel's own message names the class and the id.
        $exceptions->render(fn (NotFoundHttpException $exception): ?JsonResponse => $exception->getPrevious() instanceof ModelNotFoundException
            ? response()->json(['message' => 'Dit bestaat niet (meer).'], 404) : null);
    })->create();
