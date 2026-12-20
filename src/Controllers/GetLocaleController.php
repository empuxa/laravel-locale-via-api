<?php

declare(strict_types=1);

namespace Empuxa\LocaleViaApi\Controllers;

use Empuxa\LocaleViaApi\Services\LocaleLoader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GetLocaleController
{
    public function __invoke(Request $request, string $locale, LocaleLoader $loader): JsonResponse
    {
        $group = $request->query('group');
        abort_if($group !== null && ! is_string($group), 400, 'Invalid group.');

        return LocaleResponse::make($request, $loader->load(
            $locale,
            $request->boolean('flatten', (bool) config('locale-via-api.flatten', false)),
            $group,
        ));
    }
}
