<?php

declare(strict_types=1);

namespace HadirChat\Laravel;

use HadirChat\HadirClient;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \HadirChat\Commerce commerce()
 * @method static \HadirChat\Messaging messaging()
 * @method static array request(string $method, string $path, ?array $body = null, array $query = [], ?string $idempotencyKey = null)
 */
final class Hadir extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return HadirClient::class;
    }
}
