# CampaignCosts

## Description

> **Beta.** The Google Ads and Microsoft Advertising (Bing Ads) scripts have so far only been tested against simulated platform APIs, not in live ad accounts. Please report problems as a GitHub issue.

CampaignCosts adds advertising spend to Matomo’s Acquisition reports. Import daily campaign totals from Google Ads or Microsoft Advertising with an account script, or upload a CSV from another platform. The report shows spend, clicks, visits, conversions, revenue, CPC, CPA, ROAS and cost as a percentage of revenue. The plugin makes no outbound requests and collects no visitor identifiers.

## Setup

1. Install the ZIP in Matomo and activate **CampaignCosts**. Use a tag that starts with `6.` for Matomo 6 and a tag that starts with `5.` for Matomo 5. Uploading a ZIP requires Super User access and `enable_plugin_upload = 1` in `config/config.ini.php`; set it back to `0` afterwards. The plugin requires PHP 8.1 or later.
2. Create a dedicated Matomo user with **Write** access only to the destination website. Generate a personal authentication token for that user. By default Matomo lets new tokens expire after 180 days, so replace the token in the script before that date.
3. Copy the appropriate file from `scripts/` into the advertising account’s script editor. Set `MATOMO_URL` to the HTTPS installation directory, `ID_SITE` to the numeric website ID and `TOKEN_AUTH` to the token. Users who can view scripts in the advertising account can read this token. Schedule one run per day. Each run sends daily totals for the preceding 30 completed days. The preview already sends costs to Matomo. Both scripts read all rows before they send anything, so a run that fails while reading sends nothing. The Google Ads script reads all campaign types. The Microsoft Advertising script reads the campaign, Shopping and Performance Max selectors.
4. For CSV imports, open **Administration → Websites → Campaign costs** on the destination website (users without an Admin role see the section as **Measurables**). Choose a UTF-8 file of up to 5 MiB, review the accepted and rejected records, then import the valid records. The same page lists imported date ranges and lets you delete them.
5. Open **Acquisition → Campaign costs**, select a period or add the widget to a dashboard. Users need View access to read the report.

CSV accepts comma, semicolon and tab delimiters, ISO dates and German dates such as `30.11.2026` or `1.12.2026`. Include all eight headers in German or English. Quote delimiters in names and double embedded quotation marks. Leave unknown clicks and impressions empty. Fill in the numeric campaign ID of the ad platform: only then can the import replace the old name of a renamed campaign. Load or enter campaign IDs in Excel as text, otherwise Excel can shorten them to a form such as `1.23457E+10`. A German `Datum` header makes `1.234` mean one thousand two hundred and thirty-four. With an English `date` header it means 1.234. A decimal comma is accepted in either format.

```csv
Datum;Plattform;Kampagnen-ID;Kampagnenname;Kosten;Währung;Klicks;Impressionen
30.11.2026;meta;;Winter;1.234,50;EUR;100;12.345
```

Allowed platforms are `google_ads`, `microsoft_ads`, `meta`, `linkedin`, `tiktok` and `other`.

### HTTP API

Use the Matomo API at `index.php?module=API&method=CampaignCosts.importCosts&format=json`. POST form fields `idSite`, `token_auth` and `rows`. The latter contains a JSON array with up to 10,000 objects. Requests with `token_auth` or `rows` in the URL are refused, so the token does not end up in access logs.

```json
[{"date":"2026-11-30","platform":"google_ads","campaignId":"007","campaignName":"Winter","cost":40.50,"currency":"EUR","clicks":25,"impressions":1000}]
```

Dates use the website calendar. Send non-negative amounts with up to four decimal places, an uppercase three-letter currency and integer counts. Strings preserve large integer values and leading zeros in IDs. The response includes `inserted`, `replaced`, `rejectedCount`, `rejected`, `warningCount`, `warnings` (stored rows without an ID that identifies a campaign) and `notices`: how many stored records were replaced after a rename (`renamed`) or stay and may count twice (`sameId`, `sameName`, `withoutId`; the first two also compare the rows of the request with each other), and how many rows repeat another row of the request (`repeated`), each with up to five examples. Each rejection identifies the one-based input row and gives a reason. A malformed array or an oversized batch fails before any write.

| API method | Parameters | Access |
| --- | --- | --- |
| `CampaignCosts.getCosts` | `idSite, period, date`, optional `platform` | View |
| `CampaignCosts.getCampaignReport` | `idSite, period, date` | View |
| `CampaignCosts.deleteCosts` | `idSite, platform, dateFrom, dateTo` and token in POST body | Write |

Use `day`, `week`, `month` or `year` with an ISO date, `today` or `yesterday`. Use `period=range` with two comma-separated ISO dates, `lastN` or `previousN` for an inclusive range.

## FAQ

**What happens when I import the same day again?** A record with the same website, day, platform, campaign ID and campaign name replaces the previous record, including its currency and source. A campaign or day that is missing from the import keeps its previous values. An import removes another stored cost in one case only, and always tells you: after a rename. This needs the numeric campaign ID of a named platform, exactly one other name stored for this ID and day, and one new name in the import. In all other cases both records stay and count: with an empty ID, a placeholder such as `--` or `n.a.`, your own text as ID, platform `other`, several names under one ID, or a rejected row of the same day and platform that may belong to the campaign. Costs that are visibly counted twice can be corrected, costs that disappear unnoticed cannot. The preview, the import result and the API response show the number of stored records that may count twice, with examples.

**I import without campaign IDs and renamed a campaign. What now?** Both names are stored and both count, because without an ID nothing tells a rename from a second campaign. The preview and the import result point this out. To clean up safely, first export the affected days completely from all accounts of this platform. Then delete exactly these days on the management page and import the exports. If you fill in the campaign ID column from then on, the next rename is replaced automatically.

**I used an older version and renamed a campaign. What now?** Versions before 6.0.6 counted the days sent again after a rename twice. Since 6.0.7 an import no longer corrects such days on its own, because two names under one ID can also be intended, for example a fee. It reports them instead. [Renamed campaigns](docs/index.md#renamed-campaigns) describes how to find and correct them.

**I used version 5.0.6 or 6.0.6. Are costs missing?** These two versions could delete costs without telling you, if you imported several files or requests for the same day and platform. This affects campaigns that shared a placeholder such as `n.a.` instead of an ID, and additional records under a campaign ID, for example a fee. The update does not bring deleted costs back. Check them once:

1. Export every day that you imported with 5.0.6 or 6.0.6 again. Use the original exports of **all** ad accounts and keep these files.
2. Compare the totals per day, platform and currency with Matomo. The API method `CampaignCosts.getCosts` with `period=day` lists the stored records.
3. If costs are missing, put **all names of one campaign number into one file**, for example the campaign and its fee, and import it. In two files, the second name replaces the first one again.
4. Compare the totals again. If they are too high, see "Costs that may count twice" in the [documentation](docs/index.md#costs-that-may-count-twice).

**How does matching work?** Tag visits with `utm_campaign` or `mtm_campaign`; the value must equal the campaign name in the ad account. The core report matches trimmed names case-insensitively. With Marketing Campaigns Reporting, also send the campaign ID in `utm_id` or `mtm_cid` (`mtm_cid={campaignid}` in Google Ads, `mtm_cid={CampaignId}` in Microsoft Advertising (Bing Ads)) to match by campaign ID, and check with a test click that it reaches the landing page. Do not put `{campaignid}` into `mtm_campaign`: Matomo then shows the ID as the campaign name, and without Marketing Campaigns Reporting no costs match. Keep campaign IDs as strings. Give campaigns distinct names when matching by name. Ambiguous and unmatched entries remain visible.

**Which conversions count?** For an ecommerce website the report uses orders and order revenue. For other websites it uses goal conversions and goal revenue. These figures come from Matomo’s campaign archives. ROAS is revenue divided by spend. A ROAS of 2 means two units of revenue per unit spent.

**Why are some cells empty?** Missing counterparts, unknown clicks and zero denominators leave the corresponding metrics empty. Costs stay in the imported currency and revenue stays in the website currency. ROAS and the cost-to-revenue percentage require matching currencies.

Full documentation: [docs/index.md](docs/index.md). FAQ: [docs/faq.md](docs/faq.md). German guide: [docs/anleitung-de.md](docs/anleitung-de.md).

## Author

Nam Tran, freelance Google Ads and tracking consultant in Munich, Germany.

- Website: [nam-tran.de](https://nam-tran.de/)
- LinkedIn: [Nam Tran](https://www.linkedin.com/in/namtranmuenchen/)
- Matomo setup, campaign tracking and audits (in German): [Matomo consulting](https://nam-tran.de/matomo-experte/)
- Questions about the plugin: [GitHub issues](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues)

## Changelog

See [CHANGELOG.md](CHANGELOG.md).
