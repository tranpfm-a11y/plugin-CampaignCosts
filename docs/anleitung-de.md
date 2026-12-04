# CampaignCosts: Anleitung auf Deutsch

> **Beta.** In Docker auf Matomo 5.14 und 6.0 getestet (26 End-to-End-Prüfungen, PHPUnit). Die Skripte für Google Ads und Microsoft Advertising (Bing Ads) sind bisher nur gegen nachgebildete Plattform-Schnittstellen getestet. Probleme bitte als [GitHub-Issue](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues) melden.

CampaignCosts holt Werbekosten in Matomo. Du siehst Kosten, Klicks, CPC, CPA, ROAS und Kosten-Umsatz-Relation neben den Besuchen, Conversions und Umsätzen, die Matomo je Kampagne misst.

## Voraussetzungen

- Matomo On-Premise 5.x oder 6.x mit PHP 8.1 oder neuer. In der Matomo Cloud lassen sich keine eigenen Plugins hochladen.
- Für die Kontoskripte: Matomo muss per HTTPS aus dem Internet erreichbar sein, denn Google und Microsoft senden von ihren Servern.
- Kampagnen-Tracking: Die Ziel-URLs deiner Anzeigen tragen `utm_campaign` oder `mtm_campaign` (optional `utm_id` oder `mtm_cid`, siehe "Zuordnung").

## Schritt 1: Plugin installieren

1. In Matomo unter **Administration → Plattform → Marketplace** CampaignCosts installieren oder die ZIP unter **Administration → Plugins** hochladen (dafür muss in `config/config.ini.php` im Abschnitt `[General]` `enable_plugin_upload = 1` stehen).
2. **CampaignCosts** aktivieren. Das Plugin legt eine Datenbanktabelle an und baut keine Verbindungen nach außen auf.

## Schritt 2: Nutzer und Token für den Import

1. Einen eigenen Matomo-Nutzer anlegen (zum Beispiel `kosten-import`), nur mit **Schreibrecht** für die eine Website, die die Kosten bekommen soll.
2. Als dieser Nutzer unter **Administration → Persönlich → Sicherheit** ein Token erstellen.
3. Das Token nur im Kontoskript verwenden. Alle, die im Werbekonto Skripte sehen dürfen, können es lesen. Deshalb hat der Nutzer nur Zugriff auf diese eine Website.

## Schritt 3a: Kosten aus Google Ads senden

1. In Google Ads die Seite **Skripte** des Kontos öffnen (Tools → Bulk-Aktionen → Skripte; die Menünamen weichen je nach Oberfläche leicht ab) und ein neues Skript anlegen.
2. Den Inhalt von [`scripts/google-ads-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/google-ads-script.js) einfügen.
3. Oben drei Werte setzen: `MATOMO_URL` (Matomo-Verzeichnis, HTTPS), `ID_SITE` (Website-ID in Matomo), `TOKEN_AUTH` (Token aus Schritt 2).
4. Autorisieren und zuerst **Vorschau** klicken. Das Log zeigt, wie viele Datensätze gesendet und von Matomo eingefügt, ersetzt oder abgelehnt wurden.
5. Passt die Vorschau, das Skript **täglich** planen. Jeder Lauf sendet die Tagessummen der letzten 30 abgeschlossenen Tage, spätere Korrekturen der Plattform werden so übernommen.

Das Skript liest alle Kampagnentypen und sendet nur Kampagnensummen je Tag: Datum, Kampagnen-ID und -Name, Kosten, Währung, Klicks, Impressionen. Keine Personendaten. Das Token steht nur im Inhalt der Anfrage, nie in der URL, und ist im Log geschwärzt.

## Schritt 3b: Kosten aus Microsoft Advertising (Bing Ads) senden

Wie bei Google Ads, mit [`scripts/microsoft-advertising-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/microsoft-advertising-script.js) unter **Tools → Skripte** im Microsoft-Advertising-Konto. Es liest Such-, Shopping- und Performance-Max-Kampagnen. Stößt ein Lauf an die Skriptgrenzen der Plattform, bricht es ab, statt unvollständig zu importieren.

## Schritt 3c: CSV hochladen (Meta, LinkedIn, TikTok oder andere)

1. Für die Website **Administration → Websites → Kampagnenkosten** (englische Oberfläche: Measurables → Campaign costs) öffnen.
2. Eine UTF-8-CSV bis 5 MiB wählen. Zuerst kommt eine Vorschau mit jeder angenommenen und abgelehnten Zeile samt Grund, danach importierst du die gültigen Zeilen.
3. Auf derselben Seite stehen die importierten Zeiträume, die du dort auch löschen kannst.

Alle acht Spalten sind Pflicht, deutsche oder englische Kopfzeile, Trennzeichen Komma, Semikolon oder Tab:

```csv
Datum;Plattform;Kampagnen-ID;Kampagnenname;Kosten;Währung;Klicks;Impressionen
30.11.2026;meta;;Winter;1.234,50;EUR;100;12.345
```

Erlaubte Plattformen: `google_ads`, `microsoft_ads`, `meta`, `linkedin`, `tiktok`, `other`. Klicks und Impressionen dürfen leer sein. Mit deutscher Kopfzeile (`Datum`) bedeutet `1.234` eintausendzweihundertvierunddreißig.

## Schritt 4: Bericht lesen

Unter **Akquisition → Kampagnenkosten** oder als Widget im Dashboard. Lesen dürfen alle mit Leserecht.

| Spalte | Bedeutung |
| --- | --- |
| Kosten | importierte Kosten in der importierten Währung |
| Besuche, Conversions, Umsatz | aus Matomos Kampagnenberichten (bei E-Commerce Bestellungen und Bestellumsatz, sonst Ziele) |
| CPC | Kosten / Klicks |
| CPA | Kosten / Conversions |
| ROAS | Umsatz / Kosten (2 heißt: zwei Euro Umsatz je Euro Kosten) |
| KUR (%) | Kosten-Umsatz-Relation: Kosten in Prozent vom Umsatz |

Einträge ohne Gegenstück bleiben sichtbar: "Kosten ohne passende Matomo-Kampagne" und "Matomo-Kampagne ohne Kosten".

## Zuordnung

- Ohne weitere Plugins ordnet CampaignCosts nach Kampagnennamen zu (ohne Leerzeichen am Rand, Groß- und Kleinschreibung egal). Gib Kampagnen eindeutige Namen.
- Mit Matomos Plugin **Marketing Campaigns Reporting** zusätzlich `utm_id` oder `mtm_cid` mit der Kampagnen-ID der Plattform in die Ziel-URLs setzen. Dann klappt die Zuordnung über die ID, auch nach einer Umbenennung.

## Wenn etwas nicht passt

| Meldung oder Bild | Ursache und Lösung |
| --- | --- |
| Skript bricht ab: "Set MATOMO_URL (HTTPS installation directory), ID_SITE and TOKEN_AUTH." | Ein Wert fehlt oder `MATOMO_URL` ist keine HTTPS-Adresse. |
| Skript bricht ab: "CampaignCosts did not accept the complete batch (HTTP ...)" | Antwort im Log lesen: meist falsches Token, Nutzer ohne Schreibrecht für `ID_SITE` oder URL zeigt nicht auf das Matomo-Verzeichnis. |
| Microsoft-Skript: "Stopped at a script limit" | Zu viele Kampagnen für einen Lauf. Es wurde nichts teilweise importiert; Konto aufteilen oder CSV nutzen. |
| ROAS und KUR leer | Kostenwährung weicht von der Website-Währung ab (der Bericht zeigt einen Hinweis) oder es gibt keinen Umsatz. |
| Kampagne erscheint doppelt (mit und ohne Kosten) | Namen in Werbekonto und `utm_campaign` weichen ab. Namen angleichen oder IDs nutzen. |
| Heute fehlt | Die Skripte senden nur abgeschlossene Tage. |

Fragen und Fehler: [GitHub-Issues](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues). Entwickelt von [Nam Tran](https://nam-tran.de/).
