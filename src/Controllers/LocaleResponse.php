<?php

declare(strict_types=1);

namespace Empuxa\LocaleViaApi\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LocaleResponse
{
    /** @param array<mixed> $data */
    public static function make(Request $request, array $data): JsonResponse
    {
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $response = response()->json(['data' => $data, 'meta' => ['hash' => $hash]]);
        $response->setPrivate()->setEtag($hash);
        $response->isNotModified($request);

        return $response;
    }
}
