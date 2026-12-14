<?php

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\Enums\ReportExportStatus;
use App\Domain\Reporting\Enums\ReportExportType;
use App\Domain\Reporting\MemberImportService;
use App\Domain\Reporting\ReportExportService;
use App\Domain\Reporting\ReportFilters;
use App\Domain\Tenant\Enums\BusinessRole;
use App\Models\Membership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class ReportExportAndImportTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_queued_member_export_minimizes_pii_and_isolates_tenants(): void
    {
        Storage::fake('local');

        $ownerA = $this->createCustomer();
        $ownerB = $this->createCustomer();
        $businessA = $this->createBusinessFor($ownerA);
        $businessB = $this->createBusinessFor($ownerB);

        $customerA = $this->createCustomer([
            'name' => '=SUM(1+1)',
            'email' => 'alice.member@example.com',
            'phone' => '081234567890',
        ]);
        $customerB = $this->createCustomer([
            'name' => 'Tenant B Secret',
            'email' => 'secretb@example.com',
            'phone' => '089999999999',
        ]);

        Membership::factory()->forBusiness($businessA)->forCustomer($customerA)->create();
        Membership::factory()->forBusiness($businessB)->forCustomer($customerB)->create();

        $exportService = app(ReportExportService::class);
        $export = $exportService->requestExport(
            $businessA,
            $ownerA,
            ReportExportType::Members,
            ReportFilters::fromArray([]),
        );

        $this->assertSame(ReportExportStatus::Completed, $export->status);
        $this->assertSame(1, $export->row_count);

        $csv = Storage::disk('local')->get((string) $export->file_path);
        $this->assertStringNotContainsString('alice.member@example.com', $csv);
        $this->assertStringNotContainsString('081234567890', $csv);
        $this->assertStringContainsString('al***@example.com', $csv);
        $this->assertStringContainsString('081******890', $csv);
        // CSV formula injection neutralized.
        $this->assertStringContainsString("'=SUM(1+1)", $csv);
        // Tenant B data never leaked.
        $this->assertStringNotContainsString('Tenant B Secret', $csv);

        // Tenant B owner cannot download Tenant A export.
        $this->actingAs($ownerB)
            ->get(route('business.reports.exports.download', [$businessB, $export]))
            ->assertNotFound();

        // Staff without report.export permission cannot download.
        $staffA = $this->createCustomer();
        $this->addMember($businessA, $staffA, BusinessRole::Staff);
        $this->actingAs($staffA)
            ->get(route('business.reports.exports.download', [$businessA, $export]))
            ->assertForbidden();

        // Owner A can download.
        $this->actingAs($ownerA)
            ->get(route('business.reports.exports.download', [$businessA, $export]))
            ->assertOk();
    }

    public function test_member_csv_import_supports_dry_run_preview_and_idempotent_execution(): void
    {
        $owner = $this->createCustomer();
        $business = $this->createBusinessFor($owner);

        $existingMemberUser = $this->createCustomer(['email' => 'existing@example.com']);
        Membership::factory()->forBusiness($business)->forCustomer($existingMemberUser)->create();

        $newUser = $this->createCustomer(['email' => 'newmember@example.com']);
        $phoneUser = $this->createCustomer(['phone' => '081234500001']);

        $csv = implode("\n", [
            'email,phone',
            'newmember@example.com,',
            ',081234500001',
            'existing@example.com,',
            'newmember@example.com,',
            'not-an-email,',
            'missing@example.com,',
        ]);

        $importer = app(MemberImportService::class);

        $preview = $importer->preview($business, $owner, $csv);
        $this->assertSame(6, $preview['total_rows']);
        $this->assertSame(2, $preview['valid_count']);
        $this->assertSame(2, $preview['duplicate_count']);
        $this->assertSame(2, $preview['error_count']);
        // Dry-run must not persist memberships.
        $this->assertSame(1, $business->memberships()->count());

        $result = $importer->execute($business, $owner, $csv);
        $this->assertSame(2, $result['imported_count']);
        $this->assertSame(2, $result['duplicate_count']);
        $this->assertSame(2, $result['error_count']);
        $this->assertSame(3, $business->memberships()->count());

        $this->assertDatabaseHas('memberships', [
            'business_id' => $business->getKey(),
            'customer_id' => $newUser->getKey(),
        ]);
        $this->assertDatabaseHas('memberships', [
            'business_id' => $business->getKey(),
            'customer_id' => $phoneUser->getKey(),
        ]);

        // Re-running the same import is idempotent.
        $secondRun = $importer->execute($business, $owner, $csv);
        $this->assertSame(0, $secondRun['imported_count']);
        $this->assertSame(4, $secondRun['duplicate_count']);
        $this->assertSame(3, $business->memberships()->count());
    }
}
