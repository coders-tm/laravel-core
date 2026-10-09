<?php

namespace Coderstm\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

class SettingsService
{
    /**
     * An optional explicit path override (e.g. set for tests).
     */
    protected ?string $path = null;

    /**
     * Whether to acquire an exclusive lock during writes.
     */
    protected bool $lock = true;

    /**
     * Set the path to the settings file (useful for tests) and reload.
     */
    public function setPath(string $path): self
    {
        $this->path = $path;

        return $this;
    }

    /**
     * Disable file locking for writes. Writes remain atomic.
     */
    public function withoutLock(): self
    {
        $this->lock = false;

        return $this;
    }

    /**
     * Resolve the current settings file path.
     */
    protected function path(): string
    {
        return $this->path ?? config('coderstm.settings_path', resource_path('settings.json'));
    }

    /**
     * Load settings from JSON into Laravel configuration.
     */
    public function load(): void
    {
        try {
            Config::set('settings', $this->readSettings());

            $this->syncConfig();
        } catch (\Throwable $e) {
            Log::error("Failed to load settings: {$e->getMessage()}");
        }
    }

    /**
     * Read and decode the settings file.
     *
     * Returns an empty array when the file is missing or invalid.
     */
    protected function readSettings(): array
    {
        $path = $this->path();

        if (! file_exists($path)) {
            return [];
        }

        $content = file_get_contents($path);

        if ($content === false) {
            Log::error("Failed to read settings: {$path}");

            return [];
        }

        $settings = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::error('Failed to parse settings.json: '.json_last_error_msg());

            return [];
        }

        return is_array($settings) ? $settings : [];
    }

    /**
     * Get a setting value using dot notation.
     *
     * @param  mixed  $default
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        return Config::get("settings.{$key}", $default);
    }

    /**
     * Set a setting value and update the JSON storage.
     */
    public function set(string|array $key, $value = null): void
    {
        try {
            $changed = $this->withLock(function () use ($key, $value): bool {
                $settings = $this->readSettings();

                $changes = [];
                if (is_array($key)) {
                    foreach ($key as $k => $v) {
                        if (Arr::get($settings, $k) !== $v) {
                            Arr::set($settings, $k, $v);
                            $changes[$k] = $v;
                        }
                    }
                } else {
                    if (Arr::get($settings, $key) !== $value) {
                        Arr::set($settings, $key, $value);
                        $changes[$key] = $value;
                    }
                }

                if (empty($changes)) {
                    return false;
                }

                $this->writeSettings($settings);

                // Reload into config
                Config::set('settings', $settings);

                return true;
            });

            if ($changed) {
                $this->syncConfig();
            }
        } catch (\Throwable $e) {
            Log::error("Failed to save setting: {$e->getMessage()}");
        }
    }

    /**
     * Atomically write the settings array to disk.
     *
     * Writes to a temporary file in the same directory and renames it into
     * place, so a concurrent reader never observes a partially written file.
     */
    protected function writeSettings(array $settings): void
    {
        $path = $this->path();
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new \RuntimeException("Unable to create settings directory: {$directory}");
        }

        $json = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new \RuntimeException('Failed to encode settings: '.json_last_error_msg());
        }

        $temp = tempnam($directory, '.settings-');

        if ($temp === false) {
            throw new \RuntimeException("Unable to create a temporary file in: {$directory}");
        }

        try {
            if (file_put_contents($temp, $json, LOCK_EX) === false) {
                throw new \RuntimeException("Unable to write settings to temporary file: {$temp}");
            }

            // Preserve the existing file's permissions, defaulting to 0644.
            @chmod($temp, file_exists($path) ? (fileperms($path) & 0777) : 0644);

            if (! rename($temp, $path)) {
                throw new \RuntimeException("Unable to replace settings file: {$path}");
            }
        } finally {
            if (file_exists($temp)) {
                @unlink($temp);
            }
        }
    }

    /**
     * Run the callback while holding an exclusive lock on the settings file.
     *
     * This guards the read-modify-write cycle against concurrent writers so
     * updates are not lost. Locking is skipped when disabled via
     * withoutLock()/`coderstm.settings_lock`, or if a lock cannot be acquired.
     *
     * @param  callable(): mixed  $callback
     * @return mixed
     */
    protected function withLock(callable $callback)
    {
        if (! $this->lock || ! config('coderstm.settings_lock', true)) {
            return $callback();
        }

        $handle = @fopen($this->path().'.lock', 'c');

        if ($handle === false) {
            return $callback();
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return $callback();
            }

            return $callback();
        } finally {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    /**
     * Sync settings with Laravel config based on the override map.
     */
    public function syncConfig(): void
    {
        try {
            $overrideMap = config('coderstm.settings_override', []);
            $allSettings = Config::get('settings', []);

            // Process each setting group (config, mail, etc)
            foreach ($allSettings as $settingKey => $settingValues) {
                // Skip if not a collection/array
                if (! is_iterable($settingValues)) {
                    continue;
                }

                // Get mapping rules for this setting key
                $mappingRules = $overrideMap[$settingKey] ?? [];
                $configAlias = $mappingRules['alias'] ?? $settingKey;

                // When enabled, array values are merged onto the existing config
                // defaults instead of replacing them (e.g. payment-providers,
                // where provider keys like `order`/`webhook_url` must persist).
                $merge = (bool) ($mappingRules['merge'] ?? false);

                // Apply each top-level property of the group
                foreach ($settingValues as $property => $value) {
                    if ($merge && is_array($value)) {
                        $value = array_merge(Config::get("$configAlias.$property", []), $value);
                    }

                    // Always set the value in its original location
                    Config::set("$configAlias.$property", $value);

                    // Skip if no special mapping exists
                    if (! isset($mappingRules[$property])) {
                        continue;
                    }

                    $mapping = $mappingRules[$property];

                    // Handle different mapping types
                    if (is_array($mapping)) {
                        // Map to multiple config keys
                        foreach ($mapping as $configKey) {
                            Config::set($configKey, $value);
                        }
                    } elseif (is_callable($mapping)) {
                        // Execute custom logic
                        $mapping($value);
                    } else {
                        // Direct mapping to a different config key
                        Config::set($mapping, $value);
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Flatten a multi-dimensional associative array with dots.
     */
    protected function flatten(array $array, string $prepend = ''): array
    {
        $results = [];

        foreach ($array as $key => $value) {
            if (is_array($value) && ! empty($value) && ! array_is_list($value)) {
                $results = array_merge($results, $this->flatten($value, $prepend.$key.'.'));
            } else {
                $results[$prepend.$key] = $value;
            }
        }

        return $results;
    }

    /**
     * Get all settings.
     */
    public function all(): array
    {
        return Config::get('settings', []);
    }
}
