<?php

namespace Piwik\Plugins\CampaignCosts\Model;

use Piwik\API\Request;
use Piwik\Common;
use Piwik\DataTable;
use Piwik\Metrics;
use Piwik\Period\Factory;
use Piwik\Piwik;
use Piwik\Plugin\Manager;
use Piwik\Site;

final class Analytics
{
    /**
     * Resolves period and date once in the site's timezone, like Matomo's own reports. Accepts the
     * dates Matomo accepts (YYYY-MM-DD, today, yesterday, for ranges also lastN, previousN and
     * "YYYY-MM-DD,YYYY-MM-DD"), but only one period: a multi-period request has no single cost total.
     */
    public static function period(int $site, $period, $date): array
    {
        if (!is_string($period) || !in_array($period, ['day', 'week', 'month', 'year', 'range'], true)
            || !is_string($date) || $date === '') {
            throw new \InvalidArgumentException('Expected period day, week, month, year or range and a date.');
        }
        if ($period !== 'range' && (str_contains($date, ',') || preg_match('/^(last|previous)\d+$/iD', $date))) {
            throw new \InvalidArgumentException('Expected a single date. Use period=range for a date range.');
        }
        try {
            $p = Factory::build($period, $date, Site::getTimezoneFor($site));
        } catch (\Exception $e) {
            throw new \InvalidArgumentException('Invalid date for this period: ' . $e->getMessage());
        }
        return [$p->getDateStart()->toString(), $p->getDateEnd()->toString()];
    }

    public static function buckets(int $site, string $period, string $date, array $costs): array
    {
        $params = ['idSite' => $site, 'period' => $period, 'date' => $date, 'format' => 'original',
            'filter_limit' => -1, 'format_metrics' => 0, 'disable_generic_filters' => 1, 'expanded' => 0];
        $ecommerce = Site::isEcommerceEnabledFor($site);
        if (!Manager::getInstance()->isPluginActivated('MarketingCampaignsReporting')) {
            return self::read('Referrers.getCampaigns', $params, '', 'name', $ecommerce);
        }
        // Visits with a tracking ID come from MCR's ID report, visits without one from the core report.
        // Verified with Marketing Campaigns Reporting 5.2.3 (Matomo 5.14.3) and 6.1.1 (Matomo 6.0.0).
        $ids = self::read('MarketingCampaignsReporting.getId', $params, 'campaignId!=', 'id', $ecommerce);
        $names = self::read('Referrers.getCampaigns', $params, 'campaignId==', 'name', $ecommerce);
        $costIds = [];
        $idlessNames = [];
        foreach ($costs as $cost) {
            if (Input::usableId($cost['campaignId'])) {
                $costIds[$cost['campaignId']] = true;
            } else {
                $idlessNames[Report::nameKey($cost['campaignName'])] = true;
            }
        }
        if ($idlessNames && count($ids) > 1) {
            // Every ID without costs needs its own report below. Ask once which names were tracked with an ID at
            // all, so that this only happens if a cost row can match. "Others" can hide any name.
            $tracked = self::read('Referrers.getCampaigns', $params, 'campaignId!=', 'name', $ecommerce);
            if (!in_array('summary', array_column($tracked, 'by'), true)) {
                $idlessNames = array_intersect_key($idlessNames,
                    array_flip(array_map([Report::class, 'nameKey'], array_column($tracked, 'label'))));
            }
        }
        foreach ($ids as $bucket) {
            if (!$idlessNames || $bucket['by'] !== 'id' || isset($costIds[$bucket['label']])) {
                $names[] = $bucket;
                continue;
            }
            // A CSV row without a usable ID can still match named visits carrying a tracking ID.
            $segment = 'campaignId==' . rawurlencode($bucket['label']);
            foreach (self::read('Referrers.getCampaigns', $params, $segment, 'name', $ecommerce) as $detail) {
                if ($detail['by'] !== 'name' || !isset($idlessNames[Report::nameKey($detail['label'])])) {
                    continue;
                }
                $detail['by'] = 'idlessCostName';
                $names[] = $detail;
                foreach (['visits', 'conversions', 'revenue'] as $metric) {
                    $bucket[$metric] -= $detail[$metric];
                }
            }
            if ($bucket['visits'] < 0 || $bucket['conversions'] < 0) {
                throw new \UnexpectedValueException('Campaign archives disagree. Re-archive the selected period.');
            }
            if ($bucket['visits'] || $bucket['conversions'] || abs($bucket['revenue']) > 0.000001) {
                $names[] = $bucket;
            }
        }
        return $names;
    }

    private static function read(string $method, array $params, string $segment, string $by, bool $ecommerce): array
    {
        $table = Request::processRequest($method, $params + ['segment' => $segment], []);
        if (!$table instanceof DataTable) {
            throw new \UnexpectedValueException("Expected a campaign table from $method.");
        }
        $rows = [];
        foreach ($table->getRows() as $rowId => $row) {
            $columns = $row->getColumns();
            if (defined(DataTable::class . '::LABEL_TOTALS_ROW') && $columns['label'] === DataTable::LABEL_TOTALS_ROW) {
                continue;
            }
            // Some archives expose numeric metric indexes before queued filters replace column names.
            $columns = self::namedMetrics($columns, [
                'nb_visits' => 'INDEX_NB_VISITS', 'nb_conversions' => 'INDEX_NB_CONVERSIONS',
                'revenue' => 'INDEX_REVENUE', 'goals' => 'INDEX_GOALS',
            ]);
            if (!isset($columns['nb_visits'])) {
                throw new \UnexpectedValueException("Campaign visits missing from $method.");
            }
            if (isset($columns['goals'])) {
                foreach ($columns['goals'] as $key => $goal) {
                    $columns['goals'][$key] = self::namedMetrics($goal, [
                        'nb_conversions' => 'INDEX_GOAL_NB_CONVERSIONS', 'revenue' => 'INDEX_GOAL_REVENUE',
                    ]);
                }
            }
            [$conversions, $revenue] = self::goals($columns, $ecommerce);
            // Matomo truncates long campaign reports into an "Others" row (label -1).
            $summary = $rowId === DataTable::ID_SUMMARY_ROW || $columns['label'] == DataTable::LABEL_SUMMARY_ROW;
            $rows[] = [
                'by' => $summary ? 'summary' : $by,
                // Archived labels are HTML-encoded ("tom &amp; jerry"). Decode once for matching and display.
                'label' => $summary ? Piwik::translate('General_Others') : Common::unsanitizeInputValue((string) $columns['label']),
                'visits' => (int) $columns['nb_visits'], 'conversions' => $conversions, 'revenue' => $revenue,
            ];
        }
        return $rows;
    }

    private static function namedMetrics(array $columns, array $mapping): array
    {
        foreach ($mapping as $name => $index) {
            $constant = Metrics::class . '::' . $index;
            if (!isset($columns[$name]) && defined($constant) && array_key_exists(constant($constant), $columns)) {
                $columns[$name] = $columns[constant($constant)];
            }
        }
        return $columns;
    }

    public static function goals(array $columns, bool $ecommerce): array
    {
        // Handles named ("idgoal=1", "idgoal=ecommerceOrder") and numeric goal keys. Goal and order
        // revenue verified end-to-end on Matomo 5.14.3 and 6.0.0.
        $goals = $columns['goals'] ?? [];
        if ($ecommerce) {
            foreach (['idgoal=ecommerceOrder', 'idgoal=0', 'ecommerceOrder', 0] as $key) {
                if (isset($goals[$key])) {
                    return [(int) ($goals[$key]['nb_conversions'] ?? 0), (float) ($goals[$key]['revenue'] ?? 0)];
                }
            }
            return [(int) ($columns['goal_ecommerceOrder_nb_conversions'] ?? 0),
                (float) ($columns['goal_ecommerceOrder_revenue'] ?? 0)];
        }
        $count = 0;
        $amount = 0.0;
        foreach ($goals as $key => $goal) {
            if (preg_match('/^(?:idgoal=)?[1-9]\d*$/D', (string) $key)) {
                $count += (int) ($goal['nb_conversions'] ?? 0);
                $amount += (float) ($goal['revenue'] ?? 0);
            }
        }
        return [(int) ($columns['nb_conversions'] ?? $count), (float) ($columns['revenue'] ?? $amount)];
    }
}
