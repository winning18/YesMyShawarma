<?php

namespace App\Http\Controllers;

use App\Services\Users\DisplayChoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Saves a person's display choice in the background as they switch (2026-11-30). */
class DisplayChoiceController extends Controller
{
    public function update(Request $request, DisplayChoiceService $displays): JsonResponse
    {
        $data = $request->validate([
            'screen' => ['required', Rule::in(DisplayChoiceService::SCREENS)],
            'format' => ['required', Rule::in(array_keys(DisplayChoiceService::FORMATS))],
        ]);

        $displays->set($request->user(), $data['screen'], $data['format']);

        return response()->json(['format' => $displays->for($request->user()->fresh(), $data['screen'])]);
    }
}
