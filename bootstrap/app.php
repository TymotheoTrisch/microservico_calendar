<?php

use App\Http\Middleware\ApplyInternalRateLimit;
use App\Http\Middleware\ApplyAdminAuthEndpointRateLimit;
use App\Http\Middleware\ApplyAdminSecurityHeaders;
use App\Http\Middleware\ApplyAuthEndpointRateLimit;
use App\Http\Middleware\AuditConsumerRequest;
use App\Http\Middleware\AuthenticateAdminRequest;
use App\Http\Middleware\AuthenticateAppSession;
use App\Http\Middleware\AuthenticateOperationalRequest;
use App\Http\Middleware\AuthorizeAdminPermission;
use App\Http\Middleware\AuthorizeInternalConsumer;
use App\Http\Middleware\AuthorizeInternalOperation;
use App\Http\Middleware\AuthorizeInternalScope;
use App\Http\Middleware\ProfileApiRequest;
use App\Http\Middleware\AuthorizeSyncAdministration;
use App\Http\Middleware\SetRequestContext;
use App\Http\Middleware\ValidateInternalRequestOrigin;
use App\Support\Http\AdminApiResponse;
use App\Support\Http\ApiErrorResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(
            at: '*',
            headers: SymfonyRequest::HEADER_X_FORWARDED_FOR
                | SymfonyRequest::HEADER_X_FORWARDED_HOST
                | SymfonyRequest::HEADER_X_FORWARDED_PORT
                | SymfonyRequest::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->api(prepend: [SetRequestContext::class]);
        $middleware->api(append: [ProfileApiRequest::class]);
        $middleware->alias([
            'operational.auth' => AuthenticateOperationalRequest::class,
            'app.auth' => AuthenticateAppSession::class,
            'app.auth.rate_limit' => ApplyAuthEndpointRateLimit::class,
            'admin.auth.rate_limit' => ApplyAdminAuthEndpointRateLimit::class,
            'admin.security_headers' => ApplyAdminSecurityHeaders::class,
            'internal.origin' => ValidateInternalRequestOrigin::class,
            'internal.rate_limit' => ApplyInternalRateLimit::class,
            'internal.audit' => AuditConsumerRequest::class,
            'internal.scope' => AuthorizeInternalScope::class,
            'internal.operation' => AuthorizeInternalOperation::class,
            'internal.consumer' => AuthorizeInternalConsumer::class,
            'sync.admin' => AuthorizeSyncAdministration::class,
            'admin.auth' => AuthenticateAdminRequest::class,
            'admin.permission' => AuthorizeAdminPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $throwable) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (Throwable $throwable, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            if ($request->is('api/admin/*')) {
                if ($throwable instanceof ValidationException) {
                    return AdminApiResponse::error(
                        request: $request,
                        code: 'admin.validation_failed',
                        message: 'A requisicao administrativa contem dados invalidos.',
                        status: 422,
                        details: $throwable->errors(),
                    );
                }

                if ($throwable instanceof HttpExceptionInterface) {
                    $status = $throwable->getStatusCode();

                    return AdminApiResponse::error(
                        request: $request,
                        code: match ($status) {
                            401 => 'admin.auth_required',
                            403 => 'admin.permission_denied',
                            404 => 'admin.not_found',
                            405 => 'admin.method_not_allowed',
                            429 => 'admin.too_many_requests',
                            default => 'admin.http_error',
                        },
                        message: match ($status) {
                            401 => 'Autenticacao administrativa e obrigatoria.',
                            403 => 'Voce nao possui permissao para acessar este recurso administrativo.',
                            404 => 'Recurso administrativo nao encontrado.',
                            405 => 'Metodo nao permitido para este recurso administrativo.',
                            429 => 'Muitas requisicoes administrativas.',
                            default => 'A requisicao administrativa nao pode ser processada.',
                        },
                        status: $status,
                    );
                }

                return AdminApiResponse::error(
                    request: $request,
                    code: 'admin.internal_error',
                    message: 'Ocorreu um erro inesperado no painel administrativo.',
                    status: 500,
                    details: config('app.debug') ? [
                        'exception' => $throwable::class,
                        'message' => $throwable->getMessage(),
                    ] : [],
                );
            }

            return ApiErrorResponse::fromThrowable($request, $throwable);
        });
    })->create();
