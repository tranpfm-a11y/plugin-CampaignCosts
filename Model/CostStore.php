<?php

namespace Piwik\Plugins\CampaignCosts\Model;

use Piwik\Common;
use Piwik\Db;
use Piwik\Db\Settings;
use Throwable;

final class CostStore
{
    /** Most examples per kind of notice. */
    private const EXAMPLES = 5;

    private const WARNINGS = [
        'placeholder' => 'campaignId: this is a placeholder, not an ID. The row replaces only a stored row with the same '
            . 'value and campaign name. Send the real ID or leave it empty.',
        'shortened' => 'campaignId: a spreadsheet shortened this ID (scientific notation) and digits are lost. The row '
            . 'replaces only a stored row with the same value and campaign name. Format the ID column as text before the '
            . 'IDs are entered or loaded, or use the original export of the ad platform.',
        'text' => 'campaignId: the campaign IDs of this platform are numbers. The row replaces only a stored row with the '
            . 'same value and campaign name.',
    ];

    private string $table;

    public function __construct()
    {
        $this->table = Common::prefixTable('campaign_costs');
    }

    // Serialise plugin mutations per website so that even identical retries have exact counts.
    private function mutate(int $site, callable $work)
    {
        $db = Db::get();
        $db->beginTransaction();
        try {
            $sites = Common::prefixTable('site');
            if (!Db::fetchOne("SELECT idsite FROM `$sites` WHERE idsite = ? FOR UPDATE", [$site])) {
                throw new \InvalidArgumentException('Unknown website.');
            }
            $result = $work();
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Stores the rows and never removes costs silently that it does not clearly replace itself. A row replaces the
     * stored row with the same website, day, platform, campaign ID and campaign name. Another stored name is only
     * replaced after an unmistakable rename, see compareDay(). Everything else stays, and the notices of the
     * result list what may count twice.
     */
    public function import(int $site, iterable $entries, string $source, bool $listErrors = true): array
    {
        return $this->mutate($site, fn () => $this->run($site, $entries, $source, $listErrors));
    }

    /** What import() would do with these rows now, without writing. $each receives every checked entry. */
    public function preview(int $site, iterable $entries, ?callable $each = null): array
    {
        return $this->run($site, $entries, null, false, $each);
    }

    private function run(int $site, iterable $entries, ?string $source, bool $listErrors, ?callable $each = null): array
    {
        // Installations still on the 3-byte "utf8" connection charset cannot store emoji and other characters
        // outside the Basic Multilingual Plane. Names get a replacement character, their hash keeps them apart.
        $bmpOnly = stripos((string) (new Settings())->getUsedCharset(), 'utf8mb4') !== 0;
        $result = ['inserted' => 0, 'replaced' => 0, 'rejectedCount' => 0, 'rejected' => [], 'warningCount' => 0,
            'warnings' => [], 'notices' => array_fill_keys(['renamed', 'sameId', 'sameName', 'withoutId', 'repeated'],
                ['count' => 0, 'examples' => []])];
        $batch = [];
        $sent = [];
        $rejected = [];
        foreach ($entries as $entry) {
            if ($bmpOnly && isset($entry['data']) && Input::bmpOnly($entry['data']['campaignId']) !== $entry['data']['campaignId']) {
                $entry = ['row' => $entry['row'], 'date' => $entry['data']['date'], 'platform' => $entry['data']['platform'],
                    'campaignId' => $entry['data']['campaignId'],
                    'sample' => implode(' · ', array_map('strval', $entry['data'])), 'reason' => 'campaignId: this Matomo '
                        . 'database cannot store emoji and other characters outside the Basic Multilingual Plane. '
                        . 'Different IDs would become equal. Remove them from the ID or convert the database to utf8mb4.'];
            }
            $problem = isset($entry['data']) ? Input::idWarning($entry['data']['platform'], $entry['data']['campaignId']) : null;
            if ($each !== null) {
                $each($entry + ($problem === null ? [] : ['idProblem' => $problem]));
            }
            if (isset($entry['reason'])) {
                ++$result['rejectedCount'];
                if ($listErrors) {
                    $result['rejected'][] = ['row' => $entry['row'], 'reason' => $entry['reason']];
                }
                $rejected[self::rejectedKey($entry)] = true;
                continue;
            }
            if ($problem !== null) {
                ++$result['warningCount'];
                if ($listErrors) {
                    $result['warnings'][] = ['row' => $entry['row'], 'reason' => self::WARNINGS[$problem]];
                }
            }
            $data = $entry['data'];
            $data['nameHash'] = sha1($data['campaignName']);
            if ($bmpOnly) {
                $data['campaignName'] = Input::bmpOnly($data['campaignName']);
            }
            $batch[] = $data;
            if (count($batch) === 200) {
                $this->runBatch($site, $source, $batch, $result, $sent);
                $batch = [];
            }
        }
        if ($batch) {
            $this->runBatch($site, $source, $batch, $result, $sent);
        }
        foreach ($sent as $day => $records) {
            $renamed = $this->compareDay($site, $day, $records, $rejected, $result);
            foreach (array_chunk($source === null ? [] : $renamed, 200) as $chunk) {
                $keys = implode(',', array_fill(0, count($chunk), '(?,?,?,?)'));
                $values = array_map(fn ($key) => explode("\t", $day . "\t" . $key), $chunk);
                Db::query("DELETE FROM `$this->table` WHERE idsite = ? AND (`date`,platform,campaign_id,name_hash) IN ($keys)",
                    array_merge([$site], ...$values));
            }
        }
        return $result;
    }

    /**
     * "Day, platform, campaign number" of a rejected row, because it may be another name of this campaign. Without a
     * readable day and platform both are empty and stand for all. An empty number stands for every campaign.
     */
    private static function rejectedKey(array $entry): string
    {
        try {
            $platform = Input::platform($entry['platform'] ?? null);
            $day = Input::date($entry['date'] ?? null) . "\t" . $platform;
        } catch (\InvalidArgumentException $e) {
            $platform = '';
            $day = "\t";
        }
        $id = $entry['campaignId'] ?? '';
        return $day . "\t" . (is_int($id) || is_string($id) ? Input::campaignNumber($platform, (string) $id) : '');
    }

    /**
     * Counts new and replaced rows and writes them, except in a preview ($source is null). $sent remembers every
     * row per day and platform by "ID, name hash", with '+' (new) or '=' (stored before), currency, cost and name.
     * These are strings, not arrays, because one file can have 80,000 rows. No part contains a control character,
     * see Input::label().
     */
    private function runBatch(int $site, ?string $source, array $rows, array &$result, array &$sent): void
    {
        $lookup = [$site];
        $values = [];
        foreach ($rows as $r) {
            array_push($lookup, $r['date'], $r['platform'], $r['campaignId'], $r['nameHash']);
            array_push($values, $site, $r['date'], $r['platform'], $r['campaignId'], $r['nameHash'], $r['campaignName'],
                $r['currency'], $r['cost'], $r['clicks'], $r['impressions'], $source);
        }
        $keys = implode(',', array_fill(0, count($rows), '(?,?,?,?)'));
        $existing = Db::fetchAll("SELECT `date`, platform, campaign_id, name_hash FROM `$this->table`
            WHERE idsite = ? AND (`date`,platform,campaign_id,name_hash) IN ($keys)", $lookup);
        $stored = [];
        foreach ($existing as $r) {
            $stored["$r[date]\t$r[platform]\t$r[campaign_id]\t$r[name_hash]"] = true;
        }
        foreach ($rows as $r) {
            $day = "$r[date]\t$r[platform]";
            $key = "$r[campaignId]\t$r[nameHash]";
            $earlier = $sent[$day][$key] ?? null;
            $state = $earlier[0] ?? (isset($stored["$day\t$key"]) ? '=' : '+');
            $sent[$day][$key] = "$state\t$r[currency]\t$r[cost]\t$r[campaignName]";
            ++$result[$earlier === null && $state === '+' ? 'inserted' : 'replaced'];
            if ($earlier !== null) {
                self::notice($result, 'repeated', $day, $key, $earlier, $key, $sent[$day][$key]);
            }
        }
        if ($source === null) {
            return;
        }
        $slots = implode(',', array_fill(0, count($rows), '(?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())'));
        Db::query("INSERT INTO `$this->table`
            (idsite,`date`,platform,campaign_id,name_hash,campaign_name,currency,cost,clicks,impressions,source,imported_at)
            VALUES $slots ON DUPLICATE KEY UPDATE currency=VALUES(currency), cost=VALUES(cost),
            clicks=VALUES(clicks), impressions=VALUES(impressions), source=VALUES(source), imported_at=VALUES(imported_at)", $values);
    }

    /**
     * Compares the stored rows of one day and platform with the rows of this import and adds the notices. Every
     * stored row that the import does not contain counts at most once:
     * - renamed: replaced. Ad platforms report past days under the current campaign name. This is only certain with
     *   a campaign number, exactly one other stored name and one name in the import that was not stored before.
     *   Several names of one number can be intended, for example an additional fee.
     * - sameId: kept, although the import contains the same ID under another name.
     * - sameName: kept, although the import contains the same name and at least one of the two has no campaign
     *   number. Two different numbers are two campaigns, except if Excel has rounded one of them, see longNumber().
     * - withoutId: kept, has no ID, and the import adds a new name without an ID. It may be the old name.
     *
     * Inside one import, sameId also counts every further spelling of a campaign number ("007" and "7"), and sameName
     * a rounded number next to the exact one.
     *
     * @return string[] keys (ID, name hash) of the rows with an old name
     */
    private function compareDay(int $site, string $day, array $sent, array $rejected, array &$result): array
    {
        [$date, $platform] = explode("\t", $day);
        $byId = $severalNames = $spellings = $nameWithNumber = $nameWithoutNumber = $longNumbers = [];
        $newWithoutId = null;
        foreach ($sent as $key => $record) {
            [$id] = explode("\t", $key);
            [$state, , , $name] = explode("\t", $record);
            $number = Input::campaignNumber($platform, $id);
            $sameId = self::sameId($number, $id);
            $nameKey = Report::nameKey($name);
            if (isset($byId[$sameId])) {
                $severalNames[$sameId] = true;
                $first = $byId[$sameId];
                if (explode("\t", $first)[0] !== $id && !isset($spellings["=$id"])) {
                    $spellings["=$id"] = true;
                    self::notice($result, 'sameId', $day, $first, $sent[$first], $key, $record);
                }
            }
            $byId[$sameId] ??= $key;
            if ($number === null) {
                $nameWithoutNumber[$nameKey] ??= $key;
            } else {
                $nameWithNumber[$nameKey] ??= $key;
                [$long, $counterpart] = self::longNumber($number, $nameKey);
                if ($long !== null && !isset($longNumbers[$long])) {
                    $longNumbers[$long] = $key;
                    if (isset($longNumbers[$counterpart])) {
                        $first = $longNumbers[$counterpart];
                        self::notice($result, 'sameName', $day, $first, $sent[$first], $key, $record);
                    }
                }
            }
            if ($state === '+' && self::withoutId($number, $id)) {
                $newWithoutId ??= $key;
            }
        }
        $others = [];
        $rows = Db::query("SELECT campaign_id, name_hash, campaign_name, currency, cost FROM `$this->table`
            WHERE idsite = ? AND `date` = ? AND platform = ?", [$site, $date, $platform]);
        while ($r = $rows->fetch()) {
            $old = "$r[campaign_id]\t$r[name_hash]";
            if (isset($sent[$old])) {
                continue;
            }
            $record = "=\t$r[currency]\t$r[cost]\t$r[campaign_name]";
            $number = Input::campaignNumber($platform, $r['campaign_id']);
            $sameId = self::sameId($number, $r['campaign_id']);
            $withoutId = self::withoutId($number, $r['campaign_id']);
            $nameKey = Report::nameKey($r['campaign_name']);
            $sameName = $nameWithoutNumber[$nameKey] ?? ($number === null ? $nameWithNumber[$nameKey] ?? null
                : $longNumbers[self::longNumber($number, $nameKey)[1] ?? ''] ?? null);
            if (!$withoutId && isset($byId[$sameId])) {
                $others[$sameId] = (isset($others[$sameId]) ? $others[$sameId] . "\n" : '') . "$old\n$record";
            } elseif ($sameName !== null) {
                self::notice($result, 'sameName', $day, $old, $record, $sameName, $sent[$sameName]);
            } elseif ($withoutId && $newWithoutId !== null) {
                self::notice($result, 'withoutId', $day, $old, $record, $newWithoutId, $sent[$newWithoutId]);
            }
        }
        $renamed = [];
        foreach ($others as $sameId => $stored) {
            $stored = array_chunk(explode("\n", $stored), 2);
            $key = $byId[$sameId];
            $number = substr($sameId, 1);
            $isRename = $sameId[0] === '#' && count($stored) === 1 && !isset($severalNames[$sameId]) && $sent[$key][0] === '+'
                && Input::cleanId($platform, explode("\t", $stored[0][0])[0]) === explode("\t", $key)[0]
                && !array_intersect_key(["$day\t$number" => 1, "$day\t" => 1, "\t\t$number" => 1, "\t\t" => 1], $rejected);
            foreach ($stored as [$old, $record]) {
                self::notice($result, $isRename ? 'renamed' : 'sameId', $day, $old, $record, $key, $sent[$key]);
            }
            if ($isRename) {
                $renamed[] = $stored[0][0];
                // The new name takes the place of the old one, it is no additional row.
                --$result['inserted'];
                ++$result['replaced'];
            }
        }
        return $renamed;
    }

    /** Key for all spellings of one ID: '#' and the campaign number, or '=' and the exact text. */
    private static function sameId(?string $number, string $id): string
    {
        return $number === null ? '=' . $id : '#' . $number;
    }

    /**
     * Excel keeps 15 digits of a number and fills the rest with zeros: 1234567890123456 becomes 1234567890123450.
     * Returns a key for the campaign name and this number, and the key of its possible counterpart: the exact number
     * for a rounded one and the other way round. Null for numbers with up to 15 digits.
     */
    private static function longNumber(string $number, string $nameKey): array
    {
        if (strlen($number) < 16) {
            return [null, null];
        }
        $rounded = trim(substr($number, 15), '0') === '';
        $group = strlen($number) . "\t" . substr($number, 0, 15) . "\t" . $nameKey;
        return [($rounded ? '0' : '1') . $group, ($rounded ? '1' : '0') . $group];
    }

    /** An ID that only consists of replacement characters says nothing either, see Input::bmpOnly(). */
    private static function withoutId(?string $number, string $id): bool
    {
        return $number === null && !Input::usableId(str_replace("\u{FFFD}", '', $id));
    }

    /** Adds one stored row and the row of the import it is compared with. Keys and records as in runBatch(). */
    private static function notice(array &$result, string $kind, string $day, string $old, string $record, string $newKey, string $newRecord): void
    {
        $notice = &$result['notices'][$kind];
        if (++$notice['count'] > self::EXAMPLES) {
            return;
        }
        [$date, $platform] = explode("\t", $day);
        $example = ['date' => $date, 'platform' => $platform];
        foreach ([[$old, $record, ''], [$newKey, $newRecord, 'new']] as [$key, $values, $prefix]) {
            [, $currency, $cost, $name] = explode("\t", $values);
            // DECIMAL(14,4) returns 40.0000 for 40.
            $cost = str_contains($cost, '.') ? rtrim(rtrim($cost, '0'), '.') : $cost;
            foreach (['campaignId' => explode("\t", $key)[0], 'campaignName' => $name, 'cost' => $cost, 'currency' => $currency] as $field => $value) {
                $example[$prefix === '' ? $field : $prefix . ucfirst($field)] = $value;
            }
        }
        $notice['examples'][] = $example;
    }

    public function delete(int $site, string $platform, string $from, string $to): int
    {
        return $this->mutate($site, function () use ($site, $platform, $from, $to) {
            return Db::query("DELETE FROM `$this->table` WHERE idsite=? AND platform=? AND `date` BETWEEN ? AND ?",
                [$site, $platform, $from, $to])->rowCount();
        });
    }

    public function totals(int $site, array $range, string $platform): array
    {
        $params = [$site, ...$range];
        $filter = '';
        if ($platform !== '') {
            $params[] = Input::platform($platform);
            $filter = ' AND platform = ?';
        }
        // A missing daily click count makes the period total and CPC unknown.
        return Db::fetchAll("SELECT platform, campaign_id AS campaignId, campaign_name AS campaignName, currency,
            SUM(cost) AS cost, CASE WHEN COUNT(clicks)=COUNT(*) THEN SUM(clicks) END AS clicks,
            CASE WHEN COUNT(impressions)=COUNT(*) THEN SUM(impressions) END AS impressions
            FROM `$this->table` WHERE idsite=? AND `date` BETWEEN ? AND ? $filter
            GROUP BY platform, campaign_id, name_hash, campaign_name, currency
            ORDER BY campaign_name, platform, campaign_id, currency", $params);
    }

    public function intervals(int $site): array
    {
        $days = Db::fetchAll("SELECT DISTINCT platform, `date` FROM `$this->table`
            WHERE idsite=? ORDER BY platform, `date`", [$site]);
        $ranges = [];
        foreach ($days as $day) {
            $last = array_key_last($ranges);
            $date = $day['date'];
            if ($last !== null && $ranges[$last]['platform'] === $day['platform']
                && (new \DateTimeImmutable($ranges[$last]['to']))->modify('+1 day')->format('Y-m-d') === $date) {
                $ranges[$last]['to'] = $date;
            } else {
                $ranges[] = ['platform' => $day['platform'], 'from' => $date, 'to' => $date];
            }
        }
        return $ranges;
    }
}
