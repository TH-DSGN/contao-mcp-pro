# Contao MCP Pro

Macht eine Contao-Installation zu einem **MCP-Server** (Model Context Protocol).
Claude und andere MCP-Clients können damit Inhalte und Struktur der Seite lesen
und bearbeiten – immer mit den Rechten eines Contao-Backend-Benutzers.

English version: [README.en.md](README.en.md)

> **Umfang:** Seiten, Artikel, Inhaltselemente, Dateien, Kalender, News, FAQ,
> Formulare, Mitglieder, Newsletter, Kommentare, SEO und Weiterleitungen lassen
> sich lesen und schreiben, ebenso Themes, Layouts, Module, Bildgrößen und
> Templates. Dazu kommen Suche und Seitenvorschau, Versionen und Systemcheck,
> Notification Center, Leads (nur lesend), RockSolid Custom Elements und
> ChangeLanguage. Die Anmeldung läuft über OAuth 2.1 (Claude-Connectors) oder
> persönliche API-Tokens, die Verwaltung über das Backend-Modul „MCP-Server“.

## Voraussetzungen

- Contao 5.3 LTS, 5.7 LTS oder 6.0
- PHP 8.2 oder höher, `memory_limit` von mindestens 256 MB empfohlen (auch auf
  der Konsole; mit 128 MB kann `cache:clear` bei vielen Erweiterungen abbrechen)
- MySQL ≥ 8.0 oder MariaDB ≥ 10.6
- HTTPS in Produktion

## Installation

```bash
composer require th-dsgn/contao-mcp-pro
vendor/bin/contao-console contao:migrate
```

Oder im Contao Manager nach `th-dsgn/contao-mcp-pro` suchen und installieren.

## Einrichtung

Ab Werk ist der Endpunkt geschlossen und antwortet mit `503`, bis die
Konfiguration einmal gespeichert wurde. Das geht im Backend unter
**System → MCP-Server → Konfiguration** (nur Administratoren) oder auf der
Konsole:

```bash
vendor/bin/contao-console contao:mcp:config --backend-url=https://www.example.com --auth-mode=oauth --save
```

| Einstellung | Bedeutung |
| --- | --- |
| Öffentliche Adresse (`--backend-url`) | Basis-URL der Installation. OAuth-Adressen werden daraus gebaut, nie aus dem Request. Für OAuth Pflicht. |
| Pfad (`--path`) | Pfad des Endpunkts, Standard `/mcp`. Nach einer Änderung im prod-Modus den Symfony-Cache leeren. |
| Anmeldung (`--auth-mode`) | `oauth` (OAuth 2.1 und API-Tokens, empfohlen), `token` (nur API-Tokens) oder `none` (nur lokale Entwicklung, nur Loopback). |
| Lazy Mode (`--lazy-mode=on`) | `tools/list` zeigt nur die Basis-Tools und `tools_search`, `tool_describe`, `tool_call`. Der Client sucht die übrigen Tools bei Bedarf. Spart Kontext bei Clients mit vielen Tools. Abgeschaltete Tools bleiben auch so unerreichbar. |
| Kundendaten in Bestellungen (`--order-customer-data=on`) | Nur für Isotope: Namen, Adressen, E-Mail-Adressen und Notizen von Kunden in `order_get` anzeigen. Standard: aus. Zahlungsdaten werden nie ausgegeben. |

Die Konfiguration liegt in `var/mcp/config.json`, die OAuth-Schlüssel in
`var/mcp/oauth-keys.json` (Dateirechte 0600, werden beim ersten Bedarf
erzeugt).

## Rechte

Jeder Aufruf läuft als ein Contao-Backend-Benutzer und sieht genau das, was
dieser Benutzer im Backend sieht (Module, Seitenmounts, Feldrechte).
Administratoren dürfen den MCP-Server immer nutzen. Alle anderen brauchen
das Recht **„MCP-Zugriff erlauben“** am Benutzer oder an einer seiner
Gruppen (Abschnitt „MCP-Server“).

Warum ein Aufruf erlaubt oder verweigert wird, zeigt:

```bash
vendor/bin/contao-console contao:mcp:debug-permissions redakteur page_list --table=tl_page --id=4
```

## Tools

| Bereich | Tools |
| --- | --- |
| System | `ping`, `site_info`, `health_check`, `installed_bundles` (beide nur Administratoren) |
| Lazy Mode | `tools_search`, `tool_describe`, `tool_call` (nur bei eingeschaltetem Lazy Mode) |
| Seiten | `page_list`, `page_get`, `page_create`, `page_update`, `page_delete`, `page_move`, `pages_create_tree`, `page_preview` |
| Artikel | `article_list`, `article_get`, `article_create`, `article_update`, `article_delete`, `article_move` |
| Inhaltselemente | `content_list`, `content_get`, `content_create`, `content_update`, `content_delete`, `content_move`, `content_patch`, `content_create_tree` |
| Dateien | `files_list`, `files_search`, `file_get`, `file_upload`, `folder_create`, `file_move`, `file_rename`, `file_delete`, `file_meta_update`, `file_important_part`, `dbafs_sync` |
| Suche | `search_query`, `search_index_status` |
| Kalender | `calendar_list`, `calendar_get`, `calendar_create`, `calendar_update`, `event_list`, `event_get`, `event_create`, `event_update`, `event_delete` |
| News | `news_archive_list`, `news_archive_get`, `news_archive_create`, `news_archive_update`, `news_archive_delete`, `news_list`, `news_get`, `news_create`, `news_update`, `news_delete` |
| FAQ | `faq_category_list`, `faq_category_get`, `faq_category_create`, `faq_category_update`, `faq_category_delete`, `faq_list`, `faq_get`, `faq_create`, `faq_update`, `faq_delete` |
| Formulare | `form_list`, `form_get`, `form_create`, `form_update`, `form_delete`, `form_duplicate`, `form_test`, `form_field_list`, `form_field_get`, `form_field_create`, `form_field_update`, `form_field_delete`, `form_field_sort` |
| Mitglieder | `member_list`, `member_get`, `member_create`, `member_update`, `member_delete`, `member_group_list`, `member_group_get`, `member_group_create`, `member_group_update`, `member_group_delete` |
| Newsletter | `newsletter_channel_list`, `newsletter_channel_get`, `newsletter_channel_create`, `newsletter_channel_update`, `newsletter_channel_delete`, `newsletter_list`, `newsletter_get`, `newsletter_create`, `newsletter_update`, `newsletter_delete`, `newsletter_recipient_list`, `newsletter_recipient_get`, `newsletter_recipient_create`, `newsletter_recipient_update`, `newsletter_recipient_delete` |
| Kommentare | `comment_list`, `comment_get`, `comment_update`, `comment_delete` |
| Layout | `theme_list`, `theme_get`, `theme_create`, `theme_update`, `theme_delete`, `layout_list`, `layout_get`, `layout_create`, `layout_update`, `layout_delete`, `module_list`, `module_get`, `module_create`, `module_update`, `module_delete`, `image_size_list`, `image_size_get`, `image_size_create`, `image_size_update`, `image_size_delete`, `image_size_item_list`, `image_size_item_get`, `image_size_item_create`, `image_size_item_update`, `image_size_item_delete` |
| Templates | `template_list`, `template_get`, `template_write`, `template_rename`, `template_backup_list`, `template_backup_restore` |
| Wartung | `version_list`, `version_restore`, `cache_clear` (Modul „Systemwartung“), `insert_tags_list` |
| Verwendungs-Check | `usage_find` (alle Lösch-Tools sowie `file_move` und `file_rename` lehnen mit `blocked_by_usage` ab, solange etwas darauf verweist) |
| SEO | `seo_audit`, `seo_update_bulk` |
| Weiterleitungen | `redirect_list`, `redirect_create`, `redirect_update`, `redirect_delete`, `redirect_check` |
| Notification Center | `nc_gateway_list`, `nc_gateway_get`, `nc_gateway_create`, `nc_gateway_update`, `nc_mailer_transports_list`, `nc_notification_list`, `nc_notification_get`, `nc_notification_create`, `nc_notification_update`, `nc_notification_delete`, `nc_message_create`, `nc_message_update`, `nc_message_delete`, `nc_language_upsert`, `nc_tokens_list`, `nc_send_test` |
| Leads | `lead_list`, `lead_get` |
| RockSolid Custom Elements | `rsce_type_list`, `rsce_type_get` (Daten über `content_create`/`content_update`) |
| ChangeLanguage | `page_language_link_list`, `page_language_link_set` |

Schreiben läuft wie im Backend: Validierung gegen das DCA, Callbacks,
Versionen, Systemlog mit dem echten Benutzernamen und Cache-Invalidierung.
Gelöschte Seiten, Artikel und Elemente landen in **Wiederherstellen**
(`tl_undo`). Jedes Schreib-Tool kennt `dry_run: true` und zeigt dann nur die
geplanten Änderungen.

**Dateien löschen ist endgültig** – wie im Backend gibt es dafür keinen
Papierkorb. Uploads prüfen erlaubte Dateitypen, Maximalgröße und Bildmaße aus
den Systemeinstellungen, ob der Inhalt zur Endung passt, und entfernen
Skripte aus SVG-Bildern.

Kalender, News, FAQ, Newsletter und Kommentare sind optionale
Contao-Bundles. Fehlt eins, erscheinen seine Tools nicht in der Liste.

**Es werden keine E-Mails verschickt** – mit einer Ausnahme, siehe
`nc_send_test` unten. Newsletter lassen sich anlegen und bearbeiten,
versenden nur im Backend. `form_test` prüft ein Formular mit
Beispieleingaben und zeigt, was beim Absenden passieren würde (E-Mail,
Benachrichtigung, Speichern, Weiterleitung), ohne es auszuführen. Antworten
auf Kommentare lösen keine Benachrichtigungen aus. Passwörter von Mitgliedern
lassen sich weder lesen noch setzen.

**Nichts geht still kaputt:** Lösch-Tools, `file_move` und `file_rename`
lehnen mit `blocked_by_usage` ab, solange andere Datensätze, Insert-Tags,
Module oder Layouts darauf verweisen, und nennen die Fundstellen.
`usage_find` zeigt sie vorab. Templates dürfen nur Administratoren ändern
(sie enthalten Code); vor jeder Änderung legt das Bundle eine Sicherung in
`var/mcp/template-backups/` an, `template_backup_restore` holt sie zurück.
`version_restore` stellt eine frühere Version eines Datensatzes wieder her
wie das Versionsmenü im Backend; für Benutzer und Mitglieder (Passwörter)
gibt es das nur im Backend. `cache_clear` leert nur Caches, die Contao neu
erzeugt, nie Versionen, Systemlog oder Suchindex.

**Weiterleitungen** werden als URL-Rewrites von
[terminal42/contao-url-rewrite](https://github.com/terminal42/contao-url-rewrite)
gespeichert, wenn das Paket installiert ist (Statuscodes 301, 302, 303, 307,
410). Sonst legen die Tools versteckte Weiterleitungsseiten im Seitenbaum an
(301 oder 303). Das URL-Rewrite-Paket unterstützt Contao 6.0 noch nicht; dort
gelten immer Weiterleitungsseiten. `redirect_check` findet Schleifen, Ketten,
Weiterleitungen auf sich selbst und doppelte Quellpfade.

### Notification Center und Erweiterungen

Die Tools für [Notification Center](https://github.com/terminal42/contao-notification_center)
(ab 2.0), [Leads](https://github.com/terminal42/contao-leads),
[RockSolid Custom Elements](https://github.com/madeyourday/contao-rocksolid-custom-elements),
[ChangeLanguage](https://github.com/terminal42/contao-changelanguage),
die [News-Kategorien](https://github.com/codefog/contao-news_categories),
[Nodes](https://github.com/terminal42/contao-node),
[RockSolid Slider](https://github.com/madeyourday/contao-rocksolid-slider),
[RockSolid Columns](https://github.com/madeyourday/contao-rocksolid-columns) und
[Isotope eCommerce](https://github.com/isotope/core) (3.x, ab Contao 5.7.4)
erscheinen nur, wenn das jeweilige Paket installiert ist. Ein direkter Aufruf
ohne Paket antwortet mit `extension_not_available` und nennt es. Notification
Center, URL-Rewrite, Leads, News-Kategorien, Nodes und Isotope unterstützen
Contao 6.0 noch nicht.

- **Nodes:** wiederverwendbare Inhaltsblöcke und Ordner anlegen, ändern,
  verschieben und löschen (`node_*`). Ihre Inhalte pflegen die
  `content_*`-Tools mit `parent_table: tl_node`.
- **Slider:** Slider aus Bildern oder mit einzelnen Slides (`slider_*`,
  `slide_*`), Inhalte eines Slides mit `parent_table: tl_rocksolid_slide`. Die
  Slider-Rechte der Benutzer gelten; Felder der lizenzierten Slider-Version
  sind ohne Lizenz gesperrt.
- **Spalten:** `columns_create` legt einen mehrspaltigen Bereich samt Inhalt
  an und setzt Start- und Stopp-Elemente selbst. Die anderen Tools verhindern
  doppelte Stopp-Elemente und warnen vor unvollständigen Spalten.
- **Shop (Isotope):** Produkte und Varianten anlegen, ändern und löschen
  (`product_*`), mit Kategorien, Bildern, Preisen und Staffelpreisen.
  `product_type_get` nennt die Felder eines Produkttyps. Es gelten die
  erlaubten Produkttypen der Benutzer. Neue Produkte bleiben unveröffentlicht,
  bestellte Produkte lassen sich nicht löschen.
- **Bestellungen (Isotope):** nur lesend (`order_list`, `order_get`), dazu
  Umsätze je Zeitraum (`order_statistics`). Kundendaten sind ausgeblendet, bis
  ein Administrator sie freischaltet. Zahlungsdaten werden nie ausgegeben.
- **News-Kategorien:** anlegen, ändern, verschieben und löschen; `news_get`
  zeigt Kategorien und Tags, `news_update` weist sie zu.
- **Sprachen:** Seiten (`page_language_link_*`) sowie News, Events und FAQ
  (`entry_language_link_*`) lassen sich mit ihren Übersetzungen verknüpfen.
- **Benachrichtigungen:** Gateways, Benachrichtigungen, Nachrichten und
  Sprachen (Empfänger, Betreff, Text mit Simple Tokens) lassen sich komplett
  per Chat einrichten. `nc_tokens_list` nennt die Tokens eines
  Benachrichtigungstyps, z. B. `##form_email##` für Formulare.
  `nc_notification_delete` wird abgelehnt (`blocked_by_usage`), solange ein
  Formular oder Modul die Benachrichtigung nutzt. Zugangsdaten von
  Mail-Transporten werden nie ausgegeben.
- **Test-Versand:** `nc_send_test` ist das einzige Tool, das E-Mails
  verschickt. Es braucht `confirm: true` und eine **Testadresse** unter
  **System → MCP-Server → Konfiguration**. Alle Empfänger (auch CC und BCC)
  werden durch die Testadresse ersetzt, der Betreff beginnt mit „[TEST]“. Ohne
  Testadresse sendet es nichts. Jeder Test-Versand steht im Systemlog.
- **Leads:** `lead_list` und `lead_get` zeigen gespeicherte
  Formular-Einsendungen nur lesend, mit Feld- und Optionsbezeichnungen.
  Einsendungen sieht nur, wer das Formular bearbeiten darf. Die Werte sind
  als Fremdtext markiert (`_untrusted_fields`).
- **RockSolid Custom Elements:** `rsce_type_get` beschreibt die Felder eines
  eigenen Elementtyps. Die Werte stehen als Objekt im Feld `rsce_data` von
  `content_create`, `content_update` und `content_get`; sie werden gegen die
  Element-Konfiguration geprüft und wie im Backend gespeichert (HTML
  bereinigt, Dateien als UUID). `rsce_data` ersetzt immer die ganzen Daten.
- **ChangeLanguage:** `page_language_link_list` zeigt die Sprachversionen
  einer Seite und welche Sprachen fehlen. `page_language_link_set` verknüpft
  eine Seite mit ihrem Gegenstück im Startpunkt der Fallback-Sprache (oder
  löst die Verknüpfung mit `main_page_id: 0`).

### Rechte für Redakteure

Redakteure brauchen für die Schreib-Tools dieselben Rechte wie im Backend,
eingestellt an der Benutzergruppe:

- Module (Seitenstruktur, Artikel, Dateiverwaltung, Kalender, News, FAQ,
  Formulare, Mitglieder, Newsletter, Kommentare, URL-Rewrites,
  Benachrichtigungen, Gateways, Leads) und Seitenmounts,
- erlaubte Kalender, News-Archive, FAQ-Kategorien, Formulare und
  Newsletter-Verteiler (in Contao 5.3 zusätzlich deren Rechte zum Anlegen
  und Löschen),
- Seitenrechte (chmod) für Seiten und Artikel,
- **Erlaubte Felder** für jedes Feld, das geschrieben werden soll (z. B.
  `tl_content::text`, `tl_files::meta`, `tl_content::rsce_data` für
  RSCE-Daten, `tl_page::languageMain` für Sprachverknüpfungen),
- **Erlaubte Inhaltselemente**,
- ab Contao 5.7 **Anlegen/Bearbeiten/Löschen** je Tabelle (z. B. Artikel,
  Inhaltselemente, Events, News, Formularfelder),
- Dateimounts und **Dateioperationen** (Hochladen, Bearbeiten/Umbenennen,
  Löschen, Löschen mit Inhalt, Synchronisieren).

Artikel lassen sich nur auf Seiten anlegen, deren Layout eine Hauptspalte hat.

## Claude verbinden (Custom Connector)

1. Anmeldung auf `oauth` stellen und die öffentliche Adresse eintragen.
2. In Claude unter *Einstellungen → Connectors → Benutzerdefinierten
   Connector hinzufügen* die MCP-URL eintragen, z. B.
   `https://www.example.com/mcp`. Eine Registrierung ist nicht nötig.
3. Claude leitet zur Contao-Anmeldung weiter. Nach dem Login zeigt eine
   Zustimmungsseite Anwendung, Herausgeber, Weiterleitungsziel und Benutzer.
   Mit „Erlauben“ ist die Verbindung eingerichtet.

Verbundene Clients stehen unter **MCP-Server → Status** und lassen sich dort
widerrufen. Ältere MCP-Clients ohne Client-ID-Metadaten brauchen die
dynamische Registrierung: Dafür im Status kurz das Registrierungsfenster
öffnen (15 Minuten).

## API-Tokens (Claude Code, Skripte, CI)

Im Backend unter **MCP-Server → API-Tokens** oder in der Benutzerliste über
das Symbol „MCP-API-Tokens“. Auf der Konsole:

```bash
vendor/bin/contao-console contao:mcp:token create --user=admin --name="Claude Code" --days=90
vendor/bin/contao-console contao:mcp:token list
vendor/bin/contao-console contao:mcp:token revoke --id=3
```

Das Token wird genau einmal angezeigt und nur als Hash gespeichert.

```bash
claude mcp add --transport http contao https://www.example.com/mcp --header "Authorization: Bearer cmcp_…"
```

Danach in Claude Code z. B. fragen: „Rufe site_info auf.“

Hinter einem Reverse-Proxy (z. B. nginx vor Apache) müssen die vertrauten
Proxys in Contao/Symfony konfiguriert sein (`TRUSTED_PROXIES`). Sonst gelten
die Rate-Limits der OAuth-Endpunkte für alle Benutzer gemeinsam.

## Aktivität

**MCP-Server → Aktivität** zeigt Tool-Aufrufe (Benutzer, Client, Tool,
Ergebnis, Dauer), Benutzer ohne MCP-Recht und abgewiesene Anmeldungen. Es
werden keine Inhalte gespeichert, IP-Adressen nur gekürzt und nur bei
abgewiesenen Anmeldungen. Einträge werden nach 30 Tagen gelöscht.

## Erreichbarkeit prüfen

```bash
curl https://www.example.com/mcp/healthz
```

Antwortet ohne Anmeldung mit `{"status":"ok"}` und verrät keine Interna.

## Shared Hosting: Authorization-Header

Manche Hoster (Apache mit CGI/FastCGI) entfernen den `Authorization`-Header.
Dann schlägt jede Anmeldung mit `401` fehl, obwohl das Token stimmt. Abhilfe
in `public/.htaccess`:

```apache
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

## Konsolen-Befehle

| Befehl | Zweck |
| --- | --- |
| `contao:mcp:config` | Konfiguration anzeigen und ändern |
| `contao:mcp:token` | API-Tokens anlegen, auflisten, widerrufen |
| `contao:mcp:debug-permissions` | zeigt, warum ein Aufruf erlaubt oder verweigert wird |
| `contao:mcp:oauth:registration` | Fenster für die dynamische Client-Registrierung öffnen oder schließen |
| `contao:mcp:oauth:rotate-keys` | OAuth-Schlüssel erneuern; alle OAuth-Clients müssen sich neu anmelden |
| `contao:mcp:oauth:cleanup` | abgelaufene Tokens, ungenutzte Clients und alte Aktivität löschen (läuft auch täglich per Contao-Cron) |
| `contao:mcp:license` | Lizenzstatus, Testphase starten, Lizenzschlüssel aktivieren, Nachweis erneuern |
| `contao:mcp:smoke-test` | Tools im Prozess gegen die echte Datenbank aufrufen, räumt Testdaten wieder auf |

## Entwicklung

```bash
ddev start
ddev composer install
ddev exec composer verify          # PHPStan + PHPUnit + ECS
ddev exec -d /var/www/html/instance vendor/bin/contao-console contao:mcp:smoke-test
```

Die lokale Contao-Testinstanz liegt in `instance/` (nicht im Repository) und
bindet das Bundle als Pfad-Repository ein.

## Lizenz, Testphase und Datenschutz (Contao MCP Pro)

Contao MCP Pro (`composer require th-dsgn/contao-mcp-pro`) braucht pro Domain
eine Lizenz. Ohne gültige Lizenz antworten nur die MCP-Tools mit
`license_inactive` und einem Hinweis; Contao, Backend und Frontend laufen
immer weiter, auch wenn der Lizenzserver nicht erreichbar ist.

- **Testphase:** 7 Tage kostenlos, nur mit E-Mail-Adresse, ohne
  Zahlungsdaten. Start im Backend unter **System → MCP-Server → Lizenz** oder
  per `contao:mcp:license trial --email=… --accept-terms`. Sie endet
  automatisch, eine Testphase je Installation und Domain. Ab 3 Tagen vor dem Ende erinnern
  Backend, `site_info` und `health_check` daran.
- **Abo:** 20 € pro Monat oder 200 € pro Jahr je Installation, Agenturpakete für
  5 und 10 Installationen (Preise und Bedingungen: th-dsgn.de/contao-mcp-pro). Nach dem Kauf wird
  dieselbe Lizenz beim nächsten stündlichen Abgleich aktiv. Schlägt eine
  Zahlung fehl, laufen die Tools 7 Tage mit Warnung weiter.
- **Lizenzschlüssel** (`CMCP-XXXX-XXXX-XXXX-XXXX`, im Lizenz-Portal): im
  Lizenz-Tab oder per `contao:mcp:license activate --key=…` eintragen, z. B.
  nach einem Umzug auf einen neuen Server.
- **Domain:** maßgeblich ist die öffentliche Adresse aus der Konfiguration.
  Eine Lizenz gilt für die Domain mit und ohne `www.` sowie für
  `staging.`, `dev.` und `update.` davor.
- **Entwicklungs-Hosts** (`localhost`, `*.localhost`, `*.test`, `*.local`,
  `*.ddev.site`, `*.lndo.site`, `*.docksal.site`, IP-Adressen) sind frei und
  haben keinen Kontakt zum Lizenzserver.
- **Prüfung:** Der Lizenznachweis ist signiert und wird bei jedem Tool-Aufruf
  offline geprüft. Ein Contao-Cron erneuert ihn stündlich; ist der Server
  nicht erreichbar, gilt der vorhandene Nachweis bis zu seinem Ablauf weiter
  (höchstens 35 Tage).

**Welche Daten gehen an den Lizenzserver (`lizenz.th-dsgn.de`)?** Nur Domain, eine zufällige
Installations-ID, die Versionen von Bundle, Contao und PHP, bei der
Testphase die E-Mail-Adresse und bei der Aktivierung der Lizenzschlüssel.
Keine Inhalte, keine Benutzer, keine Zugangsdaten. Die Lizenzdaten liegen in
`var/mcp/license.json` (nur für den Webserver-Benutzer lesbar).

## Lizenz

Proprietär. © th-dsgn

Für die SVG-Bereinigung wird `enshrined/svg-sanitize` (GPL-2.0-or-later)
eingebunden.
