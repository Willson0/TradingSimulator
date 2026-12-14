<?php

namespace Tests\Feature;

use Tests\TestCase;

class LoginPageTest extends TestCase
{
    public function test_only_external_mode_exposes_fast_settings(): void
    {
        config(['fast.enabled' => false]);
        $this->get('/')->assertOk()->assertDontSee('name="fast"', false);
        config(['fast.enabled' => true]);
        $this->get('/')->assertOk()->assertSee('name="fast"', false);
    }
}
