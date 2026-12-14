<?php

namespace App\Models;

use App\Domain\Reporting\Enums\ReportExportStatus;
use App\Domain\Reporting\Enums\ReportExportType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportExport extends Model
{
    protected $fillable = [
        'business_id',
        'requested_by',
        'report_type',
        'filters',
        'status',
        'file_path',
        'file_name',
        'row_count',
        'error_message',
        'completed_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'report_type' => ReportExportType::class,
            'status' => ReportExportStatus::class,
            'filters' => 'array',
            'row_count' => 'integer',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isDownloadable(): bool
    {
        return $this->status === ReportExportStatus::Completed
            && $this->file_path !== null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
