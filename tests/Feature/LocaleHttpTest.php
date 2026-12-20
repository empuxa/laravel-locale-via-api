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

it('prefers the Laravel group when dotted paths produce the same flat key', function () {
    File::put(lang_path('en/messages.php'), "<?php return ['auth' => ['title' => 'A']];");
    File::put(lang_path('en/messages.auth.php'), "<?php return ['title' => 'B', 'extra' => 'Extra'];");
    File::put(lang_path('en/admin.php'), "<?php return ['v2' => ['users' => ['title' => 'Users']]];");
    File::makeDirectory(lang_path('en/admin.v2'));
    File::put(lang_path('en/admin.v2/users.php'), "<?php return ['title' => 'Other'];");

    app('translation.loader')->addPath(lang_path());
    $flat = $this->getJson('/locales/en?flatten=true')->assertOk()->json('data');
    expect(__('messages.auth.title', [], 'en'))->toBe('A')
        ->and($flat['messages.auth.title'])->toBe(__('messages.auth.title', [], 'en'))
        ->and($flat['messages.auth.extra'])->toBe('Extra')
        ->and($flat['admin.v2.users.title'])->toBe('Users');

    $groups = $this->getJson('/locales/en')->assertOk()->json('data');
    expect($groups['messages.auth']['title'])->toBe('B')
        ->and($groups['messages']['auth']['title'])->toBe('A');
});

it('merges dotted and nested files that normalize to the same group', function () {
    File::makeDirectory(lang_path('en/messages'));
    File::put(lang_path('en/messages.auth.php'), "<?php return ['extra' => 'Extra', 'form' => ['hint' => 'Hint', 'label' => 'Dotted']];");
    File::put(lang_path('en/messages/auth.php'), "<?php return ['title' => 'Login', 'form' => ['label' => 'Nested']];");

    $groups = $this->getJson('/locales/en')->assertOk()->json('data');
    expect($groups['messages.auth'])->toEqual([
        'extra' => 'Extra',
        'title' => 'Login',
        'form'  => ['hint' => 'Hint', 'label' => 'Nested'],
    ]);

    $flat = $this->getJson('/locales/en?flatten=true')->assertOk()->json('data');
    expect($flat)->toBe([
        'messages.auth.extra'      => 'Extra',
        'messages.auth.form.hint'  => 'Hint',
        'messages.auth.form.label' => 'Nested',
        'messages.auth.title'      => 'Login',
    ]);
});
