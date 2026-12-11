<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Tenant\BusinessContext;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessUser;
use Illuminate\View\View;

class TeamMemberController extends Controller
{
    /**
     * Tenant-owned resource used to prove IDOR protection.
     *
     * The row is always checked against the active business context before the
     * policy runs. A known id from another tenant returns 404, never data.
     */
    public function __invoke(
        Business $business,
        BusinessUser $businessUser,
        BusinessContext $context,
    ): View {
        abort_unless($context->owns($businessUser), 404);

        $this->authorize('view', $businessUser);

        $businessUser->load('user');

        return view('business.team.show', [
            'context' => $context,
            'businessUser' => $businessUser,
        ]);
    }
}
