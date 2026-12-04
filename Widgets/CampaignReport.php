<?php

namespace Piwik\Plugins\CampaignCosts\Widgets;

use Piwik\Plugins\CampaignCosts\Controller;
use Piwik\Widget\Widget;
use Piwik\Widget\WidgetConfig;

class CampaignReport extends Widget
{
    public static function configure(WidgetConfig $config)
    {
        // Acquisition > Campaign costs. Matomo passes the selected period and date to render().
        $config->setCategoryId('Referrers_Referrers');
        $config->setSubcategoryId('CampaignCosts_Title');
        $config->setName('CampaignCosts_Title');
        $config->setOrder(80);
    }

    public function render()
    {
        return (new Controller())->report();
    }
}
