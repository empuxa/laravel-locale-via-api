<?php

use Empuxa\LocaleViaApi\Controllers\GetLocaleController;
use Empuxa\LocaleViaApi\Controllers\ListLocalesController;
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

it('revalidates both endpoints and changes the hash with the data', function () {
    Route::get('/locales', ListLocalesController::class);
    foreach (['/locales', '/locales/en'] as $url) {
        $response = $this->getJson($url)->assertOk();
        $etag = '"' . $response->json('meta.hash') . '"';
        $response->assertHeader('ETag', $etag);
        $this->getJson($url, ['If-None-Match' => $etag])->assertStatus(304)->assertContent('');
    }

    $this->getJson('/locales/en?flatten=true', ['If-None-Match' => $etag])->assertOk();
});

it('loads nested and empty groups and filters before executing files', function () {
    File::makeDirectory(lang_path('en/admin'));
    File::put(lang_path('en/admin/users.php'), "<?php return ['title' => 'Users'];");
    File::put(lang_path('en/private.php'), "<?php throw new Exception('Must not execute');");
    File::put(lang_path('en/empty.php'), '<?php return [];');
    config(['locale-via-api.groups' => ['admin.users', 'empty']]);

    $this->getJson('/locales/en?group=private')->assertNotFound();
    expect($this->getJson('/locales/en?group=admin.users')->json('data'))->toBe(['admin.users' => ['title' => 'Users']]);
    expect($this->getJson('/locales/en?group=empty')->json('data'))->toBe(['empty' => []]);
    expect($this->getJson('/locales/en?flatten=true')->json('data'))->toBe(['admin.users.title' => 'Users']);
});

it('supports JSON-only locales and merges missing fallback keys', function () {
    File::put(lang_path('de.json'), '{"Hello":"Hallo"}');
    File::put(lang_path('en.json'), '{"Hello":"Hello","Bye":"Goodbye"}');
    $this->getJson('/locales/de')->assertNotFound();
    config(['locale-via-api.load_json' => true, 'locale-via-api.fallback_locale' => 'en']);
    expect($this->getJson('/locales/de')->json('data'))->toBe([
        '@json'         => ['Hello' => 'Hallo', 'Bye' => 'Goodbye'],
        'messages.auth' => ['title' => 'Login'],
    ]);
    config(['locale-via-api.groups' => ['messages.auth']]);
    $this->getJson('/locales/de')->assertNotFound();
});

it('refreshes and clears cached translations and bypasses disabled caching', function () {
    $this->artisan('locale-via-api:warm')->assertSuccessful();
    $read = fn () => $this->getJson('/locales/en')->assertOk()->json('data')['messages.auth']['title'];
    $write = fn ($title) => File::put(lang_path('en/messages.auth.php'), "<?php return ['title' => '{$title}'];");

    $write('Changed');
    expect($read())->toBe('Login');
    $this->artisan('locale-via-api:warm')->assertSuccessful();
    expect($read())->toBe('Changed');
    $write('Again');
    $this->artisan('locale-via-api:clear')->assertSuccessful();
    expect($read())->toBe('Again');
    config(['locale-via-api.cache.enabled' => false]);
    $write('Live');
    expect($read())->toBe('Live');
    $this->artisan('locale-via-api:warm')->assertFailed();
});

it('inherits nested keys and honours the configured flatten default', function () {
    File::makeDirectory(lang_path('de'));
    File::put(lang_path('de/messages.auth.php'), "<?php return ['other' => 'Wert'];");
    config(['locale-via-api.flatten' => true, 'locale-via-api.fallback_locale' => 'en']);
    expect($this->getJson('/locales/de')->json('data'))->toBe([
        'messages.auth.other' => 'Wert',
        'messages.auth.title' => 'Login',
    ]);
    expect($this->getJson('/locales/de?flatten=false')->json('data'))->toBe([
        'messages.auth' => ['title' => 'Login', 'other' => 'Wert'],
    ]);
});

it('rejects invalid JSON translation data', function (string $contents) {
    config(['locale-via-api.load_json' => true]);
    File::put(lang_path('en.json'), $contents);
    $this->withoutExceptionHandling()->getJson('/locales/en');
})->with(['[]', '{"title":42}'])->throws(UnexpectedValueException::class);

it('rejects PHP files that do not return translation arrays', function () {
    File::put(lang_path('en/invalid.php'), '<?php return false;');
    $this->withoutExceptionHandling()->getJson('/locales/en');
})->throws(UnexpectedValueException::class);

it('ignores non-PHP files and provides a stable hash across fresh reads', function () {
    config(['locale-via-api.cache.enabled' => false]);
    $first = $this->getJson('/locales/en')->assertOk()->json('meta.hash');
    File::put(lang_path('en/readme.txt'), 'Ignored');
    expect($this->getJson('/locales/en')->assertOk()->json('meta.hash'))->toBe($first);
    $this->getJson('/locales/en?group[]=auth')->assertBadRequest();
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

it('ignores empty arrays before resolving overlapping flat keys', function () {
    File::put(lang_path('en/messages.php'), "<?php return ['auth' => ['title' => [], 'hint' => '', 'unused' => []]];");
    File::put(lang_path('en/messages.auth.php'), "<?php return ['title' => 'Login', 'hint' => 'Other'];");

    $flat = $this->getJson('/locales/en?flatten=true')->assertOk()->json('data');
    expect($flat)->toBe([
        'messages.auth.hint'  => '',
        'messages.auth.title' => 'Login',
    ]);

    $groups = $this->getJson('/locales/en')->assertOk()->json('data');
    expect($groups['messages']['auth']['title'])->toBe([]);
});

it('resolves flat key collisions within each locale before applying fallback', function () {
    config(['locale-via-api.fallback_locale' => 'en']);
    File::makeDirectory(lang_path('de'));
    File::put(lang_path('en/messages.php'), "<?php return ['auth' => ['title' => 'EN', 'hint' => 'Hint']];");
    File::put(lang_path('de/messages.auth.php'), "<?php return ['title' => 'DE'];");

    expect($this->getJson('/locales/de?flatten=true')->assertOk()->json('data'))->toBe([
        'messages.auth.hint'  => 'Hint',
        'messages.auth.title' => 'DE',
    ]);
    expect($this->getJson('/locales/de?flatten=true&group=messages')->assertOk()->json('data'))->toBe([
        'messages.auth.hint'  => 'Hint',
        'messages.auth.title' => 'EN',
    ]);
    expect($this->getJson('/locales/de?flatten=true&group=messages.auth')->assertOk()->json('data'))->toBe([
        'messages.auth.title' => 'DE',
    ]);
    $this->getJson('/locales/de?flatten=true&group=unknown')->assertNotFound();
});

it('serializes numeric JSON keys as an object without changing PHP lists', function () {
    config(['locale-via-api.load_json' => true]);
    File::put(lang_path('en.json'), '{"0":"Null","1":"Eins"}');
    File::put(lang_path('en/items.php'), "<?php return ['a', 'b'];");

    $response = $this->getJson('/locales/en')->assertOk();
    $body = json_decode($response->getContent(), false, 512, JSON_THROW_ON_ERROR);
    expect($body->data->{'@json'})->toBeInstanceOf(stdClass::class)
        ->and($body->data->{'@json'}->{'0'})->toBe('Null')
        ->and($body->data->{'@json'}->{'1'})->toBe('Eins')
        ->and($body->data->items)->toBe(['a', 'b'])
        ->and($body->meta->hash)->toBe(hash('sha256', json_encode($body->data)));

    expect($this->getJson('/locales/en?group=%40json&flatten=true')->assertOk()->json('data'))->toBe([
        '@json.0' => 'Null',
        '@json.1' => 'Eins',
    ]);
});

it('preserves an empty JSON object on the wire', function () {
    config(['locale-via-api.load_json' => true]);
    File::put(lang_path('de.json'), '{}');
    $this->getJson('/locales/de')->assertOk()->assertSee('"@json":{}', false);
});
