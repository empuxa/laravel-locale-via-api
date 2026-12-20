<?php

use Empuxa\LocaleViaApi\Controllers\GetLocaleController;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    app()->useLangPath(sys_get_temp_dir() . '/locale-api-' . bin2hex(random_bytes(8)));
    File::makeDirectory(lang_path('en'), 0755, true);
    File::put(lang_path('en/messages.auth.php'), "<?php return ['title' => 'Login'];");
    Route::get('/locales/{locale}', GetLocaleController::class);
    config(['locale-via-api.cache.enabled' => true, 'locale-via-api.cache.driver' => 'array']);
});

afterEach(function () {
    File::deleteDirectory(lang_path());
});

it('keeps response formats independent without a vendor directory', function () {
    foreach (['true', 'false', '1', '0', 'true'] as $value) {
        $data = $this->getJson('/locales/en?flatten=' . $value)->assertOk()->json('data');
        expect($data)->toBe(in_array($value, ['true', '1'], true)
            ? ['messages.auth.title' => 'Login']
            : ['messages.auth' => ['title' => 'Login']]);
    }
});

it('returns HTTP 404 for missing and unconfigured locales', function () {
    File::makeDirectory(lang_path('fr'));
    $this->getJson('/locales/de')->assertNotFound();
    $this->getJson('/locales/fr')->assertNotFound();
});

it('does not reuse cached vendor data after restricting the safelist', function () {
    File::makeDirectory(lang_path('vendor/demo/en'), 0755, true);
    File::put(lang_path('vendor/demo/en/demo.php'), "<?php return ['x' => 'X'];");
    expect($this->getJson('/locales/en')->json('data'))->toHaveCount(2);
    config(['locale-via-api.vendor_safelist' => []]);
    expect($this->getJson('/locales/en')->json('data'))->toHaveCount(1);
});
