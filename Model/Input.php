<?php

namespace Piwik\Plugins\CampaignCosts\Model;

use InvalidArgumentException;

final class Input
{
    public const PLATFORMS = ['google_ads', 'microsoft_ads', 'meta', 'linkedin', 'tiktok', 'other'];

    /** What people and tools write into an ID cell when there is no ID, in English and German. See idProblem(). */
    private const PLACEHOLDERS = 'n[./ ]{0,2}[av]|n/d|k[./] ?a|nan|nil|null|none|undefined|unknown|unbekannt|empty|leer'
        . '|tbd|true|false|wahr|falsch|error|fehler|not[ _](?:set|available)|nicht (?:gesetzt|verfügbar|vorhanden)'
        . '|keine?(?: angabe| id)?|(?:no|ohne) id|loading|wird geladen';

    /** Error values of Excel and Google Sheets, in English and German. */
    private const SPREADSHEET_ERRORS = '#(?:n/a|nv|(?:null|div/0|value|wert|ref|bezug|name|num|zahl|spill|überlauf|calc|kalk'
        . '|field|feld|blocked|blockiert|connect|verbinden|busy|beschäftigt|unknown|unbekannt|python|error|fehler) ?[!?]'
        . '|getting_data|daten_abrufen)';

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

    /**
     * The campaign number of an ad platform without the spaces and the apostrophe of a spreadsheet cell. Any other ID
     * stays unchanged. The IDs of "other" can be free text: "12" and "1 2" may be two campaigns there.
     */
    public static function cleanId(string $platform, string $id): string
    {
        if ($platform === 'other') {
            return $id;
        }
        $number = preg_replace(['/[\p{Z}\p{Cf}]+/u', "/^'/"], '', $id);
        return preg_match('/^[0-9]+$/D', $number) === 1 ? $number : $id;
    }

    /**
     * The number of a campaign on its ad platform, without leading zeros. Null if the ID does not prove which
     * campaign is meant. This is a positive list on purpose: no list of placeholders can ever be complete.
     * Campaign IDs are positive integers at Google Ads (int64), Microsoft Advertising (long), Meta (numeric
     * string), LinkedIn (integer, or a URN in its reports) and TikTok. The platform "other" can hold several ad
     * networks whose IDs may collide.
     */
    public static function campaignNumber(string $platform, string $id): ?string
    {
        if ($platform === 'other') {
            return null;
        }
        if ($platform === 'linkedin' && preg_match('/^urn:li:sponsoredCampaign:([0-9]+)$/D', $id, $urn) === 1) {
            $id = $urn[1];
        }
        return preg_match('/^0*([1-9][0-9]*)$/D', self::cleanId($platform, $id), $number) === 1 ? $number[1] : null;
    }

    /**
     * Why an ID identifies no campaign, for a message. An empty ID needs none, and "other" has no known format.
     *
     * @return string|null 'placeholder', 'shortened', 'text' or null
     */
    public static function idWarning(string $platform, string $id): ?string
    {
        return self::idProblem($id)
            ?? ($id !== '' && $platform !== 'other' && self::campaignNumber($platform, $id) === null ? 'text' : null);
    }

    /**
     * Known values that say "no ID": a placeholder such as "--", "0", "-1" or "n.a.", an error value of a
     * spreadsheet ("#REF!", "#BEZUG!"), or an ID that a spreadsheet shortened to scientific notation
     * ("1,23457E+10"). Used for messages and to keep campaigns apart in the report. What an import may replace
     * depends on campaignNumber() alone. Only the whole ID counts, "NA-Winter" is no placeholder.
     *
     * @return string|null 'placeholder', 'shortened' or null
     */
    public static function idProblem(string $id): ?string
    {
        if ($id === '') {
            return null;
        }
        // Spreadsheets add non-breaking spaces, and an apostrophe marks a cell as text.
        $id = preg_replace(['~[\p{Z}\p{Cf}]+~u', '~^[ \'"]+|[ \'"]+$~D'], [' ', ''], $id);
        if (preg_match('~^\d+(?:[.,]\d+)?(?:E| ?E ?\+ ?)\d+$~iDu', $id) === 1) {
            return 'shortened';
        }
        $empty = '[\W_]*|\W*[-\x{2010}-\x{2015}\x{2212}]?0+(?:[.,]0+)*\W*'; // only punctuation, or zero
        $minusOne = '[-\x{2010}-\x{2015}\x{2212}] ?1(?:[.,]0+)?';
        $word = '[\W_]*(?:' . self::PLACEHOLDERS . ')[\W_]*';
        return preg_match("~^(?:$empty|$minusOne|" . self::SPREADSHEET_ERRORS . "|$word)$~iDu", $id) === 1 ? 'placeholder' : null;
    }

    /**
     * Whether the report may treat the ID as one campaign. Otherwise only the name tells campaigns apart. An ID
     * with a replacement character can come from several IDs, see bmpOnly().
     */
    public static function usableId(string $id): bool
    {
        return $id !== '' && !str_contains($id, "\u{FFFD}") && self::idProblem($id) === null;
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
        $date = self::date($row['date'] ?? null);
        $platform = self::platform($row['platform'] ?? null);
        return [
            'date' => $date,
            'platform' => $platform,
            'campaignId' => self::cleanId($platform, self::label(is_int($id) ? (string) $id : $id, 'campaignId', 64, false)),
            'campaignName' => self::label($row['campaignName'] ?? null, 'campaignName', 255, true),
            'currency' => $row['currency'],
            'cost' => (string) $amount,
            'clicks' => self::countValue($row['clicks'] ?? null, 'clicks', '2147483647'),
            'impressions' => self::countValue($row['impressions'] ?? null, 'impressions', '9223372036854775807'),
        ];
    }
}
