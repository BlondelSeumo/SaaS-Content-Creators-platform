<?php

namespace App\Http\Controllers;

use App\Model\User;
use App\Services\YearInReviewCards;
use App\Services\YearInReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class YearInReviewController extends Controller
{
    /** The owner's recap as a stories-viewer payload. */
    public function show(Request $request, int $year, YearInReviewService $service, YearInReviewCards $cards): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless((bool) getSetting('stories.stories_enabled', false), 404);

        return response()->json(['stories' => [$cards->story($service->forUser($user, $year), $user)]])
            ->header('Cache-Control', 'private, no-store');
    }
}
