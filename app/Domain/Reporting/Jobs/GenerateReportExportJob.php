<?php

namespace App\Domain\Reporting\Jobs;

use App\Domain\Reporting\ReportExportService;
use App\Models\ReportExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateReportExportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public readonly int $reportExportId) {}

    public function handle(ReportExportService $exports): void
    {
        $export = ReportExport::query()->with(['business', 'requester'])->find($this->reportExportId);

        if ($export === null) {
            return;
        }

        $exports->process($export);
    }
}
