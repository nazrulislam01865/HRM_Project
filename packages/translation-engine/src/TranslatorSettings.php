<?php

namespace Itqan\TranslationEngine;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Itqan\TranslationEngine\Models\TranslatorSetting;
use Throwable;

/**
 * Puts the translator choices made in the admin (table translator_settings) into
 * the same config values the rest of the code already reads (translation.enabled,
 * translation.driver, translation.api.*, translation.fallback.*), so nothing else
 * has to know where a setting came from. A value saved in the admin wins; anything
 * not saved there keeps its .env value.
 *
 * Called when the app starts and before every queued job, so a long-running
 * worker also picks up a change. The key is kept encrypted, in the database and
 * in the cache, and only decrypted here, in memory.
 */
class TranslatorSettings
{
    private const CACHE_KEY = 'translator_settings_v1';

    public const OPENAI_URL = 'https://api.openai.com/v1/chat/completions';

    public static function apply(): void
    {
        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn (): array => TranslatorSetting::query()->get()
                ->mapWithKeys(fn (TranslatorSetting $row): array => [$row->slot => [
                    'enabled' => $row->enabled,
                    'service' => $row->service,
                    'name' => $row->name,
                    'api_url' => $row->api_url,
                    'model' => $row->model,
                    'api_key' => $row->getRawOriginal('api_key'), // still encrypted
                ]])->all());
        } catch (Throwable) {
            return; // Before the migration has run, or the cache is down: .env values stay.
        }

        if (isset($rows[TranslatorSetting::PRIMARY])) {
            self::applyPrimary($rows[TranslatorSetting::PRIMARY]);
        }

        if (isset($rows[TranslatorSetting::FALLBACK])) {
            self::applyFallback($rows[TranslatorSetting::FALLBACK]);
        }
    }

    /** Call after saving, so the next request and the next job read fresh values. */
    public static function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // Nothing cached to forget.
        }
    }

    /** Which service the current settings add up to: openai, compatible or demo. */
    public static function currentService(): string
    {
        if (config('translation.driver') === 'fake') {
            return 'demo';
        }

        return strtolower((string) parse_url((string) config('translation.api.url'), PHP_URL_HOST)) === 'api.openai.com' ? 'openai' : 'compatible';
    }

    /** "admin", ".env" or null: where the key in use comes from. */
    public static function keySource(string $slot = TranslatorSetting::PRIMARY): ?string
    {
        try {
            $stored = TranslatorSetting::query()->where('slot', $slot)->first();
        } catch (Throwable) {
            $stored = null; // Table not made yet (migrations not run): only .env counts.
        }

        if ($stored && (string) $stored->api_key !== '') {
            return 'admin';
        }

        $key = $slot === TranslatorSetting::FALLBACK ? config('translation.fallback.key') : config('translation.api.key');

        return (string) $key !== '' ? '.env' : null;
    }

    /** "…abcd": the last four characters, the only part of a key ever shown. */
    public static function hint(?string $key): ?string
    {
        $key = (string) $key;

        return $key !== '' ? '…'.substr($key, -4) : null;
    }

    /**
     * Why an address cannot be used to send an API key to, or null when it is fine:
     * https only, a real website name (no IP address, no local or internal name),
     * no password in the address.
     */
    public static function addressProblem(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
            return 'The address must start with https:// and name a website.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'The address must not contain a user name or password.';
        }

        $host = strtolower((string) $parts['host']);

        if (! str_contains($host, '.')
            || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false
            || preg_match('~(^|\.)(localhost|local|internal|lan|home|corp|test|invalid|example)$~', $host)) {
            return 'Use the public website name of the service (not an IP address or a local name).';
        }

        return null;
    }

    private static function applyPrimary(array $row): void
    {
        if ($row['enabled'] !== null) {
            config(['translation.enabled' => (bool) $row['enabled']]);
        }

        switch ($row['service']) {
            case 'demo':
                config(['translation.driver' => 'fake']);
                break;

            case 'openai':
                config([
                    'translation.driver' => 'openai',
                    'translation.api.url' => self::OPENAI_URL,
                    'integrations.integrations.openai_translation.allowed_hosts' => ['api.openai.com'],
                ]);
                break;

            case 'compatible':
                $host = strtolower((string) parse_url((string) $row['api_url'], PHP_URL_HOST));
                if ($host !== '' && self::addressProblem((string) $row['api_url']) === null) {
                    config([
                        'translation.driver' => 'openai',
                        'translation.api.url' => $row['api_url'],
                        'integrations.integrations.openai_translation.allowed_hosts' => [$host],
                    ]);
                }
                break;
        }

        if ((string) $row['model'] !== '') {
            config(['translation.api.model' => $row['model']]);
        }

        if ($key = self::decrypt($row['api_key'])) {
            config(['translation.api.key' => $key]);
        }
    }

    private static function applyFallback(array $row): void
    {
        if ($row['service'] === 'none') {
            config(['translation.fallback.driver' => '']);

            return;
        }

        if ($row['service'] !== 'compatible') {
            return;
        }

        $host = strtolower((string) parse_url((string) $row['api_url'], PHP_URL_HOST));
        if ($host === '' || self::addressProblem((string) $row['api_url']) !== null) {
            return;
        }

        config([
            'translation.fallback.driver' => 'openai_compatible',
            'translation.fallback.url' => $row['api_url'],
            'translation.fallback.model' => $row['model'],
            'integrations.integrations.translation_fallback.allowed_hosts' => [$host],
        ]);

        if ((string) $row['name'] !== '') {
            config(['translation.fallback.name' => $row['name']]);
        }

        if ($key = self::decrypt($row['api_key'])) {
            config(['translation.fallback.key' => $key]);
        }
    }

    private static function decrypt(?string $cipher): ?string
    {
        if ((string) $cipher === '') {
            return null;
        }

        try {
            return Crypt::decryptString($cipher) ?: null;
        } catch (DecryptException) {
            return null; // The app key changed since it was saved: the admin has to enter it again.
        }
    }
}
