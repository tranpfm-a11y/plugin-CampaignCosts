<?php

namespace Piwik\Plugins\CampaignCosts;

use Piwik\Common;
use Piwik\Db;
use Piwik\DbHelper;
use Piwik\Plugin;

class CampaignCosts extends Plugin
{
    public const TABLE = 'campaign_costs';

    public function install()
    {
        // DbHelper applies the engine, charset, collation and row format configured for this Matomo.
        // The key holds the hex SHA-1 of the exact campaign name instead of the name itself. It stays at
        // 335 bytes and therefore also fits the 767-byte index limit of older MySQL row formats.
        DbHelper::createTable(self::TABLE, "
            idsite INT UNSIGNED NOT NULL,
            `date` DATE NOT NULL,
            platform VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            campaign_id VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
            name_hash CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            campaign_name VARCHAR(255) NOT NULL,
            currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            cost DECIMAL(14,4) NOT NULL,
            clicks INT NULL,
            impressions BIGINT NULL,
            imported_at DATETIME NOT NULL,
            source ENUM('api','csv') NOT NULL,
            PRIMARY KEY (idsite, `date`, platform, campaign_id, name_hash)");
    }

    public function uninstall()
    {
        Db::exec('DROP TABLE IF EXISTS `' . Common::prefixTable(self::TABLE) . '`');
    }
}
