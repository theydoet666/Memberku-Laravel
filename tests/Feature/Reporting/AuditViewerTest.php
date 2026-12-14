<?php

namespace Tests\Feature\Reporting;

use App\Domain\Audit\ActivityLogger;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Tenant\Enums\BusinessRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class AuditViewerTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_reports_and_audit_routes_enforce_role_and_tenant_isolation(): void
    {
        $ownerA = $this->createCustomer();
        $managerA = $this->createCustomer();
        $staffA = $this->createCustomer();
        $ownerB = $this->createCustomer();

        $businessA = $this->createBusinessFor($ownerA);
        $businessB = $this->createBusinessFor($ownerB);

        $this->addMember($businessA, $managerA, BusinessRole::Manager);
        $this->addMember($businessA, $staffA, BusinessRole::Staff);

        app(ActivityLogger::class)->log('tenant.test_event', $ownerA, $businessA, $businessA, ['secret' => 'ok']);
        app(ActivityLogger::class)->log('tenant.b_secret_action', $ownerB, $businessB, $businessB);

        // Staff cannot access reports or audit log.
        $this->actingAs($staffA)->get(route('business.reports.index', $businessA))->assertForbidden();
        $this->actingAs($staffA)->get(route('business.audit.index', $businessA))->assertForbidden();
        $this->actingAs($staffA)->get(route('business.members.import', $businessA))->assertOk();

        // Manager & Owner can access reports and audit log, and only see their tenant's logs.
        $this->actingAs($managerA)->get(route('business.reports.index', $businessA))->assertOk();
        $this->actingAs($ownerA)
            ->get(route('business.audit.index', $businessA))
            ->assertOk()
            ->assertSee('tenant.test_event')
            ->assertDontSee('tenant.b_secret_action');

        // Cross-tenant access blocked.
        $this->actingAs($ownerB)->get(route('business.reports.index', $businessA))->assertForbidden();
        $this->actingAs($ownerB)->get(route('business.audit.index', $businessA))->assertForbidden();
    }

    public function test_platform_audit_is_restricted_to_super_admin(): void
    {
        $owner = $this->createCustomer();
        $superAdmin = $this->createCustomer(['platform_role' => PlatformRole::SuperAdmin->value]);

        $this->actingAs($owner)->get(route('platform.audit'))->assertForbidden();
        $this->actingAs($superAdmin)->get(route('platform.audit'))->assertOk();
    }
}
