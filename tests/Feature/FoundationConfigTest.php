<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FoundationConfigTest extends TestCase
{
    public function test_application_uses_utc_and_indonesian_locale(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('id', config('app.locale'));
    }

    public function test_database_session_uses_utc_and_expected_collation(): void
    {
        $this->assertSame('mysql', config('database.default'));

        $session = DB::selectOne('select @@session.time_zone as time_zone, @@collation_connection as collation');

        $this->assertSame('+00:00', $session->time_zone);
        $this->assertSame('utf8mb4_0900_ai_ci', $session->collation);
    }
}
