<?php

namespace Tests\Feature\Api\V1\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Requests come from a configured SPA origin, so Sanctum starts the session (cookie auth).
 */
abstract class AuthTestCase extends TestCase
{
    use RefreshDatabase;

    protected const SPA_ORIGIN = 'http://spa.menel.test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['spa.menel.test']]);
        $this->withHeaders(['Origin' => self::SPA_ORIGIN, 'Referer' => self::SPA_ORIGIN.'/']);
    }
}
