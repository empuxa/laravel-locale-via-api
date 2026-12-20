<?php

use Empuxa\LocaleViaApi\Controllers\ListLocalesController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

it('returns a json response with correct structure and data from ListLocalesController', function () {
    $mockedLocales = ['en', 'de'];

    Route::get('/locales', ListLocalesController::class);

    $response = $this->getJson('/locales')->assertOk()->baseResponse;

    expect($response)->toBeInstanceOf(JsonResponse::class);

    $responseData = $response->getData(true);

    expect($responseData)->toHaveKeys(['data', 'meta']);

    expect($responseData['data'])->toBeArray()->toBe($mockedLocales);

    expect($responseData['meta']['hash'])->toEqual(hash('sha256', json_encode($mockedLocales)));
});
