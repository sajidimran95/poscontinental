<?php

namespace App\Support\SalesAppApi;

use Illuminate\Database\Eloquent\Model;

/**
 * Maps fixed Sales App API field names ↔ this project's local model attributes.
 * Site DB / POS UI columns stay untouched; only this map changes per project.
 */
class FieldMap
{
    public static function enabled(): bool
    {
        return (bool) config('sales_app_api.enabled', true);
    }

    public static function version(): string
    {
        return (string) config('sales_app_api.version', '1.0.0');
    }

    public static function name(): string
    {
        return (string) config('sales_app_api.name', 'sales-app');
    }

    public static function basePath(): string
    {
        return (string) config('sales_app_api.base_path', '/api/rep');
    }

    /**
     * Local attribute name for an API key (entity = user|customer|item|order|order_line).
     */
    public static function local(string $entity, string $apiKey, ?string $fallback = null): string
    {
        $mapped = config("sales_app_api.fields.{$entity}.{$apiKey}");

        if (is_string($mapped) && $mapped !== '') {
            return $mapped;
        }

        return $fallback ?? $apiKey;
    }

    /**
     * Read a local model value for a fixed API key.
     */
    public static function get(Model $model, string $entity, string $apiKey, mixed $default = null): mixed
    {
        $attr = self::local($entity, $apiKey);

        return data_get($model, $attr, $default);
    }

    /**
     * Build an array of API keys from a model using the entity map.
     *
     * @param  list<string>  $apiKeys
     * @return array<string, mixed>
     */
    public static function pick(Model $model, string $entity, array $apiKeys): array
    {
        $out = [];
        foreach ($apiKeys as $key) {
            $out[$key] = self::get($model, $entity, $key);
        }

        return $out;
    }

    /**
     * Normalize inbound request keys to canonical Sales App API names.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function normalizeRequest(array $payload): array
    {
        $aliases = config('sales_app_api.request_aliases', []);
        if (! is_array($aliases) || $aliases === []) {
            return $payload;
        }

        foreach ($aliases as $from => $to) {
            if (! is_string($from) || ! is_string($to) || $from === $to) {
                continue;
            }

            // Nested line aliases: lines.*.qty → lines.*.qty_ordered
            if (str_starts_with($from, 'lines.*.') && str_starts_with($to, 'lines.*.')) {
                $fromKey = substr($from, strlen('lines.*.'));
                $toKey = substr($to, strlen('lines.*.'));
                if (! isset($payload['lines']) || ! is_array($payload['lines'])) {
                    continue;
                }
                foreach ($payload['lines'] as $i => $line) {
                    if (! is_array($line)) {
                        continue;
                    }
                    if (array_key_exists($fromKey, $line) && ! array_key_exists($toKey, $line)) {
                        $payload['lines'][$i][$toKey] = $line[$fromKey];
                    }
                }

                continue;
            }

            if (array_key_exists($from, $payload) && ! array_key_exists($to, $payload)) {
                $payload[$to] = $payload[$from];
            }
        }

        return $payload;
    }
}
