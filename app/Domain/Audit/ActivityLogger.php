<?php

namespace App\Domain\Audit;

use App\Models\ActivityLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ActivityLogger
{
    /**
     * Record a security or business event.
     *
     * Metadata must never contain passwords, raw tokens, or unnecessary PII.
     */
    public function log(
        string $action,
        ?User $actor = null,
        ?Business $business = null,
        ?Model $subject = null,
        array $metadata = [],
    ): ActivityLog {
        $request = request();

        return ActivityLog::create([
            'business_id' => $business?->getKey(),
            'actor_user_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'ip_address' => $request?->ip(),
            'user_agent' => Str::substr((string) $request?->userAgent(), 0, 500),
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
