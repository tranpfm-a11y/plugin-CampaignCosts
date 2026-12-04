# CampaignCosts: Anleitung auf Deutsch

> **Beta.** In Docker auf Matomo 5.14 und 6.0 getestet (26 End-to-End-Prüfungen, PHPUnit). Die Skripte für Google Ads und Microsoft Advertising (Bing Ads) sind bisher nur gegen nachgebildete Plattform-Schnittstellen getestet. Probleme bitte als [GitHub-Issue](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues) melden.

CampaignCosts holt Werbekosten in Matomo. Du siehst Kosten, Klicks, CPC, CPA, ROAS und Kosten-Umsatz-Relation neben den Besuchen, Conversions und Umsätzen, die Matomo je Kampagne misst.

## Voraussetzungen

- Matomo On-Premise 5.x oder 6.x mit PHP 8.1 oder neuer. Matomo Cloud: Dort sind laut Matomo die meisten Plugins vorinstalliert, in einigen Fällen kann der Matomo-Support weitere ergänzen. Das Hochladen einer Plugin-ZIP beschreibt Matomo nur für On-Premise. Getestet ist CampaignCosts nur mit Matomo On-Premise, nicht mit Matomo für WordPress.
- Für die Installation brauchst du die Rolle Hauptadministrator (Super User).
- Für die Kontoskripte: Matomo muss per HTTPS aus dem Internet erreichbar sein, denn Google und Microsoft senden von ihren Servern. Vor `index.php` darf deshalb keine Anmeldeseite, kein HTTP-Passwort und keine IP-Sperre liegen.
- Kampagnen-Tracking: Die Ziel-URLs deiner Anzeigen tragen `utm_campaign` oder `mtm_campaign` (optional `utm_id` oder `mtm_cid`, siehe "Zuordnung").
- Für ROAS und KUR müssen Werbekonto und Matomo-Website dieselbe Währung haben, für passende Tageswerte dieselbe Zeitzone.

## Schritt 1: Plugin installieren

1. Lade die Version für dein Matomo von GitHub herunter: Matomo 6 braucht einen Tag, der mit `6.` beginnt (zum Beispiel `6.0.2`), Matomo 5 einen Tag, der mit `5.` beginnt (zum Beispiel `5.0.2`). Nimm die ZIP des neuesten passenden Tags unter [Tags](https://github.com/tranpfm-a11y/plugin-CampaignCosts/tags) oder **Code → Download ZIP** im Zweig `6.x-dev` oder `5.x-dev`. Sobald Matomo CampaignCosts im Marketplace freigeschaltet hat, kannst du es auch unter **Administration → Plattform → Marketplace** installieren.
2. Öffne als Hauptadministrator (Super User) **Administration → Plugins → Plugins verwalten** und klicke in der Einleitung auf **ein Plugin im .zip-Format hochladen**. Wähle die ZIP, bestätige dein Passwort und klicke auf **ZIP-Datei hochladen**. Das Hochladen klappt nur, wenn in `config/config.ini.php` im Abschnitt `[General]` `enable_plugin_upload = 1` steht. Laut Matomo kann dann jeder, der Hauptadministrator-Zugang erlangt, über ein Plugin eigenen PHP-Code ausführen. Stell den Wert nach der Installation wieder auf `0`. Installierst du von Hand, entpacke die ZIP und kopiere den Ordner nach `plugins/CampaignCosts` (der Ordner muss `CampaignCosts` heißen).
3. Aktiviere **CampaignCosts**. Das Plugin legt eine Datenbanktabelle an und baut keine Verbindungen nach außen auf.

## Schritt 2: Nutzer und Token für den Import

1. Lade unter **Administration → System → Benutzer** mit **Einen neuen Benutzer einladen** einen eigenen Matomo-Nutzer ein (zum Beispiel `kosten-import`). Matomo verschickt die Einladung per E-Mail, sie gilt standardmäßig 7 Tage. Nimm ein Postfach, das du lesen kannst. Gib dem Nutzer für die eine Website, die die Kosten bekommen soll, die Rolle **Schreiben** und sonst keinen Zugriff.
2. Nimm die Einladung an, setze ein Passwort und melde dich als dieser Nutzer an. Öffne **Administration → Persönlich → Sicherheit**, klicke auf **Neuen Token generieren** und bestätige dein Passwort.
3. Lass **Nur sichere Anfragen zulassen** aktiviert, denn die Skripte senden das Token im Inhalt der Anfrage. In Matomo 6 setzt du **Token access level** auf **Schreiben** (das Feld heißt in Matomo 6.0.0 auch in der deutschen Oberfläche englisch, die Auswahl ist übersetzt).
4. Matomo setzt standardmäßig ein Ablaufdatum in 180 Tagen und erinnert 30 Tage vorher per E-Mail. Danach lehnt Matomo das Token ab und der Import stoppt. Notiere das Datum und tausche das Token rechtzeitig im Skript aus.
5. Kopiere das Token sofort, Matomo zeigt es nur einmal. Verwende es nur im Kontoskript. Alle, die im Werbekonto Skripte sehen dürfen, können es lesen. Mit der Rolle Schreiben könnte es auf dieser Website auch Ziele anlegen oder löschen. Deshalb hat der Nutzer nur Zugriff auf diese eine Website.

## Schritt 3a: Kosten aus Google Ads senden

1. Öffne in Google Ads **Tools → Bulk-Aktionen → Skripts** oder gib in der Google-Ads-Suche "Scripts" ein, und lege ein neues Skript an. Die Menünamen weichen je nach Oberfläche leicht ab.
2. Füge den Inhalt von [`scripts/google-ads-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/google-ads-script.js) ein.
3. Setze oben drei Werte: `MATOMO_URL` (Matomo-Verzeichnis, HTTPS), `ID_SITE` (Website-ID in Matomo), `TOKEN_AUTH` (Token aus Schritt 2).
4. Klicke auf **Autorisieren** und wähle im Einwilligungsfenster von Google alle Kästchen aus, sonst bricht das Skript laut Google mit Fehlern ab. Klicke dann auf **Vorschau**. Schon die Vorschau überträgt die Kosten an Matomo: Google hält in der Vorschau nur Änderungen am Werbekonto zurück, und das Skript prüft den Vorschaumodus nicht. Ein späterer Lauf ersetzt dieselben Tage. Im Log steht, wie viele Datensätze Matomo neu angelegt oder ersetzt hat. Weist Matomo Datensätze ab, bricht das Skript ab und das Log nennt den Grund.
5. Passt die Vorschau, plane das Skript **täglich**. Jeder Lauf sendet die Tagessummen der letzten 30 abgeschlossenen Tage. Ändert die Plattform Werte innerhalb dieser 30 Tage, übernimmt sie der nächste Lauf.

Das Skript liest alle Kampagnentypen und sendet nur Kampagnensummen je Tag: Datum, Kampagnen-ID und -Name, Kosten, Währung, Klicks, Impressionen. Keine Personendaten. Das Token steht nur im Inhalt der Anfrage, nie in der URL, und ist im Log geschwärzt.

Das Skript liest zuerst alle Zeilen und sendet sie erst danach in Paketen zu je 250 Zeilen an Matomo. Scheitert das Lesen, wird nichts gesendet. Scheitert ein späteres Paket, bleiben die vorher gesendeten Pakete in Matomo. Bis zum nächsten vollständigen Lauf können einzelne Tage dann unvollständig sein. Jeder Lauf sendet die letzten 30 abgeschlossenen Tage erneut und ersetzt die schon gespeicherten Datensätze. Behebe die Ursache aus dem Log und starte das Skript noch einmal.

## Schritt 3b: Kosten aus Microsoft Advertising (Bing Ads) senden

Wie bei Google Ads, mit [`scripts/microsoft-advertising-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/microsoft-advertising-script.js) unter **Tools → Skripte** im Microsoft-Advertising-Konto. Es liest Such-, Shopping- und Performance-Max-Kampagnen. Auch hier überträgt schon die Vorschau die Kosten an Matomo.

Das Skript liest zuerst alle 30 Tage aller Kampagnen und prüft für jeden Tag, ob es so viele Kampagnen gelesen hat, wie Microsoft meldet. Erst danach sendet es. Stößt ein Lauf beim Lesen an eine Skriptgrenze der Plattform, bricht das Skript mit einer Fehlermeldung ab und sendet nichts. Scheitert beim Senden ein späteres Paket, bleiben die vorher gesendeten Pakete in Matomo, und der nächste Lauf ersetzt sie wie bei Google Ads.

## Schritt 3c: CSV hochladen (Meta, LinkedIn, TikTok oder andere)

1. Öffne für die Website **Administration → Webseiten → Kampagnenkosten**. Hast du keine Admin-Rolle, heißt der Bereich **Messgrößen**.
2. Wähle eine UTF-8-CSV bis 5 MiB. Zuerst kommt eine Vorschau mit jeder angenommenen und abgelehnten Zeile samt Grund, danach importierst du die gültigen Zeilen.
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

- Ohne weitere Plugins ordnet CampaignCosts nach Kampagnennamen zu (ohne Leerzeichen am Rand, Groß- und Kleinschreibung egal). Der Wert in `utm_campaign` oder `mtm_campaign` muss dem Kampagnennamen im Werbekonto entsprechen. In Microsoft Advertising (Bing Ads) liefern `{Campaign}` oder das UTM-Auto-Tagging den Namen. Für Google Ads nennt Google keinen Platzhalter für den Kampagnennamen, dort trägst du den Namen je Kampagne ein. Gib Kampagnen eindeutige Namen.
- Mit Matomos Plugin **Marketing Campaigns Reporting** gibst du zusätzlich die Kampagnen-ID in `mtm_cid` oder `utm_id` mit: in Google Ads `mtm_cid={campaignid}`, in Microsoft Advertising (Bing Ads) `mtm_cid={CampaignId}`, einmal auf Kontoebene. Prüfe danach mit einem Testklick, ob die ID auf der Zielseite ankommt. Dann klappt die Zuordnung über die ID, auch nach einer Umbenennung.
- Achtung: Matomos eigenes Google-Ads-Beispiel setzt `{campaignid}` in `mtm_campaign`. Dann steht in Matomo die ID als Kampagnenname. Ohne Marketing Campaigns Reporting findet CampaignCosts dafür keine passende Kampagne.

## Wenn etwas nicht passt

| Meldung oder Bild | Ursache und Lösung |
| --- | --- |
| Skript bricht ab: "Set MATOMO_URL (HTTPS installation directory), ID_SITE and TOKEN_AUTH." | Ein Wert fehlt oder `MATOMO_URL` ist keine HTTPS-Adresse. |
| Skript bricht ab: "CampaignCosts did not accept the complete batch (HTTP ...)" | Antwort im Log lesen: meist falsches Token, Nutzer ohne Schreibrecht für `ID_SITE` oder URL zeigt nicht auf das Matomo-Verzeichnis. Vorher angenommene Pakete bleiben in Matomo, der nächste Lauf ersetzt sie. |
| Skript bricht ab, obwohl es vorher lief, im Log steht "Unable to authenticate with the provided token. It is either invalid or expired." (deutsch: "Die Authentifizierung mit dem angegebenen Token ist nicht möglich. Er ist entweder ungültig oder abgelaufen.") | Das Token ist abgelaufen (Standard 180 Tage) oder wurde gelöscht. Erstelle ein neues Token für den Import-Nutzer und ersetze `TOKEN_AUTH`. |
| Skript bricht ab, im Log steht eine HTML-Seite statt einer Antwort von Matomo | Vor Matomo liegt eine Anmeldeseite, ein HTTP-Passwort oder eine IP-Sperre. Gib `index.php` für POST-Anfragen aus dem Internet frei. |
| Microsoft-Skript: "Stopped at a script limit" | Zu viele Kampagnen für einen Lauf. Dieser Lauf hat nichts an Matomo gesendet. Teile das Konto auf oder nutze den CSV-Upload. |
| ROAS und KUR leer | Kostenwährung weicht von der Website-Währung ab (der Bericht zeigt einen Hinweis) oder es gibt keinen Umsatz. |
| Kampagne erscheint doppelt (mit und ohne Kosten) | Namen in Werbekonto und `utm_campaign` weichen ab. Gleiche die Namen an oder nutze IDs (siehe "Zuordnung"). |
| Kampagne erscheint als Zahl ohne Kosten | In der Ziel-URL steht die Kampagnen-ID als Name (`mtm_campaign={campaignid}`). Setze dort den Kampagnennamen ein oder nutze Marketing Campaigns Reporting mit `mtm_cid` (siehe "Zuordnung"). |
| Kampagne "(UTM parameter discarded)" ohne Kosten | Dein Matomo verwirft Kampagnenparameter bei Besuchen ohne Einwilligung (Hybrid-Tracking mit CNIL-Ausnahme). Diese Besuche zählen ohne Kampagnennamen. ROAS und CPA je Kampagne beziehen sich dann nur auf Besuche mit Einwilligung. |
| Zeile "Andere" ohne Kosten | Matomo speichert je Zeitraum standardmäßig höchstens 1.000 Kampagnen, der Rest landet in dieser Sammelzeile. Sie lässt sich nicht zuordnen. |
| Kosten liegen einen Tag versetzt | Werbekonto und Matomo-Website nutzen verschiedene Zeitzonen. Gleiche die Zeitzonen an. |
| Heute fehlt | Die Skripte senden nur abgeschlossene Tage. |

Fragen und Fehler: [GitHub-Issues](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues). Entwickelt von [Nam Tran](https://nam-tran.de/).
