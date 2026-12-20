<?php

declare(strict_types=1);

namespace Empuxa\LocaleViaApi\Commands;

use Empuxa\LocaleViaApi\Services\LocaleLoader;
use Illuminate\Console\Command;

class WarmLocales extends Command
{
    protected $signature = 'locale-via-api:warm';

    protected $description = 'Refresh cached translations for the configured locales';

    public function handle(LocaleLoader $loader): int
    {
        if (! config('locale-via-api.cache.enabled')) {
            $this->error('Enable locale caching before warming the cache.');

            return self::FAILURE;
        }

        foreach ($loader->locales() as $locale) {
            $loader->clear($locale);
            if (! $loader->available($locale)) {
                $this->warn("Skipping missing locale {$locale}.");

                continue;
            }

            $loader->load($locale);
            $this->info("Cached {$locale}.");
        }

        return self::SUCCESS;
    }
}
