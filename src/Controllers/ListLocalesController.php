<?php

declare(strict_types=1);

namespace Empuxa\LocaleViaApi\Controllers;

use Empuxa\LocaleViaApi\Services\LocaleLoader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListLocalesController
{
    public function __invoke(Request $request, LocaleLoader $loader): JsonResponse
    {
        return LocaleResponse::make($request, $loader->locales());
    }
}
