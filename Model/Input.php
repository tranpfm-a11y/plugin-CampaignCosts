<?php

namespace Piwik\Plugins\CampaignCosts\Model;

use InvalidArgumentException;

final class Input
{
    public const PLATFORMS = ['google_ads', 'microsoft_ads', 'meta', 'linkedin', 'tiktok', 'other'];

    public static function site($value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new InvalidArgumentException('Expected one positive idSite.');
        }
        return $id;
    }

    public static function date($value): string
    {
        if (!is_string($value) || !preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $value, $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new InvalidArgumentException('date: expected a valid YYYY-MM-DD.');
        }
        return $value;
    }

    public static function range($from, $to): array
    {
        if (self::date($from) > self::date($to)) {
            throw new InvalidArgumentException('dateFrom must precede or equal dateTo.');
        }
        return [$from, $to];
    }

    public static function platform($value): string
    {
        if (!in_array($value, self::PLATFORMS, true)) {
            throw new InvalidArgumentException('platform: expected ' . implode(', ', self::PLATFORMS) . '.');
        }
        return $value;
    }

    /** Replaces characters outside the Basic Multilingual Plane (for example emoji) with U+FFFD. */
    public static function bmpOnly(string $value): string
    {
        return preg_replace('/[\x{10000}-\x{10FFFF}]/u', "\u{FFFD}", $value);
    }

    private static function label($value, string $key, int $max, bool $required): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new InvalidArgumentException("$key: expected UTF-8 text without control characters.");
        }
        $value = trim($value);
        // Count Unicode code points as MySQL does for VARCHAR.
        if (($required && $value === '') || preg_match_all('/./us', $value) > $max) {
            throw new InvalidArgumentException("$key: invalid length (maximum $max characters).");
        }
        return $value;
    }

    private static function countValue($value, string $key, string $max): ?string
    {
        if ($value === null) {
            return null;
        }
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]+$/D', (string) $value)) {
            throw new InvalidArgumentException("$key: expected a non-negative integer or null.");
        }
        $number = ltrim((string) $value, '0') ?: '0';
        if (strlen($number) > strlen($max) || (strlen($number) === strlen($max) && strcmp($number, $max) > 0)) {
            throw new InvalidArgumentException("$key: value out of range.");
        }
        return $number;
    }

    public static function row(array $row): array
    {
        $fields = ['date', 'platform', 'campaignId', 'campaignName', 'currency', 'cost', 'clicks', 'impressions'];
        if (array_diff(array_keys($row), $fields)) {
            throw new InvalidArgumentException('Unknown column in row.');
        }
        $amount = $row['cost'] ?? null;
        if (is_float($amount)) {
            if (!is_finite($amount)) {
                throw new InvalidArgumentException('cost: expected a finite number.');
            }
            $amount = json_encode($amount, JSON_THROW_ON_ERROR);
        }
        if ((!is_int($amount) && !is_string($amount))
            || !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,4})?$/D', (string) $amount)) {
            throw new InvalidArgumentException('cost: expected a non-negative DECIMAL(14,4).');
        }
        if (!is_string($row['currency'] ?? null) || !preg_match('/^[A-Z]{3}$/D', $row['currency'])) {
            throw new InvalidArgumentException('currency: expected a three-letter uppercase currency code.');
        }
        $id = array_key_exists('campaignId', $row) ? $row['campaignId'] : '';
        return [
            'date' => self::date($row['date'] ?? null),
            'platform' => self::platform($row['platform'] ?? null),
            'campaignId' => self::label(is_int($id) ? (string) $id : $id, 'campaignId', 64, false),
            'campaignName' => self::label($row['campaignName'] ?? null, 'campaignName', 255, true),
            'currency' => $row['currency'],
            'cost' => (string) $amount,
            'clicks' => self::countValue($row['clicks'] ?? null, 'clicks', '2147483647'),
            'impressions' => self::countValue($row['impressions'] ?? null, 'impressions', '9223372036854775807'),
        ];
    }
}
