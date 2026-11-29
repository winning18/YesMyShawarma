<?php

namespace App\Http\Controllers;

use App\Services\Users\AppearanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Each person's own Dark mode switch, from their menu (2026-11-29). */
class AppearanceController extends Controller
{
    public function update(Request $request, AppearanceService $appearance): RedirectResponse
    {
        $request->validate(['dark' => ['nullable', 'boolean']]);

        $appearance->setFor($request->user(), $request->boolean('dark') ? AppearanceService::DARK : AppearanceService::LIGHT);

        return back();
    }
}
