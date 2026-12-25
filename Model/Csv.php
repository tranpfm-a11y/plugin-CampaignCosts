<?php

namespace Piwik\Plugins\CampaignCosts\Model;

use Generator;
use InvalidArgumentException;

final class Csv
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    private const HEADERS = [
        'date' => 'date', 'datum' => 'date',
        'platform' => 'platform', 'plattform' => 'platform',
        'campaignid' => 'campaignId', 'kampagnenid' => 'campaignId',
        'campaignname' => 'campaignName', 'kampagnenname' => 'campaignName',
        'cost' => 'cost', 'kosten' => 'cost',
        'currency' => 'currency', 'währung' => 'currency', 'waehrung' => 'currency',
        'clicks' => 'clicks', 'klicks' => 'clicks',
        'impressions' => 'impressions', 'impressionen' => 'impressions',
    ];

    /** Record numbers count the header as record 1, including skipped blank records. */
    public static function entries(string $csv): Generator
    {
        if (strlen($csv) > self::MAX_BYTES || preg_match('//u', $csv) !== 1 || str_contains($csv, "\0")) {
            throw new InvalidArgumentException('Expected a UTF-8 CSV file of up to 5 MiB.');
        }
        $file = fopen('php://temp', 'w+b');
        try {
            fwrite($file, str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv);
            rewind($file);
            $header = fgets($file, 2048);
            if ($header === false || strlen($header) >= 2047) {
                throw new InvalidArgumentException('Missing or invalid CSV header.');
            }
            foreach ([',', ';', "\t"] as $delimiter) {
                $names = str_getcsv((string) $header, $delimiter, '"', '');
                $columns = [];
                foreach ($names as $name) {
                    $name = strtolower(str_replace([' ', '-', '_', 'Ä'], ['', '', '', 'ä'], trim((string) $name)));
                    $columns[] = self::HEADERS[$name] ?? '';
                }
                if (count($columns) === 8 && count(array_unique($columns)) === 8 && !in_array('', $columns, true)) {
                    break;
                }
            }
            if (count($columns) !== 8 || count(array_unique($columns)) !== 8 || in_array('', $columns, true)) {
                throw new InvalidArgumentException('Expected the eight German or English campaign cost headers.');
            }
            $german = $names[array_search('date', $columns, true)];
            $german = strtolower(trim($german)) === 'datum';
            // All eight fields are single-line values. Check quoting and column count before splitting,
            // so that a broken quote cannot consume subsequent records or create an unbounded column array.
            $sep = preg_quote($delimiter, '~');
            $field = '(?:"(?:[^"]++|"")*+"|[^"' . $sep . ']*+)';
            $record = '~^' . $field . '(?:' . $sep . $field . '){7}$~D';
            $number = 1;
            while (($line = fgets($file)) !== false) {
                ++$number;
                $line = rtrim($line, "\r\n");
                if ($line === '') {
                    continue;
                }
                $entry = ['row' => $number];
                try {
                    if (preg_match($record, $line) !== 1) {
                        throw new InvalidArgumentException('Expected eight columns with valid CSV quoting.');
                    }
                    $cells = str_getcsv($line, $delimiter, '"', '');
                    $r = array_combine($columns, array_map('trim', $cells));
                    $entry['campaignId'] = $r['campaignId'];
                    if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/D', $r['date'], $date)) {
                        $r['date'] = sprintf('%s-%02d-%02d', $date[3], $date[2], $date[1]);
                    }
                    $entry += ['date' => $r['date'], 'platform' => $r['platform']];
                    $r['cost'] = self::decimal($r['cost'], $german);
                    foreach (['clicks', 'impressions'] as $field) {
                        $n = $r[$field];
                        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $n)) {
                            $n = str_replace('.', '', $n);
                        }
                        $r[$field] = $n === '' ? null : $n;
                    }
                    $entry['data'] = Input::row($r);
                } catch (InvalidArgumentException $e) {
                    $entry['reason'] = $e->getMessage();
                    $entry['sample'] = mb_substr($line, 0, 800, 'UTF-8');
                }
                yield $entry;
            }
        } finally {
            fclose($file);
        }
    }

    private static function decimal(string $value, bool $german): string
    {
        if (str_contains($value, ',')) {
            if (!preg_match('/^(?:\d+|\d{1,3}(?:\.\d{3})+),\d{1,4}$/D', $value)) {
                throw new InvalidArgumentException('cost: invalid grouping or decimal places.');
            }
            return str_replace(',', '.', str_replace('.', '', $value));
        }
        if ($german && preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $value)) {
            return str_replace('.', '', $value);
        }
        return $value;
    }
}
