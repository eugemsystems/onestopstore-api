<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AIAnalyticsService;
use App\Services\ChatbotSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AIAnalyticsController extends Controller
{
    public function __construct(private AIAnalyticsService $service) {}

    public function index()
    {
        $history = session('ai_analytics_history', []);
        return view('admin.ai-analytics.index', compact('history'));
    }

    public function query(Request $request)
    {
        $request->validate(['question' => 'required|string|min:5|max:500']);

        // Two AI calls (write the query, then the report) can take a while on a thinking model.
        @set_time_limit(180);

        $question = trim($request->input('question'));

        // Cache by provider + question for 10 minutes. Only GOOD answers are cached: a failure (no credit, bad key,
        // quota...) must not stick for 10 minutes after it has been fixed.
        $cacheKey = 'ai_analytics:' . $this->service->getActiveProvider() . ':' . md5($question);
        $result = Cache::get($cacheKey);
        if (!is_array($result)) {
            $result = $this->service->answer($question);
            if ($result['success'] ?? false) {
                Cache::put($cacheKey, $result, now()->addMinutes(10));
            }
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($result);
        }

        // Store last 10 questions in session history
        $history   = session('ai_analytics_history', []);
        $history   = array_slice(array_merge([['question' => $question, 'time' => now()->format('H:i')]], $history), 0, 10);
        session(['ai_analytics_history' => $history]);

        return back()->with([
            'result'   => $result,
            'question' => $question,
        ]);
    }

    /** Switch the AI provider used by this page (saved in the database; applies to every admin). */
    public function saveProvider(Request $request)
    {
        $data = $request->validate(['provider' => ['required', 'in:' . implode(',', array_keys(AIAnalyticsService::allProviders()))]]);
        ChatbotSettings::saveAnalyticsProvider($data['provider']);

        return back()->with('provider_saved', 'AI Analytics now uses ' . AIAnalyticsService::allProviders()[$data['provider']]['name'] . '.');
    }

    /** Connectivity check for a provider (default: the active one). */
    public function testConnection(Request $request): JsonResponse
    {
        $provider = $request->input('provider');
        $provider = is_string($provider) && array_key_exists($provider, AIAnalyticsService::allProviders()) ? $provider : null;

        return response()->json((new AIAnalyticsService($provider))->ping());
    }

    public function clearHistory(Request $request)
    {
        session()->forget('ai_analytics_history');
        return back();
    }
}
