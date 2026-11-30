<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\AdminChatbotService;
use App\Services\ChatbotSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Admin > Ask Raines. Admin/developer get the full-access assistant; Staff Raines get an assistant
 * limited to the orders they handled. Everyone else is refused. The scope is decided server-side
 * from the logged-in user's role in AdminChatbotService, never from anything the browser sends.
 *
 * Admin/developer can also switch the AI provider (Claude / Gemini) and test the connection here.
 */
class AdminChatbotController extends Controller
{
    public function index()
    {
        $scope = AdminChatbotService::scopeFor(auth()->user());
        abort_unless($scope, 403, 'You do not have access to the chatbot.');

        return view('admin.chatbot.index', [
            'scope' => $scope,
            'ai' => ChatbotSettings::overview(),
        ]);
    }

    /** Switch the provider / model overrides. Full-access roles only. */
    public function saveSettings(Request $request): JsonResponse
    {
        if (AdminChatbotService::scopeFor($request->user()) !== 'full') {
            return response()->json(['message' => 'Only an admin or developer can change the AI settings.'], 403);
        }

        $data = $request->validate([
            'provider' => ['required', 'in:' . implode(',', array_keys(ChatbotSettings::PROVIDERS))],
            'fallback' => ['nullable', 'boolean'],
            'models' => ['nullable', 'array'],
            'models.*' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\-:\/]*$/'],
        ], [
            'models.*.regex' => 'A model name can only contain letters, numbers and . _ - : /',
        ]);

        $before = ChatbotSettings::provider();
        ChatbotSettings::save($data['provider'], (array) ($data['models'] ?? []), isset($data['fallback']) ? (bool) $data['fallback'] : null);

        try {
            ActivityLogger::make()->useLog('chatbot')->event('updated')
                ->log("{$request->user()->name} set the chatbot AI provider to " . ChatbotSettings::label($data['provider']) . ($before !== $data['provider'] ? ' (was ' . ChatbotSettings::label($before) . ')' : ''));
        } catch (\Throwable $e) {
            // audit log is best effort
        }

        return response()->json(['message' => 'Saved. The chatbot now uses ' . ChatbotSettings::label($data['provider']) . '.', 'ai' => ChatbotSettings::overview()]);
    }

    /** Connectivity check for the chosen provider (default: the active one). Full-access roles only. */
    public function testConnection(Request $request, AdminChatbotService $bot): JsonResponse
    {
        if (AdminChatbotService::scopeFor($request->user()) !== 'full') {
            return response()->json(['message' => 'Only an admin or developer can test the connection.'], 403);
        }

        $limiterKey = 'admin-chatbot-test:' . $request->user()->id;
        if (RateLimiter::tooManyAttempts($limiterKey, 10)) {
            return response()->json(['message' => 'Too many tests. Please wait a minute.'], 429);
        }
        RateLimiter::hit($limiterKey, 60);

        $provider = $request->input('provider');
        $model = $request->input('model');

        return response()->json($bot->testConnection(is_string($provider) ? $provider : null, is_string($model) ? trim($model) : null));
    }

    public function message(Request $request, AdminChatbotService $bot): JsonResponse
    {
        $user = $request->user();
        if (!AdminChatbotService::scopeFor($user)) {
            return response()->json(['message' => 'You do not have access to the chatbot.'], 403);
        }

        // Plain structural check only. No length rule here: earlier assistant answers (long tables) are sent back
        // as history and must never block a new question. Lengths are handled below with friendly messages.
        $valid = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'messages' => ['required', 'array', 'min:1', 'max:100'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string'],
        ]);
        if ($valid->fails()) {
            return response()->json(['message' => 'Please type a question.'], 422);
        }

        $all = array_values($request->input('messages'));
        $last = end($all);
        if ($last['role'] !== 'user' || trim((string) $last['content']) === '') {
            return response()->json(['message' => 'Please type a question.'], 422);
        }
        if (mb_strlen((string) $last['content']) > 2000) {
            return response()->json(['message' => 'Your question is too long. Please keep it under 2,000 characters.'], 422);
        }

        // Keep the last turns only, trim long earlier turns, make sure it starts with the user, strip anything but role/content.
        $history = collect($all)
            ->map(fn ($m) => ['role' => $m['role'], 'content' => mb_substr((string) $m['content'], 0, $m['role'] === 'assistant' ? 6000 : 2000)])
            ->take(-12)->values()->all();
        while ($history && $history[0]['role'] !== 'user') {
            array_shift($history);
        }
        if (!$history) {
            return response()->json(['message' => 'Please type a question.'], 422);
        }

        $limiterKey = 'admin-chatbot:' . $user->id;
        if (RateLimiter::tooManyAttempts($limiterKey, 20)) {
            return response()->json(['message' => 'You are asking too fast. Please wait a moment and try again.'], 429);
        }
        RateLimiter::hit($limiterKey, 60);

        // Daily allowance per person, so one person (or a runaway loop) can't use up the AI account's quota for everyone.
        $dailyLimit = (int) config('services.admin_chatbot.daily_limit', 300);
        $dayKey = 'admin-chatbot-day:' . $user->id;
        if ($dailyLimit > 0 && RateLimiter::tooManyAttempts($dayKey, $dailyLimit)) {
            return response()->json(['message' => "You have reached today's limit of {$dailyLimit} questions. It resets within 24 hours; an admin can raise it if needed."], 429);
        }
        RateLimiter::hit($dayKey, 86400);

        $question = end($history)['content'];

        try {
            // conversation_id ties follow-up questions to what was looked up earlier in the same chat (per person)
            $conversationId = is_string($request->input('conversation_id')) ? $request->input('conversation_id') : null;
            $result = $bot->chat($user, $history, $conversationId);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Something went wrong. Please try again.'], 500);
        }

        try {
            ActivityLogger::make()->useLog('chatbot')->event('asked')
                ->log(mb_substr("{$user->name} asked the chatbot ({$result['provider']}): {$question}", 0, 500));
        } catch (\Throwable $e) {
            // audit log is best effort
        }

        return response()->json(['reply' => $result['reply'], 'tools' => $result['tools']]);
    }
}
