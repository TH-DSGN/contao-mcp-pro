# Contao MCP Pro

Turns a Contao installation into an **MCP server** (Model Context Protocol).
Claude and other MCP clients can read and edit the site's content and
structure – always with the permissions of a Contao back end user.

Deutsche Version: [README.md](README.md)

> **Scope:** pages, articles, content elements, files, calendars, news, FAQ,
> forms, members, newsletters, comments, SEO and redirects can be read and
> written, as well as themes, layouts, modules, image sizes and templates. Plus
> search and page preview, versions and health check, Notification Center,
> Leads (read only), RockSolid Custom Elements and ChangeLanguage. Sign in with
> OAuth 2.1 (Claude connectors) or personal API tokens, manage everything in
> the "MCP server" back end module.

## Requirements

- Contao 5.3 LTS, 5.7 LTS or 6.0
- PHP 8.2 or newer, `memory_limit` of at least 256 MB recommended (on the
  console, too; with 128 MB `cache:clear` may fail with many extensions)
- MySQL ≥ 8.0 or MariaDB ≥ 10.6
- HTTPS in production

## Installation

```bash
composer require th-dsgn/contao-mcp-pro
vendor/bin/contao-console contao:migrate
```

Or search for `th-dsgn/contao-mcp-pro` in the Contao Manager and install it.

## Setup

The endpoint is closed by default and answers `503` until the configuration
has been saved once, in the back end under **System → MCP server →
Configuration** (administrators only) or on the console:

```bash
vendor/bin/contao-console contao:mcp:config --backend-url=https://www.example.com --auth-mode=oauth --save
```

| Setting | Meaning |
| --- | --- |
| Public URL (`--backend-url`) | Base URL of the installation. OAuth URLs are built from it, never from the request. Required for OAuth. |
| Path (`--path`) | Endpoint path, default `/mcp`. Clear the Symfony cache in prod after changing it. |
| Authentication (`--auth-mode`) | `oauth` (OAuth 2.1 and API tokens, recommended), `token` (API tokens only) or `none` (local development, loopback only). |
| Lazy mode (`--lazy-mode=on`) | `tools/list` only lists the base tools and `tools_search`, `tool_describe`, `tool_call`; the client looks up the other tools when needed. Saves context in clients with many tools. Disabled tools stay unreachable. |
| Customer data in orders (`--order-customer-data=on`) | Isotope only: show names, addresses, e-mail addresses and notes of customers in `order_get`. Default: off. Payment data is never returned. |

The configuration is stored in `var/mcp/config.json`, the OAuth keys in
`var/mcp/oauth-keys.json` (mode 0600, created on first use).

## Permissions

Every call runs as a Contao back end user and sees exactly what that user
sees in the back end (modules, page mounts, field permissions).
Administrators may always use the MCP server; everybody else needs the
**"Allow MCP access"** permission on the user or one of their groups.

`contao:mcp:debug-permissions <user> [tool] --table=tl_page --id=4` explains
why a call is allowed or denied.

## Tools

| Area | Tools |
| --- | --- |
| System | `ping`, `site_info`, `health_check`, `installed_bundles` (both administrators only) |
| Lazy mode | `tools_search`, `tool_describe`, `tool_call` (only with lazy mode switched on) |
| Pages | `page_list`, `page_get`, `page_create`, `page_update`, `page_delete`, `page_move`, `pages_create_tree`, `page_preview` |
| Articles | `article_list`, `article_get`, `article_create`, `article_update`, `article_delete`, `article_move` |
| Content elements | `content_list`, `content_get`, `content_create`, `content_update`, `content_delete`, `content_move`, `content_patch`, `content_create_tree` |
| Files | `files_list`, `files_search`, `file_get`, `file_upload`, `folder_create`, `file_move`, `file_rename`, `file_delete`, `file_meta_update`, `file_important_part`, `dbafs_sync` |
| Search | `search_query`, `search_index_status` |
| Calendars | `calendar_list`, `calendar_get`, `calendar_create`, `calendar_update`, `event_list`, `event_get`, `event_create`, `event_update`, `event_delete` |
| News | `news_archive_list`, `news_archive_get`, `news_archive_create`, `news_archive_update`, `news_archive_delete`, `news_list`, `news_get`, `news_create`, `news_update`, `news_delete` |
| FAQ | `faq_category_list`, `faq_category_get`, `faq_category_create`, `faq_category_update`, `faq_category_delete`, `faq_list`, `faq_get`, `faq_create`, `faq_update`, `faq_delete` |
| Forms | `form_list`, `form_get`, `form_create`, `form_update`, `form_delete`, `form_duplicate`, `form_test`, `form_field_list`, `form_field_get`, `form_field_create`, `form_field_update`, `form_field_delete`, `form_field_sort` |
| Members | `member_list`, `member_get`, `member_create`, `member_update`, `member_delete`, `member_group_list`, `member_group_get`, `member_group_create`, `member_group_update`, `member_group_delete` |
| Newsletters | `newsletter_channel_list`, `newsletter_channel_get`, `newsletter_channel_create`, `newsletter_channel_update`, `newsletter_channel_delete`, `newsletter_list`, `newsletter_get`, `newsletter_create`, `newsletter_update`, `newsletter_delete`, `newsletter_recipient_list`, `newsletter_recipient_get`, `newsletter_recipient_create`, `newsletter_recipient_update`, `newsletter_recipient_delete` |
| Comments | `comment_list`, `comment_get`, `comment_update`, `comment_delete` |
| Layout | `theme_list`, `theme_get`, `theme_create`, `theme_update`, `theme_delete`, `layout_list`, `layout_get`, `layout_create`, `layout_update`, `layout_delete`, `module_list`, `module_get`, `module_create`, `module_update`, `module_delete`, `image_size_list`, `image_size_get`, `image_size_create`, `image_size_update`, `image_size_delete`, `image_size_item_list`, `image_size_item_get`, `image_size_item_create`, `image_size_item_update`, `image_size_item_delete` |
| Templates | `template_list`, `template_get`, `template_write`, `template_rename`, `template_backup_list`, `template_backup_restore` |
| Maintenance | `version_list`, `version_restore`, `cache_clear` (module "Maintenance"), `insert_tags_list` |
| Usage check | `usage_find` (all delete tools, `file_move` and `file_rename` are refused with `blocked_by_usage` while something still points to the record or file) |
| SEO | `seo_audit`, `seo_update_bulk` |
| Redirects | `redirect_list`, `redirect_create`, `redirect_update`, `redirect_delete`, `redirect_check` |
| Notification Center | `nc_gateway_list`, `nc_gateway_get`, `nc_gateway_create`, `nc_gateway_update`, `nc_mailer_transports_list`, `nc_notification_list`, `nc_notification_get`, `nc_notification_create`, `nc_notification_update`, `nc_notification_delete`, `nc_message_create`, `nc_message_update`, `nc_message_delete`, `nc_language_upsert`, `nc_tokens_list`, `nc_send_test` |
| Leads | `lead_list`, `lead_get` |
| RockSolid Custom Elements | `rsce_type_list`, `rsce_type_get` (data via `content_create`/`content_update`) |
| ChangeLanguage | `page_language_link_list`, `page_language_link_set` |

Writes work like the back end: DCA validation, callbacks, versions, system
log with the real user name and cache invalidation. Deleted pages, articles
and elements go to **Restore** (`tl_undo`). Every write tool supports
`dry_run: true`, which only shows the planned changes.

**Deleting files is permanent**, as in the back end. Uploads check the
allowed file types, maximum size and image dimensions from the system
settings, whether the contents match the extension, and remove scripts from
SVG images.

Calendars, news, FAQ, newsletters and comments are optional Contao bundles.
Without them their tools are not listed.

**No e-mails are sent**, with one exception: `nc_send_test`, see below.
Newsletters can be created and edited, but only sent in the back end. `form_test` checks a form with sample input and shows what a
submission would do (e-mail, notification, storing, redirect) without doing
it. Replies to comments do not trigger notifications. Member passwords can
neither be read nor set.

**Nothing breaks silently:** delete tools, `file_move` and `file_rename`
refuse with `blocked_by_usage` while other records, insert tags, modules or
layouts point to the target, and name them. `usage_find` shows them up
front. Only administrators may change templates (they contain code); every
change first stores a backup in `var/mcp/template-backups/`, which
`template_backup_restore` brings back. `version_restore` restores an earlier
version of a record like the version menu of the back end; for users and
members (passwords) only the back end can do that. `cache_clear` only clears
caches Contao regenerates, never versions, the system log or the search
index.

**Redirects** are stored as URL rewrites of
[terminal42/contao-url-rewrite](https://github.com/terminal42/contao-url-rewrite)
if it is installed (status codes 301, 302, 303, 307, 410), otherwise as
hidden redirect pages in the site structure (301 or 303). The URL rewrite
bundle does not support Contao 6.0 yet; there redirect pages are always used.
`redirect_check` finds loops, chains, redirects to themselves and duplicate
sources.

### Notification Center and extensions

The tools for [Notification Center](https://github.com/terminal42/contao-notification_center)
(2.0 or later), [Leads](https://github.com/terminal42/contao-leads),
[RockSolid Custom Elements](https://github.com/madeyourday/contao-rocksolid-custom-elements),
[ChangeLanguage](https://github.com/terminal42/contao-changelanguage),
[news categories](https://github.com/codefog/contao-news_categories),
[nodes](https://github.com/terminal42/contao-node),
[RockSolid Slider](https://github.com/madeyourday/contao-rocksolid-slider),
[RockSolid Columns](https://github.com/madeyourday/contao-rocksolid-columns) and
[Isotope eCommerce](https://github.com/isotope/core) (3.x, Contao 5.7.4 or later) are only
listed if the package is installed. A direct call without it returns
`extension_not_available` and names the package. Notification Center, URL
rewrites, Leads, news categories, nodes and Isotope do not support Contao 6.0
yet.

- **Nodes:** create, change, move and delete reusable content blocks and
  folders (`node_*`). The `content_*` tools maintain their content with
  `parent_table: tl_node`.
- **Sliders:** sliders made of pictures or of single slides (`slider_*`,
  `slide_*`); content of a slide with `parent_table: tl_rocksolid_slide`. The
  slider permissions of the users apply; fields of the licensed slider version
  are locked without a license.
- **Columns:** `columns_create` creates a multi-column area with its content
  and sets the start and stop elements itself. The other tools prevent
  duplicate stop elements and warn about incomplete columns.
- **Shop (Isotope):** create, change and delete products and variants
  (`product_*`) with categories, images, prices and tiered prices.
  `product_type_get` lists the fields of a product type. The allowed product
  types of the users apply. New products stay unpublished, and ordered products
  cannot be deleted.
- **Orders (Isotope):** read only (`order_list`, `order_get`), plus the revenue
  of a period (`order_statistics`). Customer data is hidden until an
  administrator enables it. Payment data is never returned.
- **News categories:** create, change, move and delete them; `news_get` shows
  categories and tags, `news_update` assigns them.
- **Languages:** link pages (`page_language_link_*`) and news, events and FAQs
  (`entry_language_link_*`) to their translations.
- **Notifications:** gateways, notifications, messages and languages
  (recipients, subject, text with simple tokens) can be set up entirely in
  the chat. `nc_tokens_list` lists the tokens of a notification type, e.g.
  `##form_email##` for forms. `nc_notification_delete` is refused
  (`blocked_by_usage`) while a form or module uses the notification. Mailer
  transport credentials are never returned.
- **Test send:** `nc_send_test` is the only tool that sends e-mails. It needs
  `confirm: true` and a **test address** under **System → MCP server →
  Configuration**. All recipients (including CC and BCC) are replaced by the
  test address and the subject starts with "[TEST]". Without a test address
  nothing is sent. Every test send is written to the system log.
- **Leads:** `lead_list` and `lead_get` show stored form submissions read
  only, with field and option labels. Only users who may edit the form see
  its submissions. The values are marked as untrusted (`_untrusted_fields`).
- **RockSolid Custom Elements:** `rsce_type_get` describes the fields of a
  custom element type. The values are an object in the `rsce_data` field of
  `content_create`, `content_update` and `content_get`; they are checked
  against the element configuration and stored like the back end does
  (sanitized HTML, files as UUIDs). `rsce_data` always replaces the whole
  data.
- **ChangeLanguage:** `page_language_link_list` shows the language versions
  of a page and the missing languages. `page_language_link_set` links a page
  to its counterpart in the fallback language root (or removes the link with
  `main_page_id: 0`).

### Permissions for editors

Editors need the same permissions as in the back end, set on their group:
modules (including notifications, gateways and leads) and page mounts, allowed calendars, news archives, FAQ categories,
forms and newsletter channels (in Contao 5.3 with their create and delete
permissions), page permissions (chmod), **allowed fields** for
every field to be written (e.g. `tl_content::text`, `tl_files::meta`,
`tl_content::rsce_data` for RSCE data, `tl_page::languageMain` for language
links),
**allowed content elements**, from Contao 5.7 on **create/update/delete** per
table, file mounts and **file operations**. Articles can only be created on
pages whose layout has a main column.

## Connect Claude (custom connector)

1. Set authentication to `oauth` and enter the public URL.
2. In Claude, add a custom connector with the MCP URL, e.g.
   `https://www.example.com/mcp`. No registration is needed.
3. Claude redirects to the Contao login. After signing in, a consent page
   shows the application, publisher, redirect target and user.

Connected clients are listed under **MCP server → Status** and can be revoked
there. Older MCP clients without client ID metadata documents need dynamic
registration: open the registration window (15 minutes) in the status tab.

## API tokens (Claude Code, scripts, CI)

In the back end under **MCP server → API tokens**, from the user list, or on
the console:

```bash
vendor/bin/contao-console contao:mcp:token create --user=admin --name="Claude Code" --days=90
vendor/bin/contao-console contao:mcp:token list
vendor/bin/contao-console contao:mcp:token revoke --id=3
```

The token is shown exactly once and stored as a hash only.

```bash
claude mcp add --transport http contao https://www.example.com/mcp --header "Authorization: Bearer cmcp_…"
```

Behind a reverse proxy (e.g. nginx in front of Apache), configure the
trusted proxies (`TRUSTED_PROXIES`). Otherwise the rate limits of the OAuth
endpoints apply to all users together.

## Activity

**MCP server → Activity** lists tool calls (user, client, tool, result,
duration), users without MCP permission and rejected sign-ins. No contents
are stored; IP addresses are shortened and only stored for rejected sign-ins.
Entries are deleted after 30 days.

## Console commands

| Command | Purpose |
| --- | --- |
| `contao:mcp:config` | Show and change the configuration |
| `contao:mcp:token` | Create, list and revoke API tokens |
| `contao:mcp:debug-permissions` | Explain why a call is allowed or denied |
| `contao:mcp:oauth:registration` | Open or close the dynamic client registration window |
| `contao:mcp:oauth:rotate-keys` | Replace the OAuth keys; all OAuth clients have to authorize again |
| `contao:mcp:oauth:cleanup` | Remove expired tokens, unused clients and old activity (also runs daily via Contao's cron) |
| `contao:mcp:license` | License state, start the trial, activate a license key, renew the proof |
| `contao:mcp:smoke-test` | Call the tools in process against the real database, removes its test data |

## Health check

`GET /mcp/healthz` answers `{"status":"ok"}` without authentication and
reveals no internals.

## Shared hosting: Authorization header

Some hosts (Apache with CGI/FastCGI) strip the `Authorization` header. Add
this to `public/.htaccess`:

```apache
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

## License, trial and privacy (Contao MCP Pro)

Contao MCP Pro (`composer require th-dsgn/contao-mcp-pro`) needs one license
per domain. Without a valid license only the MCP tools answer with
`license_inactive` and a hint; Contao, back end and front end always keep
working, also when the license server cannot be reached.

- **Trial:** 7 days for free, e-mail address only, no payment details. Start
  it in the back end under **System → MCP server → License** or with
  `contao:mcp:license trial --email=… --accept-terms`. It ends automatically,
  one trial per installation and domain. From 3 days before the end, the back end,
  `site_info` and `health_check` remind you.
- **Subscription:** EUR 20 per month or EUR 200 per year per installation,
  agency packages for 5 and 10 installations (prices and terms:
  th-dsgn.de/contao-mcp-pro). After the
  purchase the same license becomes active with the next hourly check. If a
  payment fails, the tools keep running with a warning for 7 days.
- **License key** (`CMCP-XXXX-XXXX-XXXX-XXXX`, in the license portal): enter
  it in the license tab or with `contao:mcp:license activate --key=…`, e.g.
  after moving to a new server.
- **Domain:** the public address of the configuration counts. A license
  covers the domain with and without `www.` and the `staging.`, `dev.` and
  `update.` subdomains.
- **Development hosts** (`localhost`, `*.localhost`, `*.test`, `*.local`,
  `*.ddev.site`, `*.lndo.site`, `*.docksal.site`, IP addresses) are free and
  never contact the license server.
- **Checks:** the license proof is signed and checked offline on every tool
  call. A Contao cron job renews it every hour; if the server is down, the
  existing proof stays valid until it expires (35 days at most).

**Which data goes to the license server (`lizenz.th-dsgn.de`)?** Only the domain, a random
installation ID, the versions of the bundle, Contao and PHP, the e-mail
address when starting the trial and the license key when activating it. No
content, no users, no credentials. The license data is stored in
`var/mcp/license.json` (readable by the web server user only).

## License

Proprietary. © th-dsgn

SVG sanitizing uses `enshrined/svg-sanitize` (GPL-2.0-or-later).
