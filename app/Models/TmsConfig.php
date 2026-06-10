<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class TmsConfig extends Model
{
    protected $table    = 'tms_config';
    public $timestamps  = false;

    protected $fillable = ['key', 'value', 'description'];

    /**
     * Retrieve a config value by key with optional default.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::remember("tms_config_{$key}", 300, function () use ($key, $default) {
            $record = static::where('key', $key)->first();
            return $record ? $record->value : $default;
        });
    }

    /**
     * Set a config value and bust cache.
     */
    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget("tms_config_{$key}");
    }
}
