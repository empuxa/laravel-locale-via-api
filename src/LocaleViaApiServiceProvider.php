<?php

declare(strict_types=1);

namespace Empuxa\LocaleViaApi;

use Empuxa\LocaleViaApi\Commands\ClearLocales;
use Empuxa\LocaleViaApi\Commands\WarmLocales;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class LocaleViaApiServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('locale-via-api')
            ->hasConfigFile()
            ->hasCommands(ClearLocales::class, WarmLocales::class);
    }
}
