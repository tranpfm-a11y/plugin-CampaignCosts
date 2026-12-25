<?php

namespace Piwik\Plugins\CampaignCosts\Model;

final class Report
{
    private static function ratio($value, $base, float $factor = 1): ?float
    {
        if ($value === null || $base === null || (float) $base === 0.0) {
            return null;
        }
        return (float) $value / (float) $base * $factor;
    }

    public static function metrics(array $row, string $siteCurrency): array
    {
        $comparable = $row['currency'] === $siteCurrency;
        return [
            'cpc' => self::ratio($row['cost'], $row['clicks']),
            'roas' => $comparable ? self::ratio($row['revenue'], $row['cost']) : null,
            'kur' => $comparable ? self::ratio($row['cost'], $row['revenue'], 100) : null,
            'cpa' => self::ratio($row['cost'], $row['conversions']),
        ];
    }

    public static function nameKey(string $label): string
    {
        return mb_strtolower(trim($label), 'UTF-8');
    }

    /** Analytics are disjoint buckets. A bucket can contribute its metrics at most once. */
    public static function build(array $costs, array $analytics, string $currency): array
    {
        $candidates = [];
        $groups = [];
        $rows = [];
        $foreign = [];
        $empty = ['visits' => null, 'conversions' => null, 'revenue' => null];
        foreach ($costs as $cost) {
            $name = 'name:' . self::nameKey($cost['campaignName']);
            $usableId = Input::usableId($cost['campaignId']);
            $identity = $usableId ? 'id:' . $cost['campaignId'] : $name;
            $group = serialize([$cost['platform'], $cost['currency'], $identity]);
            if (isset($groups[$group])) {
                // A rename keeps its ID. Retain the first sorted label for display and index every alias.
                $i = $groups[$group];
                $rows[$i]['cost'] += $cost['cost'];
                foreach (['clicks', 'impressions'] as $metric) {
                    $rows[$i][$metric] = $rows[$i][$metric] === null || $cost[$metric] === null
                        ? null : $rows[$i][$metric] + $cost[$metric];
                }
            } else {
                $i = count($rows);
                $groups[$group] = $i;
                $rows[] = $cost + $empty + ['status' => 'costOnly', 'match' => null];
            }
            $candidates[$identity][$i] = $i;
            $candidates[$name][$i] = $i;
            if (!$usableId) {
                $candidates['idless:' . $name][$i] = $i;
            }
            if ($cost['currency'] !== $currency) {
                $foreign[$cost['currency']] = true;
            }
        }
        foreach ($analytics as $bucket) {
            $isId = $bucket['by'] === 'id';
            $key = $isId ? 'id:' . $bucket['label'] : 'name:' . self::nameKey($bucket['label']);
            if ($bucket['by'] === 'idlessCostName') {
                $key = 'idless:' . $key;
            }
            $matches = $bucket['by'] === 'summary' ? [] : ($candidates[$key] ?? []);
            if (count($matches) === 1) {
                $i = reset($matches);
                $rows[$i]['status'] = 'matched';
                $previous = $rows[$i]['match'];
                $method = $isId ? 'id' : 'name';
                $rows[$i]['match'] = $previous === null || $previous === $method ? $method : 'id+name';
                foreach (array_keys($empty) as $metric) {
                    $rows[$i][$metric] = ($rows[$i][$metric] ?? 0) + $bucket[$metric];
                }
                continue;
            }
            $rows[] = [
                'platform' => null, 'campaignId' => $isId ? $bucket['label'] : '',
                'campaignName' => $isId ? '' : $bucket['label'], 'currency' => null,
                'cost' => null, 'clicks' => null, 'impressions' => null,
                'status' => 'matomoOnly', 'match' => count($matches) > 1 ? 'ambiguous' : null,
                'visits' => $bucket['visits'], 'conversions' => $bucket['conversions'], 'revenue' => $bucket['revenue'],
            ];
        }
        foreach ($rows as &$row) {
            // SQL sums arrive as decimal strings. Return numbers so API clients see one type per column.
            foreach (['cost' => 'float', 'clicks' => 'int', 'impressions' => 'int', 'visits' => 'int',
                'conversions' => 'int', 'revenue' => 'float'] as $metric => $type) {
                if ($row[$metric] !== null) {
                    $row[$metric] = $type === 'int' ? (int) $row[$metric] : round((float) $row[$metric], 4);
                }
            }
            $row += self::metrics($row, $currency);
        }
        unset($row);
        return ['siteCurrency' => $currency, 'foreignCurrencies' => array_keys($foreign), 'rows' => $rows];
    }
}
