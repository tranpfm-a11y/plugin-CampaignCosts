# FAQ

**Does it work with Matomo Cloud?**
CampaignCosts is made for Matomo On-Premise 5.x and 6.x. It has not been tested in Matomo Cloud. According to Matomo, most plugins are preinstalled in Matomo Cloud, and in a few cases Matomo support can add more. Matomo describes uploading plugin ZIP files for On-Premise only.

**What happens when I import the same day again?**
A record with the same website, day, platform, campaign ID and campaign name replaces the previous record, including its currency and source. A campaign or day that is missing from the import keeps its previous values. An import removes another stored cost in one case only, and always tells you: after a rename. This needs the numeric campaign ID of a named platform, exactly one other name stored for this ID and day, and one new name in the import. In all other cases both records stay and count: with an empty ID, a placeholder such as `--` or `n.a.`, your own text as ID, platform `other`, several names under one ID, or a rejected row of the same day and platform that may belong to the campaign. Costs that are visibly counted twice can be corrected, costs that disappear unnoticed cannot. The preview, the import result and the API response show the number of stored records that may count twice, with examples.

**I import without campaign IDs and renamed a campaign. What now?**
Both names are stored and both count, because without an ID nothing tells a rename from a second campaign. The preview and the import result point this out. To clean up safely, first export the affected days completely from all accounts of this platform. Then delete exactly these days on the management page and import the exports. If you fill in the campaign ID column from then on, the next rename is replaced automatically.

**I used an older version and renamed a campaign. What now?**
Versions before 6.0.6 counted the days sent again after a rename twice. Since 6.0.7 an import no longer corrects such days on its own, because two names under one ID can also be intended, for example a fee. It reports them instead. The documentation describes how to find and correct them under "Renamed campaigns".

**I used version 5.0.6 or 6.0.6. Are costs missing?**
These two versions could delete costs without telling you, if you imported several files or requests for the same day and platform. This affects campaigns that shared a placeholder such as `n.a.` instead of an ID, and additional records under a campaign ID, for example a fee. The update does not bring deleted costs back. Check them once:

1. Export every day that you imported with 5.0.6 or 6.0.6 again. Use the original exports of **all** ad accounts and keep these files.
2. Compare the totals per day, platform and currency with Matomo. The API method `CampaignCosts.getCosts` with `period=day` lists the stored records.
3. If costs are missing, put **all names of one campaign number into one file**, for example the campaign and its fee, and import it. In two files, the second name replaces the first one again.
4. Compare the totals again. If they are too high, see "Costs that may count twice" in the [documentation](index.md#costs-that-may-count-twice).

**How does matching work?**
Tag visits with `utm_campaign` or `mtm_campaign`; the value must equal the campaign name in the ad account. The core report matches trimmed names case-insensitively. With Marketing Campaigns Reporting, also send the campaign ID in `utm_id` or `mtm_cid` (`mtm_cid={campaignid}` in Google Ads, `mtm_cid={CampaignId}` in Microsoft Advertising (Bing Ads)) and check with a test click that it reaches the landing page. Costs are then matched by campaign ID. Do not put `{campaignid}` into `mtm_campaign` as Matomo's own Google Ads example does: Matomo then shows the ID as the campaign name, and without Marketing Campaigns Reporting no costs match. Keep campaign IDs as strings. Ambiguous and unmatched entries remain visible.

**Which conversions count?**
For an ecommerce website the report uses orders and order revenue, otherwise goal conversions and goal revenue, both from Matomo's campaign archives.

**Why are some cells empty?**
Missing counterparts, unknown clicks and zero denominators leave the metric empty. Costs stay in the imported currency and revenue in the website currency. ROAS and cost / revenue need matching currencies.

**Is personal data transferred?**
No. The scripts send daily campaign totals only (date, campaign ID and name, cost, currency, clicks, impressions). The plugin sets no cookies and makes no outbound requests.

**Who can see the token?**
Everyone with access to scripts in the ad account. Therefore use a dedicated Matomo user with Write access to one website only.

**What happens when the token expires?**
Matomo rejects it, the script stops and the log shows Matomo's error message: "Unable to authenticate with the provided token. It is either invalid or expired." By default Matomo sets new tokens to expire after 180 days and sends a reminder 30 days before. Create a new token for the import user and replace `TOKEN_AUTH` in the script.

**Is this an official Google, Microsoft or Matomo product?**
No. It is an independent open-source plugin (GPL v3+).
