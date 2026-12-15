<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\PlatformOperationsService;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

class PlatformOperationsController extends Controller
{
    public function __invoke(PlatformOperationsService $operations): View
    {
        return view('platform.operations', [
            'overview' => $operations->overview(),
            'subscriptionSummary' => $operations->subscriptionSummary(),
        ]);
    }
}
