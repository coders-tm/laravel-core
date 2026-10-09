<?php

namespace Coderstm\Traits;

use Coderstm\Enum\LogType;
use Coderstm\Facades\Loggable;
use Coderstm\Models\Log;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

trait Logable
{
    public function logs(): MorphMany
    {
        return $this->morphMany(Log::class, 'logable');
    }

    protected static function getLogName($model)
    {
        if ($model->logName) {
            return $model->logName;
        }

        return Str::of(class_basename(get_class($model)))->snake()->replace('_', ' ')->title();
    }

    protected static function getLogValue(string $key, $value)
    {
        return static::mapLogValue($key, $value);
    }

    protected static function mapLogValue(string $key, $value)
    {
        return is_array($value) ? implode(', ', array_filter($value)) : $value;
    }

    public function getLoggable()
    {
        return array_diff($this->fillable, $this->logIgnore ?? []);
    }

    protected static function boot()
    {
        parent::boot();

        static::created(function ($model) {
            static::writeLog($model, LogType::CREATED);
        });

        static::updated(function ($model) {
            static::writeLog($model, LogType::UPDATED);
        });

        static::deleted(function ($model) {
            static::writeLog($model, LogType::DELETED);
        });

        if (method_exists(static::class, 'forceDeleted')) {
            static::forceDeleted(function ($model) {
                static::writeLog($model, LogType::PERMANENTLY_DELETED);
            });
        }

        if (method_exists(static::class, 'restored')) {
            static::restored(function ($model) {
                static::writeLog($model, LogType::RESTORED);
            });
        }
    }

    /**
     * Write an activity log for the model, but only when the model event has been
     * registered through the {@see Loggable} registry. Nothing is logged by default.
     */
    protected static function writeLog($model, LogType $type): void
    {
        if (! Loggable::shouldLog(static::class, $type)) {
            return;
        }

        $options = [
            '_label' => static::getLogName($model),
        ];

        if ($type === LogType::UPDATED) {
            $options = array_merge($options, static::getUpdatedLogOptions($model));

            if (count($options) <= 1) {
                return;
            }
        }

        if ($type === LogType::CREATED && ! empty($model->log_options)) {
            $options = array_merge($options, $model->log_options);
        }

        $data = [
            'type' => $type,
            'message' => null,
            'options' => $options,
        ];

        if ($type === LogType::CREATED) {
            $model->logs()->updateOrCreate(['type' => $type], $data);

            return;
        }

        $model->logs()->create($data);
    }

    /**
     * Build the structured diff options for an updated log.
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function getUpdatedLogOptions($model): array
    {
        $attributes = Loggable::loggableAttributes(static::class, LogType::UPDATED);
        $keys = ! empty($attributes) ? $attributes : $model->getLoggable();
        $options = [];

        foreach ($keys as $key) {
            if (! $model->wasChanged($key)) {
                continue;
            }

            $previous = $model->getOriginal($key);
            $current = $model[$key];

            $options[$key] = [
                '_previous' => $previous,
                'previous' => static::getLogValue($key, $previous),
                '_current' => $current,
                'current' => static::getLogValue($key, $current),
            ];

            $method = 'on'.Str::studly(str_replace('.', '_', $key)).'Updated';

            if (method_exists(static::class, $method)) {
                static::{$method}($model, $options[$key]);
            }
        }

        return $options;
    }
}
