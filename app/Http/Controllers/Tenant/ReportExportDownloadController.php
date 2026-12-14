<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Tenant\BusinessContext;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\ReportExport;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportDownloadController extends Controller
{
    public function __invoke(Business $business, ReportExport $reportExport, BusinessContext $context): StreamedResponse
    {
        abort_unless($context->business->is($business), 404);
        abort_unless($reportExport->business_id === $business->getKey(), 404);

        Gate::authorize('download', $reportExport);

        abort_unless($reportExport->isDownloadable(), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists((string) $reportExport->file_path), 404);

        return $disk->download(
            (string) $reportExport->file_path,
            $reportExport->file_name ?: 'report.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
