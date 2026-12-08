<?php

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\AuthenticationException;
use Spatie\Permission\Exceptions\UnauthorizedException as SpatieUnauthorizedException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tymon\JWTAuth\Exceptions\JWTException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );

        // Domain & business rule violations (403, 409, 422, etc.)
        $exceptions->render(fn (BusinessRuleException $e, Request $request) => Controller::error(
            message: $e->getMessage(),
            statusCode: $e->getStatusCode(),
            errors: $e->getErrors()
        ));

        // Input validation errors (422)
        $exceptions->render(fn (ValidationException $e, Request $request) => Controller::error(
            message: 'Validation failed.',
            statusCode: 422,
            errors: $e->errors()
        ));

        // Unauthenticated or invalid/expired JWT token (401)
        $exceptions->render(fn (AuthenticationException|JWTException $e, Request $request) => Controller::error(
                    message: 'Unauthenticated. Please provide a valid access token.',
                    statusCode: 401
        ));
        
        // Forbidden by Spatie middleware or Eloquent Policy (403)
        $exceptions->render(fn (SpatieUnauthorizedException|AccessDeniedHttpException $e, Request $request) => Controller::error(
            message: $e->getMessage() ?: 'You are not authorized to perform this action.',
            statusCode: 403
        ));

        // Missing model record or undefined route (404)
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            $message = $e->getPrevious() instanceof ModelNotFoundException
                ? 'The requested resource was not found.'
                : 'The requested API endpoint does not exist.';

            return Controller::error(message: $message, statusCode: 404);
        });

        // Wrong HTTP verb (405)
        $exceptions->render(fn (MethodNotAllowedHttpException $e, Request $request) => Controller::error(
            message: 'HTTP method is not allowed for this endpoint.',
            statusCode: 405
        ));

        // Fallback for any unhandled HTTP or server exceptions (500)
        $exceptions->render(function (Throwable $e, Request $request) {
            $statusCode = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
            $message = $statusCode === 500 && ! config('app.debug')
                ? 'An unexpected internal server error occurred.'
                : ($e->getMessage() ?: 'An unexpected error occurred.');

            return Controller::error(message: $message, statusCode: $statusCode);
        });
    })->create();
