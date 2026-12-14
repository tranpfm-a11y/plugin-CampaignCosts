# Changelog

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
