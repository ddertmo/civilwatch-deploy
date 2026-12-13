<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Key/value settings edited on the admin Settings page. A key that was never
 * saved uses its default, and the defaults reproduce how the system behaved
 * before settings existed.
 */
class Setting extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'key';
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];

    /** Below this a password policy may never go. */
    const MIN_PASSWORD_LENGTH = 8;

    const DEFAULTS = [
        'system_name'         => 'CIVILWATCH',
        'date_format'         => 'mdy',
        'time_format'         => '12',
        'notify_pending'      => true,
        'notify_validated'    => true,
        'notify_assigned'     => true,
        'notify_in_progress'  => true,
        'notify_resolved'     => true,
        'password_min'        => self::MIN_PASSWORD_LENGTH,
        'password_uppercase'  => false,
        'password_number'     => false,
        'password_special'    => false,
        'idle_logout_minutes' => 0, // 0 = never
        // Days an office has to resolve a report, counted from its assignment.
        'target_days_high'    => 3,
        'target_days_medium'  => 7,
        'target_days_low'     => 14,
    ];

    public static function rules(): array
    {
        $rules = [
            'system_name'         => ['sometimes', 'required', 'string', 'max:40'],
            'date_format'         => ['sometimes', Rule::in(['long', 'mdy', 'dmy', 'iso'])],
            'time_format'         => ['sometimes', Rule::in(['12', '24'])],
            'password_min'        => ['sometimes', 'integer', Rule::in([8, 10, 12])],
            'idle_logout_minutes' => ['sometimes', 'integer', Rule::in([0, 15, 20, 30, 60])],
            'target_days_high'    => ['sometimes', 'integer', 'between:1,365'],
            'target_days_medium'  => ['sometimes', 'integer', 'between:1,365'],
            'target_days_low'     => ['sometimes', 'integer', 'between:1,365'],
        ];
        foreach (self::DEFAULTS as $key => $default) {
            if (is_bool($default)) {
                $rules[$key] = ['sometimes', 'boolean'];
            }
        }

        return $rules;
    }

    /** Every setting, typed like its default. */
    public static function allValues(): array
    {
        $stored = static::query()->pluck('value', 'key');
        $out = [];
        foreach (self::DEFAULTS as $key => $default) {
            $out[$key] = $stored->has($key) ? static::cast($default, $stored[$key]) : $default;
        }

        return $out;
    }

    public static function value(string $key): mixed
    {
        $stored = static::query()->whereKey($key)->value('value');

        return $stored === null ? self::DEFAULTS[$key] : static::cast(self::DEFAULTS[$key], $stored);
    }

    /** @return array{High: int, Medium: int, Low: int} priority → days */
    public static function targetDays(): array
    {
        $s = static::allValues();

        return ['High' => $s['target_days_high'], 'Medium' => $s['target_days_medium'], 'Low' => $s['target_days_low']];
    }

    public static function put(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            static::query()->updateOrCreate(
                ['key' => $key],
                ['value' => is_bool(self::DEFAULTS[$key]) ? (string) (int) (bool) $value : (string) $value],
            );
        }
    }

    private static function cast(mixed $default, string $value): mixed
    {
        return match (true) {
            is_bool($default) => $value === '1',
            is_int($default)  => (int) $value,
            default           => $value,
        };
    }

    /** Validation rules for a new staff password, per the saved policy. */
    public static function passwordRules(): array
    {
        $s = static::allValues();
        $rules = ['string', 'max:200', 'min:' . max(self::MIN_PASSWORD_LENGTH, $s['password_min'])];

        $rules[] = function (string $attribute, mixed $value, \Closure $fail) use ($s) {
            $value = (string) $value;
            if ($s['password_uppercase'] && ! preg_match('/\p{Lu}/u', $value)) {
                $fail('The password must contain at least one uppercase letter.');
            }
            if ($s['password_number'] && ! preg_match('/\d/', $value)) {
                $fail('The password must contain at least one number.');
            }
            if ($s['password_special'] && ! preg_match('/[^\p{L}\p{N}\s]/u', $value)) {
                $fail('The password must contain at least one special character.');
            }
        };

        return $rules;
    }
}
