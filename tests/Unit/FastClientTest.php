<?php

namespace Tests\Unit;

use App\FastClient;
use PHPUnit\Framework\TestCase;

class FastClientTest extends TestCase
{
    public function test_symbol_stays_in_one_url_segment(): void
    {
        $this->assertSame('EUR%2FUSD', FastClient::segment('EUR/USD'));
    }
}
