<?php

namespace Coderstm\Services;

use Coderstm\Enum\LogType;
use Coderstm\Models\Log;
use Coderstm\Traits\Logable;

/**
 * Registry for opt-in model activity logging and dynamic log message formatters.
 *
 * By default the {@see Logable} trait logs nothing. Models must be
 * registered explicitly via {@see register()}, and messages are resolved at read time
 * through formatters added with {@see add()} (mirroring the UserNotification pattern).
 */
class LogRegistry
{
    /**
     * Map of a log type value to its corresponding Eloquent model event.
     *
     * @var array<string, string>
     */
    protected static array $events = [
        'created' => 'created',
        'updated' => 'updated',
        'deleted' => 'deleted',
        'permanently_deleted' => 'forceDeleted',
        'restored' => 'restored',
    ];

    /**
     * Registered models and the log types (with optional attribute whitelists) to record.
     *
     * @var array<class-string, array<string, array<int, string>>>
     */
    protected array $registrations = [];

    /**
     * Formatter callbacks keyed by log type.
     *
     * @var array<string, callable>
     */
    protected array $formatters = [];

    /**
     * Register the log types that should be recorded for the given model(s).
     *
     * Events may be provided as a list of log types, or a log type paired with an
     * attribute whitelist (used to scope which columns produce an updated log):
     *
     *     Loggable::register(Subscription::class, [
     *         LogType::CREATED,
     *         LogType::DELETED,
     *         [LogType::UPDATED, ['status', 'plan_id']],
     *     ]);
     *
     * An associative form is also supported using the log type's string value:
     *
     *     Loggable::register(Subscription::class, [
     *         'updated' => ['status', 'plan_id'],
     *     ]);
     *
     * @param  class-string|array<int, class-string>  $models
     * @param  array<int, mixed>  $events
     */
    public function register(string|array $models, array $events): void
    {
        foreach ((array) $models as $model) {
            foreach ($events as $key => $value) {
                if (is_string($key)) {
                    $type = $this->normalize($key);
                    $attributes = $value === '*' ? [] : (array) $value;
                } elseif (is_array($value)) {
                    $type = $this->normalize($value[0] ?? '');
                    $attributes = (array) ($value[1] ?? []);
                } else {
                    $type = $this->normalize($value);
                    $attributes = [];
                }

                $this->registrations[$model][$type] = $attributes;
            }
        }
    }

    /**
     * Register a formatter callback for one or multiple log types.
     *
     * @param  string|array<int, LogType|string>  $types
     */
    public function add(string|array $types, callable $callback): void
    {
        foreach ((array) $types as $type) {
            $this->formatters[$this->normalize($type)] = $callback;
        }
    }

    /**
     * Determine whether the given model event should be logged.
     */
    public function shouldLog(string $model, LogType|string $type): bool
    {
        return isset($this->registrations[$model][$this->normalize($type)]);
    }

    /**
     * Get the attribute whitelist scoping an updated log for the given model.
     *
     * An empty array means "all loggable attributes" (fillable minus ignored).
     *
     * @return array<int, string>
     */
    public function loggableAttributes(string $model, LogType|string $type): array
    {
        return $this->registrations[$model][$this->normalize($type)] ?? [];
    }

    /**
     * Get the Eloquent event name for a log type, if any.
     */
    public function eventName(LogType|string $type): ?string
    {
        return static::$events[$this->normalize($type)] ?? null;
    }

    /**
     * Get all registered models and their log types.
     *
     * @return array<class-string, array<string, array<int, string>>>
     */
    public function registered(): array
    {
        return $this->registrations;
    }

    /**
     * Format the log message using a registered formatter or fall back to the raw message.
     */
    public function format(Log $log): ?string
    {
        $type = $log->type;
        $type = $type instanceof \BackedEnum ? $type->value : $type;

        $formatter = $this->formatters[$type] ?? null;

        if ($formatter) {
            return $formatter($log);
        }

        return $log->getRawOriginal('message');
    }

    /**
     * Check if a formatter callback is registered for a log type.
     */
    public function has(string $type): bool
    {
        return isset($this->formatters[$type]);
    }

    /**
     * Flush all registrations and formatters (primarily for testing).
     */
    public function flush(): void
    {
        $this->registrations = [];
        $this->formatters = [];
    }

    /**
     * Normalize a log type to its string value.
     */
    protected function normalize(LogType|string $type): string
    {
        return $type instanceof LogType ? $type->value : $type;
    }
}
