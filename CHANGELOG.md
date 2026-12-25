# Changelog

## 5.0.7 (beta)

- **Fixed: an import could delete costs of other campaigns without telling you.** Version 5.0.6 replaced everything stored under the same campaign ID and day. Affected: only 5.0.6 and 6.0.6, if you imported several files or requests for the same day and platform and
  - the ID column contained something that several campaigns can share, such as `n.a.`, `k.A.`, `-1`, `tbd` or `#REF!`, or
  - you had stored an additional record under a real campaign ID, for example a fee, and a later file or the account script contained this ID without it.
- **Did you use 5.0.6 or 6.0.6?** The update does not bring deleted costs back. Check them once:
  1. Export every day that you imported with 5.0.6 or 6.0.6 again. Use the original exports of **all** ad accounts and keep these files.
  2. Compare the totals per day, platform and currency with Matomo. The API method `CampaignCosts.getCosts` with `period=day` lists the stored records.
  3. If costs are missing, put **all names of one campaign number into one file**, for example the campaign and its fee, and import it. In two files, the second name replaces the first one again.
  4. Compare the totals again. If they are too high, see "Costs that may count twice" in the documentation.
- Campaigns with the same name in different accounts need their real campaign IDs or different names. Otherwise the later file replaces the earlier one.
- **Changed: an import replaces an old name only after an unmistakable rename, and always reports it.** This needs the numeric campaign ID of a named platform, exactly one other name stored for this ID and day, and one new name in the import. In all other cases both records stay and count: with an empty ID, a placeholder, your own text as ID, platform `other` or several names under one ID. Costs that are visibly counted twice can be corrected, costs that disappear unnoticed cannot.
- What this means for you: if you import **without campaign IDs** and rename a campaign, both names are stored afterwards. Days that versions before 5.0.6 stored under two names are no longer corrected by the next import, only reported. The documentation describes the safe way to clean up under "Costs that may count twice".
- New: the CSV preview, the import result and the API response (`notices`) show how many stored records are replaced after a rename or stay and may count twice, with examples. They also report rows that repeat another row of the same import, one campaign number in two spellings (`007` and `7`), and a long ID that Excel rounded to 15 digits next to the exact one. The account scripts write the numbers to their log.
- New: the preview and the API point out campaign IDs that are not numbers, except for platform `other`. Numbers with spaces or a leading apostrophe from a spreadsheet are stored as the plain number. IDs of platform `other` can be your own text, there only spaces at the start and end are removed.
- New: you can choose the days to delete on the management page. Before, the button always removed the whole range. A warning explains that deleting removes the costs of all accounts of the platform.
- Fixed for Matomo databases without `utf8mb4`: two campaigns whose names differ only in an emoji overwrote each other. They are now stored separately. Rows with an emoji in the campaign ID are rejected before anything is written, because different IDs would become equal.
- Fixed: the campaign report combined different campaigns in one row if their records had the same placeholder (`--`, `0`, `n/a`) or the same ID shortened by a spreadsheet (`1.23457E+10`) instead of a campaign ID. The total cost was right, but cost, CPA, ROAS and cost / revenue of the single campaigns were not. The report now treats these records like records without an ID and matches them by campaign name. All earlier versions are affected if you imported such values. The stored data is correct: update the plugin, no new import is needed.
- Account scripts: the log no longer contains the raw response of a failed request, because an error page of a server or proxy can repeat the request with the token. It shows the HTTP status and the reason instead. Spaces and invisible characters in a pasted token are removed. If Matomo rejects single rows, the error now says how many other rows are already stored, and the log shows what was replaced. A campaign ID that JavaScript has rounded (above 9007199254740991) stops the script before anything is sent. Older copies of the scripts keep working, replace them for these changes.
- Faster: with Marketing Campaigns Reporting and costs without a campaign ID, the report requested the campaign names of every tracked ID one by one. It now does this only if one of these names was tracked together with an ID.
- Documentation: ROAS is 0, not empty, if a matching campaign has no revenue. New sections: how to check costs after using 5.0.6 or 6.0.6, and known limits.

## 5.0.6 (beta)

- Fixed: costs of a renamed campaign were counted twice. The campaign name was part of a record's identity, so days sent again after a rename were stored under the old and the new name, and the report added both. This could make cost, clicks, CPA and cost / revenue too high and ROAS too low.
- Affected: all earlier versions, if a campaign was renamed while an import kept sending its past days with the campaign ID (the Google Ads and Microsoft Advertising scripts send the previous 30 days on every run). Campaigns that kept their name are not affected.
- Now a record with a campaign ID replaces all records of the same website, day, platform and ID, whatever their name. **Changed behaviour:** one campaign ID and day must not be split across several files or requests. If you import several names for one ID and day on purpose (for example per ad group or with an extra row for fees), send them all in one file or request. A later import with only some of them removes the others. The CSV upload page says so too. Imports with rejected rows remove no old names.
- Not changed: platform `other` and records without a usable campaign ID still keep every name, so a renamed campaign can still appear twice there. The same applies to IDs containing `�` and to one name containing `�` sent twice for the same ID and day (databases without `utf8mb4`).
- Placeholders (`--`, `0`, `n/a`) and IDs that a spreadsheet shortened (`1.23457E+10`) are not treated as campaign IDs when replacing, because several campaigns can share them. The CSV preview explains this, and the API returns `warningCount` and `warnings`.
- After the update, the next run of the account script that ends without an error corrects every campaign and day it sends. Older days stay doubled until you import them again. See "Renamed campaigns" in the documentation. The update deletes nothing and does not change the database table or the scripts.
- Documentation: corrected the statement that matching by ID survives renames, installation through the Marketplace, link to a guide on tagging campaigns.

## 5.0.5 (beta)

- Plugin homepage now points to https://nam-tran.de/matomo-experte/. No code changes.

## 5.0.4 (beta)

- Plugin homepage now points to the German guide on nam-tran.de. No code changes.

## 5.0.3 (beta)

- Added a contact e-mail address to the plugin metadata.

## 5.0.2 (beta)

- Microsoft script no longer sends before all campaigns are read. If a run stops at a script limit, nothing is sent to Matomo.
- Google Ads script also reads all rows before it sends the first batch.
- Documentation corrections: Matomo Cloud, download per Matomo version, upload as Super User, German menu names, token expiry, preview already sends costs, 30-day correction window, matching with `mtm_cid`, more troubleshooting entries.

## 5.0.1 (beta)

- Step-by-step documentation, FAQ and German guide in docs/. Homepage points to the repository. No code changes.

## 5.0.0 / 6.0.0 (beta)

- First public beta, same code as 0.1.0. 5.0.0 is for Matomo 5, 6.0.0 for Matomo 6.
- Account scripts not yet tested in live ad accounts.

## 0.1.0

- Import daily campaign costs through Matomo’s API or a validated CSV preview.
- Update existing records on repeat imports and delete costs by platform and date range.
- Compare costs with campaign visits, conversions and revenue in Acquisition and in a dashboard widget.
- Send campaign totals with Google Ads and Microsoft Advertising (Bing Ads) account scripts.
- Match costs by campaign ID when Marketing Campaigns Reporting is active, otherwise by campaign name.
- Provide English and German interfaces.
