<?php

namespace Coderstm\Facades;

use Coderstm\Enum\LogType;
use Coderstm\Models\Log;
use Coderstm\Services\LogRegistry;
use Illuminate\Support\Facades\Facade;

/**
 * @method static void register(string|array $models, array $events)
 * @method static void add(string|array $types, callable $callback)
 * @method static bool shouldLog(string $model, LogType|string $type)
 * @method static array loggableAttributes(string $model, LogType|string $type)
 * @method static string|null eventName(LogType|string $type)
 * @method static array registered()
 * @method static string|null format(Log $log)
 * @method static bool has(string $type)
 * @method static void flush()
 *
 * @see LogRegistry
 */
class Loggable extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return LogRegistry::class;
    }
}
