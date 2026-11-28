<?php

namespace App\Support;

use App\Models\Competition;
use Illuminate\Http\Request;

/** Resolves the competition an admin request operates on (?competition_id=…, default competition otherwise). */
final class CurrentCompetition
{
    public static function resolve(Request $request): Competition
    {
        if ($id = $request->integer('competition_id')) {
            return Competition::query()->findOrFail($id);
        }

        return Competition::default() ?? abort(404, 'No competition has been configured.');
    }
}
