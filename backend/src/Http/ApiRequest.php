<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class ApiRequest
{
    public static function object(Request $request): array
    {
        $body = $request->getContent();
        if (!str_starts_with(ltrim($body), '{')) {
            throw new BadRequestHttpException();
        }

        try {
            return json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BadRequestHttpException();
        }
    }
}
