<?php

declare(strict_types=1);

namespace Empuxa\LocaleViaApi\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use UnexpectedValueException;

class LocaleLoader
{
    /** @return list<string> */
    public function locales(): array
    {
        return array_values(config('locale-via-api.locales', []));
    }

    public function available(string $locale): bool
    {
        return in_array($locale, $this->locales(), true)
            && (File::isDirectory(lang_path($locale)) || $this->hasJson($locale));
    }

    /** @return array<string, mixed> */
    public function load(string $locale, ?bool $flatten = null, ?string $group = null): array
    {
        abort_unless($this->available($locale), 404, 'Locale not found.');

        $fallback = config('locale-via-api.fallback_locale');
        $data = $this->translations($locale);
        if (is_string($fallback) && $fallback !== $locale && $this->available($fallback)) {
            $data = array_replace_recursive($this->translations($fallback), $data);
        }

        if ($group !== null) {
            abort_unless(array_key_exists($group, $data), 404, 'Group not found.');
            $data = [$group => $data[$group]];
        }

        if ($flatten ?? config('locale-via-api.flatten', false)) {
            // Laravel resolves the first segment as the group. Keep its values on overlap.
            ksort($data, SORT_STRING);
            $flat = [];
            foreach ($data as $name => $translations) {
                $flat += array_filter(
                    Arr::dot($translations, $name . '.'),
                    static fn ($value) => $value !== [],
                );
            }
            $data = $flat;
        }

        ksort($data);

        return $data;
    }

    public function clear(string $locale): void
    {
        Cache::store(config('locale-via-api.cache.driver'))->forget($this->cacheKey($locale));
    }

    private function cacheKey(string $locale): string
    {
        $options = Arr::except(config('locale-via-api'), ['cache', 'flatten', 'fallback_locale']);

        return config('locale-via-api.cache.prefix', 'locale-via-api:') . $locale . ':' . hash('sha256', serialize([$options, lang_path()]));
    }

    /** @return array<string, array<mixed>> */
    private function translations(string $locale): array
    {
        if (! config('locale-via-api.cache.enabled', false)) {
            return $this->read($locale);
        }

        return Cache::store(config('locale-via-api.cache.driver'))->remember(
            $this->cacheKey($locale),
            config('locale-via-api.cache.duration', 3600),
            fn () => $this->read($locale),
        );
    }

    private function allows(string $group): bool
    {
        $groups = config('locale-via-api.groups');

        return $groups === null || in_array($group, $groups, true);
    }

    private function hasJson(string $locale): bool
    {
        return config('locale-via-api.load_json', false)
            && $this->allows('@json')
            && File::isFile(lang_path($locale . '.json'));
    }

    /** @return array<string, array<mixed>> */
    private function read(string $locale): array
    {
        $data = $this->files(lang_path($locale));

        if ($this->hasJson($locale)) {
            $json = json_decode(File::get(lang_path($locale . '.json')), false, 512, JSON_THROW_ON_ERROR);
            if (! is_object($json)) {
                throw new UnexpectedValueException('Expected a JSON translation object.');
            }
            $data['@json'] = (array) $json;
            foreach ($data['@json'] as $value) {
                if (! is_string($value)) {
                    throw new UnexpectedValueException('JSON translations must be strings.');
                }
            }
        }

        if (config('locale-via-api.load_vendor_files', true) && File::isDirectory(lang_path('vendor'))) {
            $safelist = config('locale-via-api.vendor_safelist');
            foreach (File::directories(lang_path('vendor')) as $directory) {
                $name = basename($directory);
                if ($safelist === null || in_array($name, $safelist, true)) {
                    $data += $this->files($directory . DIRECTORY_SEPARATOR . $locale, "vendor.{$name}.");
                }
            }
        }

        return $data;
    }

    /** @return array<string, array<mixed>> */
    private function files(string $directory, string $prefix = ''): array
    {
        $data = [];
        if (! File::isDirectory($directory)) {
            return $data;
        }

        // Apply deeper paths last, breaking ties by relative path on every platform.
        $files = collect(File::allFiles($directory))->sortBy(static function ($file): array {
            $path = str_replace('\\', '/', $file->getRelativePathname());

            return [substr_count($path, '/'), $path];
        });

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $group = $prefix . str_replace(['/', '\\'], '.', Str::beforeLast($file->getRelativePathname(), '.'));
            if (! $this->allows($group)) {
                continue;
            }

            $translations = File::getRequire($file->getPathname());
            if (! is_array($translations)) {
                throw new UnexpectedValueException("Translation group {$group} must return an array.");
            }
            $data[$group] = array_replace_recursive($data[$group] ?? [], $translations);
        }

        return $data;
    }
}
