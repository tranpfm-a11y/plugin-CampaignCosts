# CampaignCosts: Anleitung auf Deutsch

> **Beta.** Die Skripte für Google Ads und Microsoft Advertising (Bing Ads) sind bisher nur gegen nachgebildete Plattform-Schnittstellen getestet. Probleme bitte als [GitHub-Issue](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues) melden.

CampaignCosts holt Werbekosten in Matomo. Du siehst Kosten, Klicks, CPC, CPA, ROAS und Kosten-Umsatz-Relation neben den Besuchen, Conversions und Umsätzen, die Matomo je Kampagne misst.

## Voraussetzungen

- Matomo On-Premise 5.x oder 6.x mit PHP 8.1 oder neuer. Matomo Cloud: Dort sind laut Matomo die meisten Plugins vorinstalliert, in einigen Fällen kann der Matomo-Support weitere ergänzen. Das Hochladen einer Plugin-ZIP beschreibt Matomo nur für On-Premise. CampaignCosts ist für Matomo On-Premise gemacht. Mit Matomo Cloud und Matomo für WordPress ist es nicht getestet.
- Für die Installation brauchst du die Rolle Hauptadministrator (Super User).
- Für die Kontoskripte: Matomo muss per HTTPS aus dem Internet erreichbar sein, denn Google und Microsoft senden von ihren Servern. Vor `index.php` darf deshalb keine Anmeldeseite, kein HTTP-Passwort und keine IP-Sperre liegen.
- Kampagnen-Tracking: Die Ziel-URLs deiner Anzeigen tragen `utm_campaign` oder `mtm_campaign` (optional `utm_id` oder `mtm_cid`, siehe "Zuordnung").
- Für ROAS und KUR müssen Werbekonto und Matomo-Website dieselbe Währung haben, für passende Tageswerte dieselbe Zeitzone.

## Schritt 1: Plugin installieren

1. Installiere **Campaign Costs** in Matomo unter **Administration → Plattform → Marketplace** ([Seite im Marketplace](https://plugins.matomo.org/CampaignCosts)) und mach bei Punkt 3 weiter. Oder lade die Version für dein Matomo von GitHub herunter: Matomo 6 braucht einen Tag, der mit `6.` beginnt (zum Beispiel `6.0.2`), Matomo 5 einen Tag, der mit `5.` beginnt (zum Beispiel `5.0.2`). Nimm die ZIP des neuesten passenden Tags unter [Tags](https://github.com/tranpfm-a11y/plugin-CampaignCosts/tags) oder **Code → Download ZIP** im Zweig `6.x-dev` oder `5.x-dev`.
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
5. Passt die Vorschau, plane das Skript **täglich**. Jeder Lauf sendet die Tagessummen der letzten 30 abgeschlossenen Tage. Ändert die Plattform Werte innerhalb dieser 30 Tage, übernimmt sie der nächste Lauf, der ohne Fehler endet. Das gilt auch für einen neuen Kampagnennamen.

Das Skript liest alle Kampagnentypen und sendet nur Kampagnensummen je Tag: Datum, Kampagnen-ID und -Name, Kosten, Währung, Klicks, Impressionen. Keine Personendaten. Das Token steht nur im Inhalt der Anfrage, nie in der URL, und ist im Log geschwärzt.

Das Skript liest zuerst alle Zeilen und sendet sie erst danach in Paketen zu je 250 Zeilen an Matomo. Scheitert das Lesen, wird nichts gesendet. Scheitert ein späteres Paket, bleiben die vorher gesendeten Pakete in Matomo. Bis zum nächsten vollständigen Lauf können einzelne Tage dann unvollständig sein. Jeder Lauf sendet die letzten 30 abgeschlossenen Tage erneut und ersetzt die schon gespeicherten Datensätze. Behebe die Ursache aus dem Log und starte das Skript noch einmal.

## Schritt 3b: Kosten aus Microsoft Advertising (Bing Ads) senden

Wie bei Google Ads, mit [`scripts/microsoft-advertising-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/microsoft-advertising-script.js) unter **Tools → Skripte** im Microsoft-Advertising-Konto. Es liest Such-, Shopping- und Performance-Max-Kampagnen. Auch hier überträgt schon die Vorschau die Kosten an Matomo.

Das Skript liest zuerst alle 30 Tage aller Kampagnen und prüft für jeden Tag, ob es so viele Kampagnen gelesen hat, wie Microsoft meldet. Erst danach sendet es. Stößt ein Lauf beim Lesen an eine Skriptgrenze der Plattform, bricht das Skript mit einer Fehlermeldung ab und sendet nichts. Scheitert beim Senden ein späteres Paket, bleiben die vorher gesendeten Pakete in Matomo, und der nächste Lauf ersetzt sie wie bei Google Ads.

## Schritt 3c: CSV hochladen (Meta, LinkedIn, TikTok oder andere)

1. Öffne für die Website **Administration → Webseiten → Kampagnenkosten**. Hast du keine Admin-Rolle, heißt der Bereich **Messgrößen**.
2. Wähle eine UTF-8-CSV bis 5 MiB. Zuerst kommt eine Vorschau mit jeder angenommenen und abgelehnten Zeile samt Grund, danach importierst du die gültigen Zeilen.
   Die Vorschau zeigt auch, welche gespeicherten Datensätze der Import nach einer Umbenennung ersetzt und welche stehen bleiben und doppelt zählen können.
3. Auf derselben Seite stehen die importierten Zeiträume. Dort kannst du Tage löschen. Das entfernt die Kosten aller Konten der Plattform an diesen Tagen, halte deshalb vorher vollständige Exporte bereit (siehe "Kosten, die doppelt zählen können").

Alle acht Spalten sind Pflicht, deutsche oder englische Kopfzeile, Trennzeichen Komma, Semikolon oder Tab:

```csv
Datum;Plattform;Kampagnen-ID;Kampagnenname;Kosten;Währung;Klicks;Impressionen
30.11.2026;meta;;Winter;1.234,50;EUR;100;12.345
```

**Excel und Kampagnen-IDs:** Excel kann eine lange ID als `1,23457E+10` anzeigen und so in der CSV speichern. Die Ziffern sind dann verloren, und verschiedene Kampagnen können dieselbe verkürzte ID bekommen. Lade den Originalexport der Werbeplattform hoch oder lade ihn in Excel über **Daten → Aus Text/CSV** und stell die ID-Spalte auf **Text**. Trägst du IDs selbst ein, formatiere die Spalte vorher als Text. Stell sie nicht stattdessen auf ein Zahlenformat um: Excel behält nur 15 Stellen einer Zahl, längere IDs werden verändert. Die Vorschau warnt bei IDs in der Form `1,23457E+10` und bei Platzhaltern. Eine einzelne auf 15 Stellen gerundete ID erkennt sie nicht. Sie meldet die gerundete ID (`1234567890123450`) nur, wenn die genaue (`1234567890123456`) am selben Tag mit demselben Kampagnennamen vorkommt. Zwei Kampagnen können dann dieselbe Zahl haben, und der Import hält die zweite für einen neuen Namen der ersten. Prüfe die Liste der umbenannten Kampagnen in der Vorschau.

**Trag die Kampagnen-ID ein:** Nur mit der Zahl aus der Werbeplattform erkennt der Import eine umbenannte Kampagne (siehe "Umbenannte Kampagnen").

Die Kampagnen-ID darf leer sein, setz aber keinen Platzhalter wie `--`, `0` oder `k.A.` ein. Erlaubte Plattformen: `google_ads`, `microsoft_ads`, `meta`, `linkedin`, `tiktok`, `other`. Klicks und Impressionen dürfen leer sein. Mit deutscher Kopfzeile (`Datum`) bedeutet `1.234` eintausendzweihundertvierunddreißig.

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
- Wie du Google-Ads-Kampagnen für Matomo auszeichnest, steht Schritt für Schritt in [dieser Anleitung](https://nam-tran.de/artikel/matomo-google-ads/#wie-machst-du-google-ads-kampagnen-in-matomo-sichtbar).

## Umbenannte Kampagnen

Ein Import ersetzt den Datensatz mit derselben Website, demselben Tag, derselben Plattform, derselben Kampagnen-ID und demselben Kampagnennamen. Andere Kosten löscht er nie stillschweigend. Hat eine Kampagne einen neuen Namen, ersetzt er den alten nur, wenn das sicher ist:

- Die Plattform ist nicht `other`, und die Kampagnen-ID ist die Zahl aus der Werbeplattform. Leerzeichen und ein Apostroph am Anfang stören nicht. Bei LinkedIn gilt auch `urn:li:sponsoredCampaign:512345678`.
- Für diese ID und diesen Tag ist genau ein anderer Name gespeichert, und der Import enthält dafür genau einen Namen, der neu ist.
- Keine abgelehnte Zeile desselben Tages und derselben Plattform kann zu dieser Kampagne gehören. Eine abgelehnte Zeile ohne lesbare Kampagnennummer könnte zu jeder Kampagne gehören, eine ohne lesbaren Tag oder lesbare Plattform zu jedem Tag und jeder Plattform.

Die Kontoskripte senden immer die Zahl. Nach einer Umbenennung speichert der nächste Lauf die gesendeten Tage deshalb unter dem Namen, den die Werbeplattform dann meldet. Vorschau, Importergebnis und API-Antwort nennen die ersetzten Datensätze mit altem Namen und alten Kosten.

Willst du unter der ID einer Kampagne einen zusätzlichen Datensatz speichern, zum Beispiel eine Gebühr, importiere beide Zeilen in einer Datei. Allein sieht die Gebühr wie ein neuer Name der Kampagne aus und ersetzt sie.

Ohne Marketing Campaigns Reporting ordnet CampaignCosts nur nach Namen zu. Stehen alle Kosten im gewählten Zeitraum unter dem neuen Namen, passen Besuche mit dem alten Wert in `utm_campaign` nicht mehr dazu und erscheinen als Kampagne ohne Kosten (reine Groß- und Kleinschreibung spielt keine Rolle). Mit der Zuordnung über die ID passiert das nicht, sofern die Besuche die ID tragen und die ID nur zu einer Plattform und einer Währung gehört.

### Kosten, die doppelt zählen können

In allen anderen Fällen bleibt der gespeicherte Datensatz stehen und zählt zusätzlich zum neuen. Sichtbar doppelte Kosten kannst du berichtigen, unbemerkt gelöschte nicht. Vorschau, Importergebnis und API-Antwort (`notices`) nennen die Zahl dieser Datensätze und bis zu fünf Beispiele:

| Meldung | Gespeicherter Datensatz, der stehen bleibt | Richtig, wenn | Doppelt, wenn |
| --- | --- | --- | --- |
| `sameId` | gleiche Kampagnen-ID und gleicher Tag, anderer Name oder andere Schreibweise der ID (`007` und `7`) | er ein zusätzlicher Datensatz ist, zum Beispiel eine Gebühr | er ein alter Name ist oder derselbe Datensatz in zwei Schreibweisen |
| `sameName` | gleicher Kampagnenname und gleicher Tag, einer der beiden Datensätze ohne Kampagnennummer oder mit einer langen ID, die Excel auf 15 Stellen gerundet hat | die Kampagnen zu verschiedenen Konten gehören | du nur die ID ergänzt, entfernt oder berichtigt hast |
| `withoutId` | keine Kampagnen-ID, anderer Name als die neuen Datensätze ohne ID | er zu einer anderen Kampagne oder einem anderen Konto gehört | du eine Kampagne umbenannt hast |

Importierst du ohne Kampagnen-ID und benennst eine Kampagne um, sind danach also beide Namen gespeichert. Dasselbe gilt für Platzhalter wie `--`, `0` oder `k.A.`, Fehlerwerte wie `#BEZUG!`, verkürzte IDs (`1,23457E+10`), eigene Texte als ID und die Plattform `other`. Sind mehrere Namen einer ID an einem Tag gespeichert, addiert sie der Kampagnenbericht, getrennt nach Währung. `repeated` zählt Zeilen eines Imports mit gleichem Tag, gleicher Plattform, gleicher ID und gleichem Namen: Gespeichert wird nur die letzte.

`sameId` und `sameName` vergleichen auch die Zeilen eines Imports untereinander: zwei Schreibweisen einer Nummer oder eine gerundete ID neben der genauen. Zwei Kampagnen mit gleichem Namen und zwei verschiedenen Nummern werden nicht gemeldet, denn das ist bei mehreren Konten normal.

So entfernst du doppelt gezählte Kosten:

1. Notiere Plattform und betroffene Tage. Exportiere diese Tage **vollständig aus allen Konten** der Plattform, bei `other` aus allen Werbenetzwerken. Hast du die vollständigen Daten nicht, lösche nichts.
2. Wähle auf der Verwaltungsseite unter **Importierte Zeiträume** genau diese Tage und lösche sie, oder nutze die API-Methode `CampaignCosts.deleteCosts` mit `dateFrom` und `dateTo`. Das entfernt **alle** Kampagnen der Plattform an diesen Tagen, egal aus welchem Konto oder Skript sie stammen.
3. Importiere die Exporte mit ausgefüllter Spalte Kampagnen-ID. Ein Kontoskript sendet nur die letzten 30 abgeschlossenen Tage noch einmal: Starte es direkt nach dem Löschen, und zwar in jedem Konto.
4. Vergleiche die Summe je Tag mit der Werbeplattform.

### Kosten prüfen, wenn du 5.0.6 oder 6.0.6 genutzt hast

Diese beiden Versionen konnten Kosten löschen, ohne es zu melden, wenn du für denselben Tag und dieselbe Plattform mehrere Dateien oder Anfragen importiert hast. Betroffen sind Kampagnen, die statt einer ID denselben Platzhalter hatten (zum Beispiel `n.a.`), und zusätzliche Datensätze unter einer Kampagnen-ID, zum Beispiel eine Gebühr. Das Update bringt gelöschte Kosten nicht zurück. Prüfe sie einmal:

1. Exportiere alle Tage noch einmal, die du mit 5.0.6 oder 6.0.6 importiert hast. Nimm die Originalexporte **aller** Werbekonten und bewahre die Dateien auf.
2. Vergleiche die Summen je Tag, Plattform und Währung mit Matomo. Die API-Methode `CampaignCosts.getCosts` mit `period=day` nennt die gespeicherten Datensätze.
3. Fehlen Kosten, schreib **alle Namen derselben Kampagnennummer in eine Datei**, zum Beispiel die Kampagne und ihre Gebühr, und importiere sie. Bei zwei Dateien ersetzt der zweite Name wieder den ersten.
4. Vergleiche die Summen noch einmal. Sind sie jetzt zu hoch, hilft der Abschnitt "Kosten, die doppelt zählen können".

### Bekannte Grenzen

- **Der Bestand ändert sich zwischen Vorschau und Import.** Die Vorschau zeigt, was der Import in diesem Moment tun würde. Speichert ein Kontoskript oder eine andere Person Kosten, bevor du auf Importieren klickst, kann der Import einen alten Namen ersetzen, den die Vorschau nicht genannt hat. Das Importergebnis zeigt immer, was wirklich passiert ist. Lies es deshalb auch.
- **Mehrere Werbenetzwerke unter `other`.** Nutzen zwei Netzwerke dieselbe Kampagnen-ID, addiert der Kampagnenbericht sie in einer Zeile. Die Gesamtkosten stimmen, CPA, ROAS und KUR der einzelnen Kampagnen aber nicht. Gib den IDs je Netzwerk einen Zusatz, zum Beispiel `netzwerk1-42`. Der Bericht ordnet diese Kosten dann über den Kampagnennamen zu.
- **Eine Umbenennung ohne Kampagnen-ID wird nur einmal gemeldet.** `withoutId` erscheint bei dem Import, der den neuen Namen bringt. Importierst du dieselbe Datei noch einmal, kommt keine Meldung, obwohl beide Namen gespeichert sind. Räum deshalb nach der ersten Meldung auf oder vergleiche die Summen mit der Werbeplattform.

### Datenbanken ohne `utf8mb4`

Solche Matomo-Datenbanken können keine Emojis speichern. Zeilen mit einem Emoji in der Kampagnen-ID werden abgelehnt, weil verschiedene IDs gleich würden. In Kampagnennamen steht stattdessen `�`, und Namen, die sich nur im Emoji unterscheiden, bleiben getrennte Datensätze. Versionen vor 5.0.7 haben solche Namen unter einem anderen Schlüssel gespeichert: Mit der Kampagnennummer ersetzt der nächste Import sie einmal, ohne sie bleiben beide stehen und werden als `sameName` gemeldet.

### Doppelt gezählte Tage aus Versionen vor 5.0.6 bereinigen

Bis 5.0.5 standen nach einer Umbenennung erneut gesendete Tage unter beiden Namen in der Tabelle, und der Bericht zählte beide zusammen. Betroffen bist du, wenn du eine Kampagne umbenannt hast, während ein Import ihre vergangenen Tage weiter gesendet hat: mit den Kontoskripten oder mit CSV-Dateien und API-Anfragen, die die Kampagnen-ID enthalten. Version 5.0.6 hat die Tage berichtigt, die sie noch einmal bekam. Seit 5.0.7 meldet ein Import sie nur noch als `sameId`, denn er kann einen alten Namen nicht von einem zusätzlichen Datensatz unterscheiden.

**Ohne Datenbankzugang:** Importiere den Zeitraum seit der Umbenennung noch einmal mit Kampagnen-IDs und lies die Meldungen. Einen einzelnen Tag prüfst du mit der API-Methode `CampaignCosts.getCosts` und `period=day`: Steht dieselbe Kampagnen-ID für dieselbe Plattform zweimal in der Antwort, ist sie unter zwei Namen gespeichert.

**Mit Datenbankzugang** (zum Beispiel phpMyAdmin): Diese Abfrage nennt verdächtige Tage. Sie liest nur. Ersetze `matomo_`, falls dein Matomo ein anderes Tabellenpräfix nutzt.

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

   Ähnliche Werte in `lowest` und `highest` sprechen für eine Umbenennung. Zwei Namen können auch richtig sein, zum Beispiel eine Kampagne und ihre Gebühr. Vergleiche die Summe mit der Werbeplattform. Nennt `currencies` mehr als eine Währung, bleiben die Beträge leer, vergleiche dann die einzelnen Datensätze. Zeilen ohne ID zeigt die Abfrage nicht an.

Berichtige die betroffenen Tage dann wie unter "Kosten, die doppelt zählen können" beschrieben. Für Google-Ads-Tage, die älter als 30 Tage sind, nimmst du nach dem Löschen eine Kopie des Skripts: Ersetze die Zeile mit `WHERE` durch die folgende mit deinen Daten, starte die Kopie einmal und lösche sie danach, denn sie enthält das Token:

   ```js
        "WHERE segments.date BETWEEN '2026-10-01' AND '2026-10-31'";
   ```

Für Microsoft Advertising (Bing Ads) und andere Plattformen lädst du eine CSV dieser Tage hoch.

## Wenn etwas nicht passt

| Meldung oder Bild | Ursache und Lösung |
| --- | --- |
| Skript bricht ab: "Set MATOMO_URL (HTTPS installation directory), ID_SITE and TOKEN_AUTH." | Ein Wert fehlt oder `MATOMO_URL` ist keine HTTPS-Adresse. |
| Skript bricht ab: "CampaignCosts did not accept the complete batch (HTTP ...)" | Grund im Log lesen: meist falsches Token, Nutzer ohne Schreibrecht für `ID_SITE` oder URL zeigt nicht auf das Matomo-Verzeichnis. Vorher angenommene Pakete bleiben in Matomo, der nächste Lauf ersetzt sie. Hat Matomo nur einzelne Zeilen abgelehnt, sind die anderen Zeilen des Pakets gespeichert. Der Fehlertext nennt dann die Zahl, und im Log stehen auch ersetzte Namen und Datensätze, die doppelt zählen können. |
| Skript bricht ab: "Campaign ID ... is not exact." | Die Werbeplattform hat eine ID über 9007199254740991 als Zahl geliefert, und JavaScript rundet solche Zahlen. Es wurde nichts gesendet, weil die Kosten bei einer anderen Kampagne landen könnten. Lade eine CSV mit den Original-IDs hoch und melde den Fall als [GitHub-Issue](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues). |
| Skript bricht ab, obwohl es vorher lief, im Log steht "Unable to authenticate with the provided token. It is either invalid or expired." (deutsch: "Die Authentifizierung mit dem angegebenen Token ist nicht möglich. Er ist entweder ungültig oder abgelaufen.") | Das Token ist abgelaufen (Standard 180 Tage) oder wurde gelöscht. Erstelle ein neues Token für den Import-Nutzer und ersetze `TOKEN_AUTH`. |
| Skript bricht ab, im Log steht "the response is no answer of the plugin" | Vor Matomo liegt eine Anmeldeseite, eine Weiterleitung, ein HTTP-Passwort oder eine IP-Sperre, oder `MATOMO_URL` stimmt nicht. Gib `index.php` für POST-Anfragen aus dem Internet frei. Die Seite selbst schreibt das Skript nicht ins Log, weil sie das Token enthalten könnte. |
| Microsoft-Skript: "Stopped at a script limit" | Zu viele Kampagnen für einen Lauf. Dieser Lauf hat nichts an Matomo gesendet. Teile das Konto auf oder nutze den CSV-Upload. |
| ROAS und KUR leer | Kostenwährung weicht von der Website-Währung ab (der Bericht zeigt einen Hinweis) oder zu den Kosten passt keine Matomo-Kampagne. Hat die passende Kampagne keinen Umsatz, ist der ROAS 0 und nur die KUR bleibt leer. |
| Vorschau, Importergebnis oder Skriptprotokoll melden Datensätze, die doppelt zählen können, oder Kosten sind nach einer Umbenennung zu hoch | Siehe "Kosten, die doppelt zählen können". |
| Kampagne erscheint doppelt (mit und ohne Kosten) | Namen in Werbekonto und `utm_campaign` weichen ab. Gleiche die Namen an oder nutze IDs (siehe "Zuordnung"). |
| Kampagne erscheint als Zahl ohne Kosten | In der Ziel-URL steht die Kampagnen-ID als Name (`mtm_campaign={campaignid}`). Setze dort den Kampagnennamen ein oder nutze Marketing Campaigns Reporting mit `mtm_cid` (siehe "Zuordnung"). |
| Kampagne "(UTM parameter discarded)" ohne Kosten | Dein Matomo verwirft Kampagnenparameter bei Besuchen ohne Einwilligung (Hybrid-Tracking mit CNIL-Ausnahme). Diese Besuche zählen ohne Kampagnennamen. ROAS und CPA je Kampagne beziehen sich dann nur auf Besuche mit Einwilligung. |
| Zeile "Andere" ohne Kosten | Matomo speichert je Zeitraum standardmäßig höchstens 1.000 Kampagnen, der Rest landet in dieser Sammelzeile. Sie lässt sich nicht zuordnen. |
| Kosten liegen einen Tag versetzt | Werbekonto und Matomo-Website nutzen verschiedene Zeitzonen. Gleiche die Zeitzonen an. |
| Heute fehlt | Die Skripte senden nur abgeschlossene Tage. |

Fragen und Fehler: [GitHub-Issues](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues). Entwickelt von [Nam Tran](https://nam-tran.de/).
