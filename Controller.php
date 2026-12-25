<?php

namespace Piwik\Plugins\CampaignCosts;

use InvalidArgumentException;
use Piwik\Nonce;
use Piwik\Piwik;
use Piwik\Plugin\ControllerAdmin;
use Piwik\Plugins\CampaignCosts\Model\CostStore;
use Piwik\Plugins\CampaignCosts\Model\Csv;
use Piwik\Plugins\CampaignCosts\Model\Input;
use Piwik\Request;
use Piwik\Session\SessionNamespace;
use Piwik\View;

class Controller extends ControllerAdmin
{
    private const PAGE_SIZE = 100;

    /** Report fragment for the Acquisition subcategory and the dashboard widget. */
    public function report()
    {
        $request = Request::fromRequest();
        $site = $request->getIntegerParameter('idSite');
        Piwik::checkUserHasViewAccess($site);
        $report = API::getInstance()->getCampaignReport(
            $site, $request->getStringParameter('period', 'day'), $request->getStringParameter('date', 'today')
        );
        return $this->renderTemplateAs('report', ['report' => $report], 'basic');
    }

    public function manage()
    {
        return $this->adminPage($this->writerSite());
    }

    public function preview()
    {
        $site = $this->writerSite();
        $this->verifyForm($site);
        $session = $this->session($site);
        // A new upload always replaces the pending preview, also when the new file is rejected.
        unset($session->pending);
        $upload = $_FILES['csv'] ?? [];
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? '')) {
            return $this->adminPage($site, null, Piwik::translate('CampaignCosts_UploadFailed'));
        }
        $bytes = file_get_contents($upload['tmp_name'], false, null, 0, Csv::MAX_BYTES + 1);
        if ($bytes === false) {
            return $this->adminPage($site, null, Piwik::translate('CampaignCosts_UploadFailed'));
        }
        // Validate and render before storing. The file stays server-side in the user's session.
        $token = bin2hex(random_bytes(16));
        try {
            $html = $this->adminPage($site, null, null, $bytes, $token);
        } catch (InvalidArgumentException $e) {
            return $this->adminPage($site, null, $e->getMessage());
        }
        // Compressed and base64 encoded: Matomo keeps sessions in a MEDIUMTEXT column, and MySQL 5.7
        // rejects packets above 4 MB by default. CSV text compresses to a fraction of its size.
        $session->pending = ['csv' => base64_encode(gzcompress($bytes, 6)), 'token' => $token, 'until' => time() + 1800];
        return $html;
    }

    public function apply()
    {
        $site = $this->writerSite();
        $this->verifyForm($site);
        $session = $this->session($site);
        $pending = $this->pending($session);
        if (!$pending || !hash_equals($pending['token'], (string) ($_POST['previewToken'] ?? ''))) {
            return $this->adminPage($site, null, Piwik::translate('CampaignCosts_Expired'));
        }
        $result = (new CostStore())->import($site, Csv::entries($pending['csv']), 'csv', false);
        unset($session->pending);
        $message = Piwik::translate('CampaignCosts_Imported',
            [$result['inserted'], $result['replaced'], $result['rejectedCount']]);
        if ($result['warningCount']) {
            $message .= ' ' . Piwik::translate('CampaignCosts_ImportedUnusableIds', [$result['warningCount']]);
        }
        return $this->adminPage($site, $message, null, null, null, $result['notices']);
    }

    public function delete()
    {
        $site = $this->writerSite();
        $this->verifyForm($site);
        try {
            [$from, $to] = Input::range($_POST['dateFrom'] ?? null, $_POST['dateTo'] ?? null);
            $platform = Input::platform($_POST['platform'] ?? null);
        } catch (InvalidArgumentException $e) {
            return $this->adminPage($site, null, $e->getMessage());
        }
        $count = (new CostStore())->delete($site, $platform, $from, $to);
        return $this->adminPage($site, Piwik::translate('CampaignCosts_Deleted', [$count]));
    }

    private function writerSite(): int
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite');
        Piwik::checkUserHasWriteAccess($site);
        return $site;
    }

    private function verifyForm(int $site): void
    {
        // POST plus a session nonce. Nonce::verifyNonce also rejects foreign Origin and Referer headers.
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($_POST['nonce'] ?? null)
            || !Nonce::verifyNonce('CampaignCosts.manage.' . $site, $_POST['nonce'])) {
            throw new InvalidArgumentException(Piwik::translate('CampaignCosts_InvalidForm'));
        }
    }

    private function session(int $site): SessionNamespace
    {
        return new SessionNamespace('CampaignCosts_' . $site . '_' . Piwik::getCurrentUserLogin());
    }

    private function pending(SessionNamespace $session): ?array
    {
        $pending = $session->pending;
        if (!is_array($pending)) {
            return null;
        }
        $raw = ($pending['until'] ?? 0) > time() ? base64_decode((string) ($pending['csv'] ?? ''), true) : false;
        $csv = is_string($raw) && $raw !== '' ? @gzuncompress($raw) : false;
        if (!is_string($csv)) {
            unset($session->pending);
            return null;
        }
        $pending['csv'] = $csv;
        return $pending;
    }

    private function adminPage(int $site, ?string $message = null, ?string $error = null, ?string $csv = null,
        ?string $token = null, array $notices = [])
    {
        $page = 1;
        if ($csv === null) {
            $pending = $this->pending($this->session($site));
            $csv = $pending['csv'] ?? null;
            $token = $pending['token'] ?? null;
            $page = max(1, Request::fromRequest()->getIntegerParameter('previewPage', 1));
        }
        $store = new CostStore();
        $preview = [];
        $valid = $rejected = 0;
        $idProblems = ['shortened' => 0, 'placeholder' => 0, 'text' => 0];
        if ($csv !== null) {
            $result = $store->preview($site, Csv::entries($csv),
                function (array $entry) use (&$preview, &$valid, &$rejected, &$idProblems, $page) {
                    if (intdiv($valid + $rejected, self::PAGE_SIZE) + 1 === $page) {
                        $preview[] = $entry;
                    }
                    if (isset($entry['idProblem'])) {
                        ++$idProblems[$entry['idProblem']];
                    }
                    if (isset($entry['reason'])) {
                        ++$rejected;
                    } else {
                        ++$valid;
                    }
                });
            $notices = $result['notices'];
        }
        $view = new View('@CampaignCosts/manage');
        $this->setBasicVariablesView($view);
        $view->idSite = $site;
        $view->message = $message;
        $view->error = $error;
        $view->nonce = Nonce::getNonce('CampaignCosts.manage.' . $site);
        $view->intervals = $store->intervals($site);
        $view->preview = $preview;
        $view->previewToken = $token;
        $view->valid = $valid;
        $view->rejected = $rejected;
        $view->idProblems = $idProblems;
        $view->notices = $notices;
        $view->page = $page;
        $view->pages = (int) ceil(($valid + $rejected) / self::PAGE_SIZE);
        return $view->render();
    }
}
