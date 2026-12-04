<?php

namespace Piwik\Plugins\CampaignCosts;

use Piwik\Access;
use Piwik\Menu\MenuAdmin;
use Piwik\Piwik;
use Piwik\Plugin\Menu as PluginMenu;
use Piwik\Request;

class Menu extends PluginMenu
{
    public function configureAdminMenu(MenuAdmin $menu)
    {
        // Shown under Websites (Measurables) to users with Write access. The link opens the website
        // selected in the current request, or else the first website the user can write to.
        try {
            $site = Request::fromRequest()->getIntegerParameter('idSite', 0);
        } catch (\InvalidArgumentException $e) {
            $site = 0;
        }
        if ($site < 1 || !Piwik::isUserHasWriteAccess($site)) {
            $writable = Access::getInstance()->getSitesIdWithAtLeastWriteAccess();
            if (!$writable) {
                return;
            }
            sort($writable);
            $site = (int) reset($writable);
        }
        $menu->addMeasurableItem('CampaignCosts_Title', $this->urlForAction('manage', ['idSite' => $site]), 35);
    }
}
