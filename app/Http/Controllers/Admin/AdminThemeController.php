<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminThemeController extends Controller
{
    /** Saves the signed-in person's own light/dark choice. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['theme' => 'required|in:dark,light']);

        // A look preference, not an account change: no model events or audit entry.
        $request->user()->forceFill(['admin_theme' => $data['theme']])->saveQuietly();

        return response()->json(['theme' => $data['theme']]);
    }
}
