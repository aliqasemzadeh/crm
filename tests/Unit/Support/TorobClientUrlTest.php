<?php

namespace Tests\Unit\Support;

use App\Support\TorobChallengeGuard;
use App\Support\TorobClient;
use RuntimeException;
use Tests\TestCase;

class TorobClientUrlTest extends TestCase
{
    public function test_product_key_is_extracted_from_torob_url(): void
    {
        $client = new TorobClient(new TorobChallengeGuard);

        $this->assertSame(
            'cb331b3d-917f-490e-92a9-7a10106d9673',
            $client->extractProductKey('https://torob.com/p/cb331b3d-917f-490e-92a9-7a10106d9673/pentium-g2030/'),
        );
    }

    public function test_search_page_url_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);

        (new TorobClient(new TorobChallengeGuard))
            ->extractProductKey('https://torob.com/search/?query=g2030');
    }
}
