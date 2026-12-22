<?php

namespace App\Domain\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/** Reads settings, falling back to the defaults in config/crm.php. Writes go through UpdateSettings. */
final class Settings
{
    private const CACHE_KEY = 'crm.settings';

    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    /** @return array<string, array{label: string, help: string, type: string, rules: list<mixed>, options?: array<string, string>, message?: string, default: mixed}> */
    public static function definitions(): array
    {
        return config('crm.settings');
    }

    public function string(string $key): string
    {
        return (string) $this->get($key);
    }

    public function integer(string $key): int
    {
        return (int) $this->get($key);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_map($this->get(...), array_combine($keys = array_keys(self::definitions()), $keys));
    }

    public function forget(): void
    {
        $this->stored = null;
        Cache::forget(self::CACHE_KEY);
    }

    private function get(string $key): mixed
    {
        $definition = self::definitions()[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}].");

        $this->stored ??= Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => Setting::query()->get()->mapWithKeys(fn (Setting $setting) => [$setting->key => $setting->value])->all(),
        );

        return $this->stored[$key] ?? $definition['default'];
    }
}
