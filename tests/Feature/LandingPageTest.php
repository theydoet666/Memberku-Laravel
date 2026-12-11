<?php

namespace Tests\Feature;

use Tests\TestCase;

class LandingPageTest extends TestCase
{
    public function test_landing_page_is_available_for_guests(): void
    {
        $this->withoutVite();

        $this->get('/')
            ->assertOk()
            ->assertSee('MEMBERKU')
            ->assertSee('Satu akun.')
            ->assertSee('Banyak membership.');
    }

    public function test_landing_page_exposes_login_and_registration_entry_points(): void
    {
        $this->withoutVite();

        $this->get('/')
            ->assertOk()
            ->assertSee('Masuk')
            ->assertSee('Daftar');
    }
}
