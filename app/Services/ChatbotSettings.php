<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which AI provider (and model) the admin chatbot uses. Stored in the DB so an admin/developer can
 * switch at any time from the chatbot page; the .env values are only the defaults when nothing is saved.
 */
class ChatbotSettings
{
    public const PROVIDERS = [
        'anthropic' => 'Claude (Anthropic)',
        'gemini' => 'Gemini (Google)',
    ];

    public static function label(string $provider): string
    {
        return self::PROVIDERS[$provider] ?? ucfirst($provider);
    }

    /** The provider the chatbot currently uses. */
    public static function provider(): string
    {
        $saved = self::read('provider');
        if ($saved && isset(self::PROVIDERS[$saved])) {
            return $saved;
        }

        $default = (string) config('services.admin_chatbot.provider', 'gemini');

        return isset(self::PROVIDERS[$default]) ? $default : 'gemini';
    }

    /** Default model from .env / config (used when no override is saved). */
    public static function defaultModel(string $provider): string
    {
        return $provider === 'gemini'
            ? (string) config('services.admin_chatbot.gemini_model', 'gemini-2.0-flash')
            : (string) config('services.admin_chatbot.model', 'claude-sonnet-5-5');
    }

    /** Saved model override for a provider, or null. */
    public static function modelOverride(string $provider): ?string
    {
        $value = trim((string) self::read("model_{$provider}"));

        return $value !== '' ? $value : null;
    }

    /** The model actually used for a provider. */
    public static function model(string $provider): string
    {
        return self::modelOverride($provider) ?? self::defaultModel($provider);
    }

    public static function apiKey(string $provider): string
    {
        return (string) config($provider === 'gemini' ? 'services.ai_providers.gemini.key' : 'services.ai_providers.anthropic.key');
    }

    /** Masked key for display, never the real key. */
    public static function keyHint(string $provider): string
    {
        $key = self::apiKey($provider);

        return $key === '' ? 'not set' : substr($key, 0, 6) . '…' . substr($key, -4);
    }

    /** Everything the settings panel needs. */
    public static function overview(): array
    {
        $out = ['active' => self::provider(), 'fallback' => self::fallbackEnabled(), 'providers' => []];
        foreach (self::PROVIDERS as $id => $label) {
            $out['providers'][$id] = [
                'id' => $id,
                'label' => $label,
                'key_set' => self::apiKey($id) !== '',
                'key_hint' => self::keyHint($id),
                'default_model' => self::defaultModel($id),
                'model_override' => self::modelOverride($id),
                'model' => self::model($id),
            ];
        }

        return $out;
    }

    /** Provider an admin chose on the AI Analytics page, or null (then AI_PROVIDER decides). */
    public static function analyticsProvider(): ?string
    {
        $v = self::read('analytics_provider');

        return $v ? strtolower($v) : null;
    }

    public static function saveAnalyticsProvider(string $provider): void
    {
        self::write('analytics_provider', strtolower($provider));
    }

    /** When the active provider is busy / out of quota, carry on with the other one (if it has a key). Off by default. */
    public static function fallbackEnabled(): bool
    {
        return self::read('fallback') === '1';
    }

    public static function save(string $provider, array $modelOverrides, ?bool $fallback = null): void
    {
        self::write('provider', $provider);
        if ($fallback !== null) {
            self::write('fallback', $fallback ? '1' : '0');
        }
        foreach (array_keys(self::PROVIDERS) as $id) {
            self::write("model_{$id}", trim((string) ($modelOverrides[$id] ?? '')));
        }
    }

    private static function read(string $key): ?string
    {
        try {
            if (!Schema::hasTable('chatbot_settings')) {
                return null;
            }

            return DB::table('chatbot_settings')->where('key', $key)->value('value');
        } catch (\Throwable) {
            return null;
        }
    }

    private static function write(string $key, string $value): void
    {
        DB::table('chatbot_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
    }
}
