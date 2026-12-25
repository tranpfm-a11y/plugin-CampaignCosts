# CampaignCosts documentation

> **Beta.** The Google Ads and Microsoft Advertising (Bing Ads) scripts have so far only been tested against simulated platform APIs. Please report problems as a [GitHub issue](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues).

CampaignCosts brings advertising spend into Matomo. You get spend, clicks, CPC, CPA, ROAS and cost as a share of revenue next to the visits, conversions and revenue Matomo already measures for each campaign.

## Requirements

- Matomo On-Premise 5.x or 6.x with PHP 8.1 or later. Matomo Cloud: according to Matomo, most plugins are preinstalled there, and in a few cases Matomo support can add more. Matomo describes uploading plugin ZIP files for On-Premise only. CampaignCosts is made for Matomo On-Premise. It has not been tested with Matomo Cloud or Matomo for WordPress.
- Installing requires Super User access.
- For the account scripts: your Matomo must be reachable over HTTPS from the internet, because Google and Microsoft send the data from their servers. `index.php` must be reachable without a login page, HTTP password or IP allowlist in front of it.
- Campaign tracking in Matomo: your ad URLs carry `utm_campaign` or `mtm_campaign` (and optionally `utm_id` or `mtm_cid`, see "Matching" below).
- ROAS and cost / revenue need the same currency in the ad account and the Matomo website. Matching daily values need the same time zone.

## Step 1: Install the plugin

1. Install **Campaign Costs** in Matomo under **Administration → Platform → Marketplace** ([Marketplace page](https://plugins.matomo.org/CampaignCosts)) and continue with item 3. Or download the version for your Matomo from GitHub: Matomo 6 needs a tag that starts with `6.` (for example `6.0.2`), Matomo 5 a tag that starts with `5.` (for example `5.0.2`). Take the ZIP of the newest matching tag under [Tags](https://github.com/tranpfm-a11y/plugin-CampaignCosts/tags), or use **Code → Download ZIP** on branch `6.x-dev` or `5.x-dev`.
2. As a Super User, open **Administration → Plugins → Manage Plugins** and click **upload a plugin in .zip format** in the introduction. Choose the ZIP, confirm your password and click **Upload ZIP file**. Uploading works only if `enable_plugin_upload = 1` is set in the `[General]` section of `config/config.ini.php`. Matomo warns that anyone who gains Super User access can then run PHP code through a plugin, so set the value back to `0` after the installation. For a manual installation, unpack the ZIP and copy its folder to `plugins/CampaignCosts` (the folder must be named `CampaignCosts`).
3. Activate **CampaignCosts**. The plugin creates one database table and makes no outbound requests.

## Step 2: Create a user and a token for the import

1. Invite a dedicated Matomo user (for example `costs-import`) under **Administration → System → Users** with **Invite a new user**. Matomo sends the invitation by email and it expires after 7 days by default, so use a mailbox you can read. Give the user the **Write** role for the one website that should receive the costs, and no other access.
2. Accept the invitation, set a password and log in as that user. Open **Administration → Personal → Security**, click **Create new token** and confirm your password.
3. Keep **Only allow secure requests** enabled: the scripts send the token in the POST body. In Matomo 6, set **Token access level** to **Write**.
4. By default Matomo sets the token to expire after 180 days and emails a reminder 30 days before. After that date Matomo rejects the token and the import stops. Note the date and replace the token in the script in time.
5. Copy the token right away, Matomo shows it only once. Use it only in the account script. Anyone who can view scripts in the ad account can read it, and with the Write role it could also create or delete goals on this website. That is why the user gets access to this one website only.

## Step 3a: Send costs from Google Ads

1. In Google Ads open the account's **Scripts** page (Tools → Bulk actions → Scripts, or type "Scripts" into the Google Ads search; menu names may differ slightly between interface versions) and create a new script.
2. Paste the content of [`scripts/google-ads-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/google-ads-script.js).
3. Set the three values at the top:
   ```js
   var MATOMO_URL = 'https://analytics.example.org/'; // your Matomo installation directory, HTTPS
   var ID_SITE = 1;                                  // numeric website ID in Matomo
   var TOKEN_AUTH = 'REPLACE_WITH_WRITE_TOKEN';      // token from step 2
   ```
4. Click **Authorize** and select all checkboxes on Google's consent screen; according to Google, scripts fail otherwise. Then click **Preview**. The preview already sends the costs to Matomo: Google only holds back changes to the ad account, and the script does not check for preview mode. A later run replaces the same days. The log shows how many records Matomo inserted or replaced. If Matomo rejects records, the script stops and the log shows the reason.
5. If the preview looks right, schedule the script **daily**. Each run sends daily totals for the previous 30 completed days, so changes within these 30 days, including a new campaign name, are picked up by the next run that ends without an error.

The script reads all campaign types and sends only campaign totals per day: date, campaign ID and name, cost, currency, clicks and impressions. No personal data. The token travels in the POST body, never in the URL, and the log contains no raw responses.

The script first reads all rows and only then sends them to Matomo, in batches of 250 rows. If reading fails, nothing is sent. If a later batch fails, the batches sent before it stay in Matomo, so single days can be incomplete until the next complete run. Each run sends the previous 30 completed days again and replaces the records already stored. Fix the cause shown in the log and run the script again.

## Step 3b: Send costs from Microsoft Advertising (Bing Ads)

Same as Google Ads, with [`scripts/microsoft-advertising-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/microsoft-advertising-script.js) in **Tools → Scripts** of the Microsoft Advertising account. It reads search, Shopping and Performance Max campaigns. Here too, the preview already sends the costs to Matomo.

The script first reads all 30 days of all campaigns and checks for each day that it read as many campaigns as Microsoft reports. Only then does it send. If a run hits a script limit of the platform while reading, the script stops with an error and sends nothing. If a later batch fails while sending, the batches sent before it stay in Matomo, and the next run replaces them as described for Google Ads.

## Step 3c: Upload a CSV (Meta, LinkedIn, TikTok or any other platform)

1. Open **Administration → Websites → Campaign costs** for the website. Users without an Admin role see the section as **Measurables**.
2. Choose a UTF-8 CSV file of up to 5 MiB. You first see a preview with every accepted and rejected row and the reason. Then import the valid rows.
   The preview also shows which stored records the import replaces after a rename and which ones stay and may count twice.
3. The same page lists imported date ranges and lets you delete days. This removes the costs of all accounts of the platform on these days, so have complete exports ready first (see "Costs that may count twice").

All eight columns are required (German or English headers; spaces, `_` and `-` in headers are ignored), comma, semicolon or tab as delimiter:

| English | German | Example |
| --- | --- | --- |
| date | Datum | `2026-11-30` or `30.11.2026` |
| platform | Plattform | `google_ads`, `microsoft_ads`, `meta`, `linkedin`, `tiktok`, `other` |
| campaign_id | Kampagnen-ID | `21234567890` (the number from the ad platform; may be empty, no placeholder such as `--` or `n.a.`) |
| campaign_name | Kampagnenname | `Winter` |
| cost | Kosten | `1.234,50` or `1234.50` |
| currency | Währung | `EUR` |
| clicks | Klicks | `100` (empty if unknown) |
| impressions | Impressionen | `12345` (empty if unknown) |

```csv
Datum;Plattform;Kampagnen-ID;Kampagnenname;Kosten;Währung;Klicks;Impressionen
30.11.2026;meta;;Winter;1.234,50;EUR;100;12.345
```

**Excel and campaign IDs:** Excel can show a long ID as `1.23457E+10` and save it like that in a CSV. The digits are then lost, and different campaigns can get the same shortened ID. Upload the original export of the ad platform, or load it in Excel with **Data → From Text/CSV** and set the ID column to **Text**. If you enter IDs yourself, format the column as text first. Do not switch the column to a number format instead: Excel keeps only 15 digits of a number, longer IDs are changed. The preview warns about IDs in the form `1.23457E+10` and about placeholders, but it cannot recognise a single ID that was rounded to 15 digits. It only reports a rounded ID (`1234567890123450`) if the exact one (`1234567890123456`) comes with the same campaign name on the same day. Two campaigns can then have the same number, and the import takes the second one for a new name of the first. Check the list of renamed campaigns in the preview.

**Fill in the campaign ID:** only the number from the ad platform lets the import recognise a renamed campaign (see "Renamed campaigns").

With a German `Datum` header, `1.234` means one thousand two hundred thirty-four. With an English `date` header it means 1.234. A decimal comma is accepted in both.

## Step 4: Read the report

Open **Acquisition → Campaign costs** or add the widget to a dashboard. Users with View access can read the report.

| Column | Meaning |
| --- | --- |
| Cost | imported cost in the imported currency |
| Clicks | imported clicks (empty if unknown) |
| Visits, Conversions, Revenue | from Matomo's campaign reports (orders and order revenue for ecommerce websites, goals otherwise) |
| CPC | cost / clicks |
| CPA | cost / conversions |
| ROAS | revenue / cost (2 means two units of revenue per unit spent) |
| Cost / revenue (%) | cost as a percentage of revenue |

Rows without a counterpart stay visible as "Costs without a matching Matomo campaign" and "Matomo campaign without costs".

## Matching

- Without further plugins, costs are matched by campaign name (trimmed, case-insensitive). The value in `utm_campaign` or `mtm_campaign` must equal the campaign name in the ad account. Microsoft Advertising (Bing Ads) fills it with `{Campaign}` or UTM auto-tagging. For Google Ads, Google lists no placeholder for the campaign name, so set the name per campaign. Give campaigns distinct names.
- With Matomo's **Marketing Campaigns Reporting** plugin, also send the campaign ID in `mtm_cid` or `utm_id`: `mtm_cid={campaignid}` in Google Ads, `mtm_cid={CampaignId}` in Microsoft Advertising (Bing Ads), once at account level. Check with a test click that the ID reaches the landing page. Costs are then matched by ID, also for renamed campaigns.
- Note: Matomo's own Google Ads example puts `{campaignid}` into `mtm_campaign`. Matomo then shows the ID as the campaign name, and without Marketing Campaigns Reporting CampaignCosts finds no matching campaign.
- Tagging Google Ads campaigns for Matomo is explained step by step in [this guide (in German)](https://nam-tran.de/artikel/matomo-google-ads/#wie-machst-du-google-ads-kampagnen-in-matomo-sichtbar).

## Renamed campaigns

An import replaces the record with the same website, day, platform, campaign ID and campaign name. It never deletes other costs silently. If a campaign has a new name, the import replaces the old one only if this is certain:

- The platform is not `other`, and the campaign ID is the number from the ad platform. Spaces and a leading apostrophe do not matter. For LinkedIn, `urn:li:sponsoredCampaign:512345678` is accepted too.
- Exactly one other name is stored for this ID and day, and the import contains exactly one name for them, which is new.
- No rejected row of the same day and platform can belong to this campaign. A rejected row without a readable campaign number could belong to any campaign, and one without a readable day or platform to any day and platform.

The account scripts always send the number. After a rename, the next run therefore stores the days it sends under the name the ad platform reports then. The preview, the import result and the API response list the replaced records with their old name and cost.

If you want to store an additional record under the ID of a campaign, for example a fee, import both rows in one file. Alone, the fee looks like a new name of the campaign and replaces it.

Without Marketing Campaigns Reporting, costs are matched by name only. If all costs in the selected period have moved to the new name, visits recorded under the old `utm_campaign` value no longer match and appear as a campaign without costs (a change of upper and lower case only does not matter). Matching by ID avoids this for visits that carry the ID, as long as the ID belongs to one platform and one currency.

### Costs that may count twice

In all other cases the stored record stays and counts in addition to the new one. Costs that are visibly counted twice can be corrected, costs that disappear unnoticed cannot. The preview, the import result and the API response (`notices`) show the number of these records and up to five examples:

| Notice | Stored record that stays | Right if | Counted twice if |
| --- | --- | --- | --- |
| `sameId` | same campaign ID and day, other name or other spelling of the ID (`007` and `7`) | it is an additional record, for example a fee | it is an old name, or the same record in two spellings |
| `sameName` | same campaign name and day, no campaign number in one of the two records, or a long ID that Excel rounded to 15 digits | the campaigns belong to different accounts | you only added, removed or corrected the ID |
| `withoutId` | no campaign ID, other name than the new records without an ID | it is another campaign or account | you renamed a campaign |

So if you import without campaign IDs and rename a campaign, both names are stored afterwards. The same applies to placeholders such as `--`, `0` or `n.a.`, spreadsheet errors such as `#REF!`, IDs shortened by a spreadsheet (`1.23457E+10`), your own text as ID and platform `other`. If several names of one ID and day are stored, the campaign report adds them up, separately per currency. `repeated` counts rows of one import with the same day, platform, ID and name: only the last one is stored.

`sameId` and `sameName` also compare the rows of one import with each other: two spellings of one number, or a rounded ID next to the exact one. Two campaigns with the same name and two different numbers are not reported, because this is normal with several accounts.

To remove costs that count twice:

1. Note the platform and the affected days. Export these days **completely from all accounts** of this platform, with `other` from all ad networks. If you do not have the complete data, do not delete anything.
2. On the management page, choose exactly these days under **Imported date ranges** and delete them, or call `CampaignCosts.deleteCosts` with `dateFrom` and `dateTo`. This removes **all** campaigns of the platform on these days, no matter which account or script they came from.
3. Import the exports with the campaign ID column filled in. An account script only sends the last 30 completed days again: run it right after deleting, in every account.
4. Compare the total per day with the ad platform.

### Check your costs after using 5.0.6 or 6.0.6

These two versions could delete costs without telling you. The [FAQ](faq.md) describes in four steps how to check and repair them.

### Known limits

- **The stored costs change between preview and import.** The preview shows what the import would do at that moment. If an account script or another person stores costs before you click the import button, the import can replace an old name that the preview did not show. The import result always shows what really happened, so read it too.
- **Several ad networks under `other`.** If two networks use the same campaign ID, the campaign report adds them up in one row. The total cost is right, but CPA, ROAS and cost / revenue of the single campaigns are not. Give the IDs a prefix per network, for example `network1-42`. The report then matches these costs by campaign name.
- **A rename without a campaign ID is only reported once.** `withoutId` appears in the import that brings the new name. If you import the same file again, there is no message, although both names are still stored. So clean up after the first message, or compare the totals with the ad platform.

### Databases without `utf8mb4`

Such Matomo databases cannot store emoji. Rows with an emoji in the campaign ID are rejected, because different IDs would become equal. In campaign names, `�` is stored instead, and names that only differ in the emoji stay separate records. Versions before 6.0.7 stored such names under another key: with the campaign number the next import replaces them once, without it both stay and are reported as `sameName`.

### Correct days counted twice by versions before 6.0.6

Up to 6.0.5 the days sent again after a rename were stored under both names, and the report added both. You are affected if you renamed a campaign while an import kept sending its past days: with the account scripts, or with CSV files or API requests that contain the campaign ID. Version 6.0.6 corrected the days it received again. Since 6.0.7 an import only reports them as `sameId`, because it cannot tell an old name from an additional record.

**Without database access:** import the period since the rename again with campaign IDs and read the notices. To check a single day, call `CampaignCosts.getCosts` with `period=day`: a campaign ID that appears twice for the same platform is stored under two names.

**With database access** (for example phpMyAdmin): this query lists the candidates. It only reads. Replace `matomo_` if your Matomo uses another table prefix.

   ```sql
   SELECT idsite, `date`, platform, campaign_id,
          COUNT(*) AS names,
          IF(COUNT(DISTINCT currency) = 1, SUM(cost), NULL) AS total,
          IF(COUNT(DISTINCT currency) = 1, MIN(cost), NULL) AS lowest,
          IF(COUNT(DISTINCT currency) = 1, MAX(cost), NULL) AS highest,
          GROUP_CONCAT(DISTINCT currency) AS currencies,
          GROUP_CONCAT(campaign_name ORDER BY imported_at SEPARATOR ' | ') AS campaign_names
   FROM matomo_campaign_costs
   WHERE campaign_id <> ''
   GROUP BY idsite, `date`, platform, campaign_id
   HAVING COUNT(*) > 1
   ORDER BY idsite, `date`, platform, campaign_id;
   ```

   Similar values in `lowest` and `highest` point to a rename. Two names can also be correct, for example a campaign and its fee. Compare the total with the ad platform. If `currencies` lists more than one, the amounts are empty: compare the single records. The query does not list records without an ID.

Then correct the affected days as described under "Costs that may count twice". For Google Ads days that are older than 30 days, use a copy of the script after deleting: replace the line with `WHERE` by the following one with your dates, run the copy once and then delete it, because it contains the token:

   ```js
        "WHERE segments.date BETWEEN '2026-10-01' AND '2026-10-31'";
   ```

For Microsoft Advertising (Bing Ads) and other platforms, upload a CSV of these days.

## Troubleshooting

| Symptom | Cause and fix |
| --- | --- |
| Script stops: "Set MATOMO_URL (HTTPS installation directory), ID_SITE and TOKEN_AUTH." | One of the three values is missing or `MATOMO_URL` is not an HTTPS address. |
| Script stops: "CampaignCosts did not accept the complete batch (HTTP ...)" | Read the reason in the log: usually a wrong token, a user without Write access to `ID_SITE`, or a URL that does not point to the Matomo installation directory. Batches accepted before stay in Matomo; the next run replaces them. If Matomo rejected single rows, it has stored the other rows of the batch. The error then says how many, and the log also shows replaced names and records that may count twice. |
| Script stops: "Campaign ID ... is not exact." | The ad platform returned an ID above 9007199254740991 as a number, and JavaScript rounds such numbers. Nothing was sent, because the costs could end up under another campaign. Upload a CSV with the original IDs and report this as a [GitHub issue](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues). |
| Script stops although it ran before, the log shows "Unable to authenticate with the provided token. It is either invalid or expired." | The token has expired (by default after 180 days) or was deleted. Create a new token for the import user and replace `TOKEN_AUTH`. |
| Script stops, the log says "the response is no answer of the plugin" | A login page, a redirect, an HTTP password or an IP allowlist sits in front of Matomo, or `MATOMO_URL` is wrong. Allow POST requests to `index.php` from the internet. The script does not log the page itself, because it could contain the token. |
| Microsoft script stops: "Stopped at a script limit" | The account has more campaigns than one run can read. This run sent nothing to Matomo. Split the account or use the CSV upload. |
| ROAS and cost / revenue are empty | Cost currency differs from the website currency (the report shows a note), or no Matomo campaign matches the costs. If a matching campaign has no revenue, ROAS is 0 and only cost / revenue stays empty. |
| Campaign appears twice (with and without costs) | Names differ between the ad platform and `utm_campaign`. Align the names or use campaign IDs (see Matching). |
| Campaign appears as a number without costs | The ad URL puts the campaign ID into the name (`mtm_campaign={campaignid}`). Put the campaign name there, or use Marketing Campaigns Reporting with `mtm_cid` (see Matching). |
| Campaign "(UTM parameter discarded)" without costs | Your Matomo discards campaign parameters of visits without consent (hybrid tracking with the CNIL exemption). These visits count without a campaign name. ROAS and CPA per campaign then only cover visits with consent. |
| Row "Others" without costs | By default Matomo stores at most 1,000 campaigns per period, the rest goes into this summary row. It cannot be matched. |
| The preview, the import result or the script log reports stored rows that may count twice, or costs are too high after a rename | See "Costs that may count twice". |
| Costs are shifted by one day | The ad account and the Matomo website use different time zones. Use the same time zone in both. |
| Numbers for today are missing | The scripts only send completed days. |

## HTTP API

POST to `index.php?module=API&method=CampaignCosts.importCosts&format=json` with the form fields `idSite`, `token_auth` and `rows` (JSON array, up to 10,000 objects). Requests with `token_auth` or `rows` in the URL are refused, so the token does not end up in access logs. `warningCount` and `warnings` in the response list stored rows whose campaign ID does not identify a campaign. `notices` contains `renamed`, `sameId`, `sameName`, `withoutId` and `repeated`, each with `count` and up to five `examples` (see "Renamed campaigns"). An example has `date`, `platform`, `campaignId`, `campaignName`, `cost` and `currency` of the stored record and the same with the prefix `new` for the row of the request.

```json
[{"date":"2026-11-30","platform":"google_ads","campaignId":"007","campaignName":"Winter","cost":40.50,"currency":"EUR","clicks":25,"impressions":1000}]
```

| API method | Parameters | Access |
| --- | --- | --- |
| `CampaignCosts.importCosts` | `idSite`, `rows`, token in POST body | Write |
| `CampaignCosts.getCosts` | `idSite, period, date`, optional `platform` | View |
| `CampaignCosts.getCampaignReport` | `idSite, period, date` | View |
| `CampaignCosts.deleteCosts` | `idSite, platform, dateFrom, dateTo`, token in POST body | Write |

## Privacy

The plugin stores only campaign totals per day. It sets no cookies, collects no visitor identifiers and makes no outbound connections.

A German guide is available in [`docs/anleitung-de.md`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/docs/anleitung-de.md).
