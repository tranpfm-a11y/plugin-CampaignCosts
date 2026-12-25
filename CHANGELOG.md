# Changelog

## 6.0.7 (beta)

- **Fixed: costs of other campaigns could be deleted.** Values such as `n.a.`, `k.A.`, `-1`, `tbd` or a spreadsheet error such as `#REF!` in the ID column were taken for a real campaign ID. A second file or request for the same day and platform with the same value then removed the other campaigns stored under it. They are now recognised as placeholders, like `--`, `0` and `n/a` before, in any spelling of upper and lower case and with spaces around them. Only the whole cell counts: `NA-Winter` is still a real ID.
- Affected: only versions 5.0.6 and 6.0.6, if you imported several files or requests for the same day and platform with such a value. The account scripts are not affected. Compare the costs with the ad platform and import all files of these days again if something is missing.
- A placeholder now counts as an empty ID. If you replace it with an empty cell and import the file again, the new records replace the old ones instead of being added to them (not for platform `other`). If you enter real IDs instead, delete the days first as before.
- Fixed: the campaign report combined different campaigns in one row if their records had the same placeholder (`--`, `0`, `n/a`) or the same ID shortened by a spreadsheet (`1.23457E+10`) instead of a campaign ID. The total cost was right, but cost, CPA, ROAS and cost / revenue of the single campaigns were not. The report now treats these records like records without an ID and matches them by campaign name.
- Affected by this report error: all earlier versions, if you imported such values by CSV or API. The account scripts always send the real ID. The stored data is correct: update the plugin, no new import is needed.
- Fixed: an import with rejected rows keeps old names on purpose, but did not tell you that a campaign renamed in the meantime then counts twice. The CSV page now shows how many records are affected, and the API returns `keptNames`. Import the complete corrected file again to remove them.
- Fixed in both account scripts: spaces around a pasted token are removed. Matomo refused such a token, and if a server or proxy repeats the request in its error page, the token could end up in the script log. Scripts that already import data are not affected and do not have to be replaced.
- Faster: with Marketing Campaigns Reporting and costs without a campaign ID, the report requested the campaign names of every tracked ID one by one. It now does this only if one of these names was tracked together with an ID.
- Documentation: ROAS is 0, not empty, if a matching campaign has no revenue.

## 6.0.6 (beta)

- Fixed: costs of a renamed campaign were counted twice. The campaign name was part of a record's identity, so days sent again after a rename were stored under the old and the new name, and the report added both. This could make cost, clicks, CPA and cost / revenue too high and ROAS too low.
- Affected: all earlier versions, if a campaign was renamed while an import kept sending its past days with the campaign ID (the Google Ads and Microsoft Advertising scripts send the previous 30 days on every run). Campaigns that kept their name are not affected.
- Now a record with a campaign ID replaces all records of the same website, day, platform and ID, whatever their name. **Changed behaviour:** one campaign ID and day must not be split across several files or requests. If you import several names for one ID and day on purpose (for example per ad group or with an extra row for fees), send them all in one file or request. A later import with only some of them removes the others. The CSV upload page says so too. Imports with rejected rows remove no old names.
- Not changed: platform `other` and records without a usable campaign ID still keep every name, so a renamed campaign can still appear twice there. The same applies to IDs containing `�` and to one name containing `�` sent twice for the same ID and day (databases without `utf8mb4`).
- Placeholders (`--`, `0`, `n/a`) and IDs that a spreadsheet shortened (`1.23457E+10`) are not treated as campaign IDs when replacing, because several campaigns can share them. The CSV preview explains this, and the API returns `warningCount` and `warnings`.
- After the update, the next run of the account script that ends without an error corrects every campaign and day it sends. Older days stay doubled until you import them again. See "Renamed campaigns" in the documentation. The update deletes nothing and does not change the database table or the scripts.
- Documentation: corrected the statement that matching by ID survives renames, installation through the Marketplace, link to a guide on tagging campaigns.

## 6.0.5 (beta)

- Plugin homepage now points to https://nam-tran.de/matomo-experte/. No code changes.

## 6.0.4 (beta)

- Plugin homepage now points to the German guide on nam-tran.de. No code changes.

## 6.0.3 (beta)

- Added a contact e-mail address to the plugin metadata.

## 6.0.2 (beta)

- Microsoft script no longer sends before all campaigns are read. If a run stops at a script limit, nothing is sent to Matomo.
- Google Ads script also reads all rows before it sends the first batch.
- Documentation corrections: Matomo Cloud, download per Matomo version, upload as Super User, German menu names, token expiry, preview already sends costs, 30-day correction window, matching with `mtm_cid`, more troubleshooting entries.

## 6.0.1 (beta)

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
