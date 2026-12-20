<?php

declare(strict_types=1);

namespace Empuxa\LocaleViaApi\Commands;

use Empuxa\LocaleViaApi\Services\LocaleLoader;
use Illuminate\Console\Command;

class ClearLocales extends Command
{
    protected $signature = 'locale-via-api:clear';

    protected $description = 'Clear cached translations for the configured locales';

    public function handle(LocaleLoader $loader): void
    {
        foreach ($loader->locales() as $locale) {
            $loader->clear($locale);
        }
        $this->info('Locale cache cleared.');
    }
}
