<?php

namespace App\OpenApi;

use Dedoc\Scramble\Configuration\SecurityDocumentationContext;
use Dedoc\Scramble\Contracts\SecurityDocumentationStrategy;
use Dedoc\Scramble\GeneratorConfig;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;
use Dedoc\Scramble\Support\Generator\SecurityScheme;

class SanctumCookieSecurityStrategy implements SecurityDocumentationStrategy
{
    public function configure(SecurityDocumentationContext $context): GeneratorConfig
    {
        return (new MiddlewareAuthSecurityStrategy(
            middleware: ['auth', 'auth:*'],
            scheme: $this->scheme(),
        ))->configure($context);
    }

    private function scheme(): SecurityScheme
    {
        return SecurityScheme::apiKey('cookie', (string) config('session.cookie'))
            ->as('sanctumCookie')
            ->setDescription(<<<'MD'
                Sanctum SPA cookie authentication (no Bearer tokens).

                1. `GET /sanctum/csrf-cookie` – sets the `XSRF-TOKEN` cookie.
                2. `POST /api/v1/auth/login` – starts the session; the session cookie is set.
                3. Send every request with credentials (`withCredentials: true` / `credentials: "include"`)
                   from an origin listed in `SANCTUM_STATEFUL_DOMAINS` (`FRONTEND_URL`), and for
                   POST/PUT/PATCH/DELETE add the `X-XSRF-TOKEN` header with the value of the `XSRF-TOKEN` cookie.
                MD);
    }
}
