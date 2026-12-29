<?php

namespace Tests\Unit\Support;

use App\Support\TorobChallengeException;
use App\Support\TorobChallengeGuard;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TorobChallengeGuardTest extends TestCase
{
    public function test_challenge_pauses_further_requests(): void
    {
        Cache::flush();
        $guard = new TorobChallengeGuard;
        $exception = $guard->activate();

        $this->assertInstanceOf(TorobChallengeException::class, $exception);
        $this->expectException(TorobChallengeException::class);
        $guard->ensureRequestsAllowed();
    }
}
