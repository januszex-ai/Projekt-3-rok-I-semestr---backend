<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EnsureUserIsActiveTest extends TestCase
{
    private function handle(?User $user): Response
    {
        $request = Request::create('/test');
        $request->setUserResolver(fn () => $user);

        /** @var Response */
        return (new EnsureUserIsActive)->handle($request, fn () => new Response('passed'));
    }

    public function test_active_user_passes(): void
    {
        $this->assertSame('passed', $this->handle(new User)->getContent());
    }

    public function test_guest_passes_so_auth_middleware_can_answer_401(): void
    {
        $this->assertSame('passed', $this->handle(null)->getContent());
    }

    public function test_inactive_user_is_forbidden(): void
    {
        $user = new User;
        $user->is_active = false;

        try {
            $this->handle($user);
            $this->fail('Expected 403');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
            $this->assertSame('Your account is inactive.', $e->getMessage());
        }
    }
}
