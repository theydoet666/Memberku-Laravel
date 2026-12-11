<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_unknown_route_renders_the_custom_not_found_page(): void
    {
        $this->get('/halaman-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan');
    }

    public function test_custom_forbidden_and_server_error_views_exist(): void
    {
        $this->assertTrue(view()->exists('errors.403'));
        $this->assertTrue(view()->exists('errors.404'));
        $this->assertTrue(view()->exists('errors.500'));
    }
}
