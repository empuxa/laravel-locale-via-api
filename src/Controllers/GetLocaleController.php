<?php

namespace Empuxa\LocaleViaApi\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GetLocaleController extends Controller
{
    use FlattensTranslations;

    private const LOCALE_NOT_FOUND = 'Locale not found.';

    private bool $flatten;

    /**
     * Handle the incoming request.
     *
     * @throws \Throwable
     */
    public function __invoke(Request $request, string $locale): JsonResponse
    {
        $this->flatten = $request->boolean('flatten', (bool) config('locale-via-api.flatten', false));

        // Ensure locale is valid and exists
        $this->ensureLocaleIsValid($locale);
        $this->ensureLocaleExists($locale);

        // Get cached data or generate it if not present
        $data = Cache::driver(config('locale-via-api.cache.driver', 'array'))->remember(
            $this->getCacheKey($locale),
            config('locale-via-api.cache.duration', 3600),
            function () use ($locale) {
                return $this->getMergedLocaleData($locale);
            }
        );

        // Return JSON response
        return $this->createJsonResponse($data);
    }

    /**
     * Ensure the locale is valid.
     *
     * @throws HttpException
     */
    private function ensureLocaleIsValid(string $locale): void
    {
        abort_unless(in_array($locale, config('locale-via-api.locales'), true), 404, self::LOCALE_NOT_FOUND);
    }

    /**
     * Ensure the locale directory exists.
     *
     * @throws HttpException
     */
    private function ensureLocaleExists(string $locale): void
    {
        abort_unless(File::isDirectory(lang_path($locale)), 404, self::LOCALE_NOT_FOUND);
    }

    /**
     * Get the cache key for the given locale.
     */
    private function getCacheKey(string $locale): string
    {
        $options = [$this->flatten, config('locale-via-api.load_vendor_files'), config('locale-via-api.vendor_safelist')];

        return config('locale-via-api.cache.prefix', 'locale-via-api:') . $locale . ':' . hash('sha256', serialize($options));
    }

    /**
     * Get merged locale data.
     */
    private function getMergedLocaleData(string $locale): array
    {
        $data = $this->getLocaleData($locale);

        if (config('locale-via-api.load_vendor_files', true) && File::isDirectory(lang_path('vendor'))) {
            // Get vendor directories
            $vendorLocales = File::directories(lang_path('vendor'));
            $safelist = config('locale-via-api.vendor_safelist');

            foreach ($vendorLocales as $vendorLocale) {
                $vendorName = basename($vendorLocale);

                // Skip if safelist is set and vendor is not in it
                if (is_array($safelist) && ! in_array($vendorName, $safelist, true)) {
                    continue;
                }

                $data += $this->getVendorLocaleData(sprintf('vendor/%s/%s', $vendorName, $locale), $vendorName);
            }
        }

        ksort($data);

        return $data;
    }

    /**
     * Get locale data from files.
     */
    protected function getLocaleData(string $locale): array
    {
        return $this->loadLocaleFiles(lang_path($locale));
    }

    /**
     * Get vendor locale data from files.
     */
    protected function getVendorLocaleData(string $path, string $vendorName): array
    {
        return $this->loadLocaleFiles(lang_path($path), sprintf('vendor.%s', $vendorName));
    }

    /**
     * Load locale files from a given path.
     */
    protected function loadLocaleFiles(string $directory, string $prefix = ''): array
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

            $key = str_replace(['/', '\\'], '.', Str::beforeLast($file->getRelativePathname(), '.'));

            if ($prefix) {
                $key = sprintf('%s.%s', $prefix, $key);
            }

            $data[$key] = array_replace_recursive($data[$key] ?? [], File::getRequire($file));
        }

        return $this->flatten ? $this->flattenGroups($data) : $data;
    }

    /**
     * Create a JSON response.
     */
    private function createJsonResponse(array $data): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => [
                'hash' => hash('sha256', json_encode($data)),
            ],
        ]);
    }
}
