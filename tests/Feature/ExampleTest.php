<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Trang gốc điều hướng thẳng vào sơ đồ bàn của quầy POS.
     */
    public function test_root_redirects_to_pos_board(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('order.pos'));
    }
}
