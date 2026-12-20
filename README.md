# Laravel Locale Via API

[![Latest Version on Packagist](https://img.shields.io/packagist/v/empuxa/laravel-locale-via-api.svg?style=flat-square)](https://packagist.org/packages/empuxa/laravel-locale-via-api)
[![Tests](https://img.shields.io/github/actions/workflow/status/empuxa/laravel-locale-via-api/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/empuxa/laravel-locale-via-api/actions/workflows/run-tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/empuxa/laravel-locale-via-api.svg?style=flat-square)](https://packagist.org/packages/empuxa/laravel-locale-via-api)

![Banner](https://banners.beyondco.de/Laravel%20Locale%20Via%20API.png?theme=light&packageManager=composer+require&packageName=empuxa%2Flaravel-locale-via-api&pattern=architect&style=style_1&description=&md=1&showWatermark=0&fontSize=100px&images=https%3A%2F%2Flaravel.com%2Fimg%2Flogomark.min.svg)

Expose selected Laravel translations as JSON. Clients can request a single group, flatten nested keys and use HTTP conditional requests to avoid downloading unchanged data.

## Installation

Version 4 supports Laravel 12 with PHP 8.3–8.5 and Laravel 13 with PHP 8.3–8.6.

```bash
composer require empuxa/laravel-locale-via-api
php artisan vendor:publish --tag=locale-via-api-config
```

Edit [config/locale-via-api.php](config/locale-via-api.php) to select your locales and files. The package registers no routes. Add routes to `routes/api.php` with your application's authentication middleware. This example uses Sanctum.

```php
use Empuxa\LocaleViaApi\Controllers\GetLocaleController;
use Empuxa\LocaleViaApi\Controllers\ListLocalesController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/locales', ListLocalesController::class);
    Route::get('/locales/{locale}', GetLocaleController::class);
});
```

## API

`GET /api/locales` lists the configured locales, including those with no files on disk.

```json
{
    "data": ["en", "de"],
    "meta": {"hash": "ff1c7894602fb13deda1c6bc495a81b2473af679201f6752efd1cc22528b0963"}
}
```

Given `lang/en/auth.php` returning `['title' => 'Sign in']`, `GET /api/locales/en?group=auth` returns the following response.

```json
{
    "data": {"auth": {"title": "Sign in"}},
    "meta": {"hash": "218371cfb8b9993f8a54372b2c17f7e77b0ade7f5c241f5a57d120fbdb92a1d1"}
}
```

`GET /api/locales/en?group=auth&flatten=true` returns dot-separated keys.

```json
{
    "data": {"auth.title": "Sign in"},
    "meta": {"hash": "bcdc44a26380f71cca0bdee36fdc77e1bb9cc52e23c58731ce0386783bd7b719"}
}
```

Omit `group` to fetch all allowed groups. Set `flatten` to `true`, `1`, `false` or `0` to override the configured default. Empty arrays are omitted when flattening. Unknown or unavailable locales and missing or excluded groups return HTTP 404.

Both endpoints return a private response with an `ETag` based on the SHA-256 hash of the JSON-encoded data. Send the quoted ETag back in `If-None-Match` on the next request to the same URL. Matching responses return HTTP 304 with an empty body.

To load translations directly, inject `Empuxa\LocaleViaApi\Services\LocaleLoader` and call `$loader->load('en', flatten: true, group: 'auth')`.

## Selecting translations

Only use trusted locale names and files. PHP translation files execute on the server and must return arrays. Keep user uploads outside the language directory. Review the files you expose before enabling routes.

| Setting | Default | Effect |
| --- | --- | --- |
| `locales` | `['en', 'de']` | Exact list of allowed locale names |
| `groups` | `null` | Exact list of exposed groups. By default all groups are included. Use `[]` to allow none. |
| `flatten` | `false` | Flatten nested translation keys by default |
| `load_vendor_files` | `true` | Read published packages under `lang/vendor` when present |
| `vendor_safelist` | `null` | Limit vendor packages by directory name. Use `[]` to exclude all. |
| `load_json` | `false` | Read `lang/{locale}.json` as a flat object of strings in the reserved `@json` group |
| `fallback_locale` | `null` | Fill missing keys recursively from another configured, available locale |

Group names follow relative paths. For example, `lang/en/admin/users.php` maps to `admin.users` and `lang/vendor/demo/en/ui.php` maps to `vendor.demo.ui`. Both the vendor safelist and the group list apply to vendor files.

Files such as `messages.auth.php` and `messages/auth.php` contribute to the same group. Their keys merge recursively. For duplicate keys, deeper paths win. At equal depth, the lexicographically later relative path wins.

When flattening multiple groups, the shortest matching group wins within each locale. The requested locale always takes precedence over fallback translations, even when the groups differ. For example, `messages.php` defining `auth.title` takes precedence over `messages.auth.php` defining `title`. Unique keys from both groups remain available. Nested responses preserve both groups. An explicit `?group=messages.auth` selects only the dotted group.

A locale needs a directory such as `lang/en` or an enabled, allowed JSON file. Fallback only fills missing keys in an available locale. In nested responses, `@json` is always an object, even for empty maps or consecutive numeric keys. To request just JSON translations use `?group=%40json`.

## Caching

Caching is disabled by default. Set `cache.enabled` to `true`. The default `cache.driver` of `null` selects the application's default store. Use a persistent store such as Redis for cross-request caching. The default lifetime is 3600 seconds. Use a unique `cache.prefix` for applications sharing a store.

The cache stores translations before filtering the requested group, merging the fallback and flattening. Changing the configured allowlists selects a new cache key. Old keys expire according to their original lifetime. After editing translation files, run either command.

```bash
php artisan locale-via-api:clear  # Remove entries for the current configuration
php artisan locale-via-api:warm   # Refresh all available locales immediately
```

## Upgrading from v3

- Update PHP and Laravel to a supported combination before requiring `^4.0`.
- Compare your published config with the [new defaults](config/locale-via-api.php). Explicitly enable caching if you used a persistent driver. The new cache keys will populate on first use.
- Existing route declarations still work. For direct calls or subclasses of the old controllers, move translation loading to `LocaleLoader`.
- Check dotted filenames and reserve the `@json` group when enabling JSON. JSON and fallback are opt-in.

## Development

```bash
composer install
composer test
composer test:coverage  # Requires Xdebug or PCOV
composer pint           # Apply formatting
composer lint           # Check formatting
composer analyse        # Run Larastan
composer pre-commit     # Validate, lint, analyse and test
composer audit --locked
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Security Vulnerabilities

Please review [our security policy](../../security/policy) on how to report security vulnerabilities.

## Credits

- [Marco Raddatz](https://github.com/marcoraddatz)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
