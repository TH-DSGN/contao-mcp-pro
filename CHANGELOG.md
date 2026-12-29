# Changelog

All notable changes to this project are documented in this file. The format
follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the
project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.3.1] - 2026-12-30

### Fixed

- Isotope orders: the net amounts were always 0, because Isotope 3 no longer
  fills their columns. `order_get` and `order_statistics` now return
  `net_total` from the stored tax data (null if there is none) instead of
  `tax_free_total`; `order_get` also lists the taxes.
- `order_get` returns `unit_price` and `total_price` of an item instead of
  `price`, which was the price of all pieces.
- Fields without a database column of their own (virtual fields, Contao 5.7+,
  e.g. `serverPagination` of the gallery or the settings of the Isotope
  elements) can be cleared again: the new empty value was ignored without an
  error. The write tools and `version_restore` now also report their old and
  new values.
- The Isotope tools describe the teaser of a product as plain text; the shop
  shows HTML tags in it as text.

## [1.3.0] - 2026-12-29

### Added

- Isotope eCommerce 3 (`isotope/isotope-core`, Contao 5.7.4 or later):
  `product_list`, `product_get`, `product_create`, `product_update`,
  `product_delete`, `product_variant_list`, `product_variant_create`,
  `product_type_list` and `product_type_get`, with categories, images, prices
  and tiered prices. Product types limit the available fields; the product type
  permissions of users and groups apply. New products are not published unless
  requested, and products that were ordered cannot be deleted.
- Read-only Isotope orders: `order_list`, `order_get` and `order_statistics`.
  Customer data is hidden unless an administrator enables it (back end or
  `contao:mcp:config --order-customer-data=on`); payment data is never returned.
- Versions of Isotope payment methods and shop configurations are not available
  via MCP, they may contain credentials and bank details.
- `site_info` also lists Isotope, news categories, nodes, RockSolid Slider and
  RockSolid Columns.

## [1.2.0] - 2026-12-28

### Added

- Nodes (`terminal42/contao-node`): `node_list`, `node_get`, `node_create`,
  `node_update`, `node_move`, `node_delete`; content elements of nodes with the
  `content_*` tools (`tl_node`). The usage check finds node elements, modules
  and the insert tags `insert_node` and `insert_nodes`.
- RockSolid Slider: `slider_*` and `slide_*` tools, content elements of slides
  (`tl_rocksolid_slide`). The slider permissions of users and groups apply, and
  fields of the licensed version are not available without a license.
- RockSolid Columns: `columns_create` creates a complete multi-column area.
  `content_create` and `content_create_tree` no longer duplicate the stop
  elements the extension adds, and `content_update`, `content_move` and
  `content_delete` warn about incomplete columns.

## [1.1.0] - 2026-12-27

### Added

- Tools of extensions that are not installed are no longer listed or found by
  `tools_search`, which saves context. Calling one still returns
  `extension_not_available` with the missing package; the back end shows it, too.
- Tools `news_category_*` (list, get, create, update, move, delete) for
  `codefog/contao-news_categories`; `news_list` filters by `category_id`.
- News categories, tags and other many-to-many fields of `codefog/contao-haste`
  are shown when reading a record, listed in the changes of a write and found by
  the usage check.
- Tools `entry_language_link_list` and `entry_language_link_set` link news
  items, events and FAQs to their translations
  (`terminal42/contao-changelanguage`).

## [1.0.5] - 2026-12-27

### Fixed

- Fields made of rows (`rowWizard`, e.g. the description list of Contao 5.7+,
  and `multiColumnWizard`) are saved. The tools reported success but stored
  empty rows. Unknown fields and invalid values of a row are rejected, and a
  widget that drops all submitted rows now causes an error instead of data loss.
- Pickers (e.g. news categories, nodes) and tags accept lists. They failed with
  `internal_error`.
- Fields that use the raw request data (e.g. the condition of
  `terminal42/contao-conditionalformfields`) are no longer HTML-encoded, so
  conditions with quotes or comparisons are accepted.
- Files can be written back as returned by the read tools (`{uuid, path}`).

## [1.0.4] - 2026-12-27

### Fixed

- RockSolid Custom Elements: fields with several values (files, pages,
  options, image sizes …) are stored serialized like in the back end form,
  also inside lists. They were stored as JSON arrays, with which the element
  could not be opened in the back end. Both forms are accepted as input. Run
  `contao:migrate` after the update to repair existing elements.
- `health_check` no longer reports OPcache as inactive when the host disables
  `opcache_get_status()` (the Plesk default); it reads the configuration then.

### Changed

- README: a PHP `memory_limit` of at least 256 MB is recommended, also on the
  console; the description of the scope is up to date.

## [1.0.3] - 2026-12-22

### Fixed

- RockSolid Custom Elements: settings a type makes for its `standardField`
  fields (e.g. an optional video file) are respected. Such elements could not
  be created without the file before.
- RockSolid Custom Elements: numeric options (e.g. `"0"` or a number of
  columns) of select, radio and checkbox fields are accepted; `isAssociative`
  is respected, and `rsce_type_get` always lists the option values.

## [1.0.2] - 2026-12-22

### Fixed

- `folder_create` creates folders with the permissions of the back end (0755).
  They were private (0700), so a web server running as another user answered
  requests for files in them with 403. Folders created before this fix keep
  their permissions; correct them once with `chmod 755`.
- Palettes now run the `onpalette` callbacks like the back end form, so
  elements inside an accordion can read and write their section headline
  (`sectionHeadline`). Fields a callback adds without a database column (e.g.
  the permission widget of root records) stay unavailable.
- RockSolid Custom Elements: fields with the input type `standardField`
  (e.g. `text`, `addImage`, `caption`, `playerSRC`) can now be read and
  written as element fields; `rsce_type_get` lists them under
  `standard_fields`, and passing them inside `rsce_data` is rejected with a
  hint.

## [1.0.1] - 2026-12-16

### Changed (Contao MCP Pro)

- Public package without internal files (`.gitattributes`), built by
  `tools/publish-dist.sh` in a separate repository for Packagist.
- README: installation of `th-dsgn/contao-mcp-pro`, also via the Contao Manager.

## [1.0.0] - 2026-12-16

First release of Contao MCP Pro.

### Added (Contao MCP Pro)

- License gate (`SignedLicenseGate`) replacing the `NullLicenseGate`:
  Ed25519-signed tokens checked offline, states `unlicensed`, `development`,
  `trial`, `active`, `past_due`, `free`, `expired`, `revoked` and `invalid`;
  without a valid license the tools answer `license_inactive` with a hint,
  Contao itself is never affected (docs/LICENSE-API.md).
- Domain rules: normalization (punycode, without `www.`), coverage of `www.`
  and the `staging.`, `dev.` and `update.` subdomains, free
  development hosts (localhost, `*.test`, `*.local`, `*.ddev.site`, IP …).
- License file `var/mcp/license.json` (atomic, mode 0600) with instance ID,
  token and instance secret.
- Client for the license server `lizenz.th-dsgn.de` (`/trial`, `/activate`, `/refresh`, 5 s
  timeout, `CONTAO_MCP_LICENSE_URL`), hourly refresh via Contao cron that
  never blocks a request.
- Production public key `prod2027` of lizenz.th-dsgn.de in `PublicKeyring`.
- Command `contao:mcp:license` (status, trial, activate, refresh).
- Back end tab "License": state, days left, free trial with e-mail and terms
  checkbox, license key, links to checkout and customer portal; prices
  (EUR 20 per month or EUR 200 per year per installation, agency packages),
  7-day trial, privacy policy at th-dsgn.de/datenschutz.
- `site_info` and `health_check` show the license state, valid-until date and
  reminders (trial ends within 3 days, payment due, domain mismatch).
- Smoke test section `license` with a key pair generated per run, local
  `tests/Fixtures/fake-license-server.php` for manual tests.

### Added

- Bundle skeleton with Contao Manager plugin for Contao 5.3, 5.7 and 6.0.
- MCP endpoint (Streamable HTTP, JSON responses, sessionless) built on
  `mcp/sdk` 0.10, with a configurable path and `/mcp/healthz`.
- Configuration in `var/mcp/config.json`, written atomically; the endpoint
  stays closed (503) until it has been saved once.
- Personal API tokens (`tl_mcp_token`, stored as SHA-256 hashes, with expiry
  and revocation) and the `contao:mcp:token` command.
- Tool registry with autoconfiguration (`ToolInterface`), fixed error codes
  and the tools `ping` and `site_info`.
- `LicenseGateInterface` with `NullLicenseGate`.
- Commands `contao:mcp:config` and `contao:mcp:smoke-test`.
- DDEV setup, PHPUnit, PHPStan (level 8), Contao ECS and a GitLab CI matrix.
- Stateless `contao_mcp` firewall; every call runs as a Contao back end user
  and is checked by Contao's own voters (page mounts, modules), using
  Contao's priority access decision strategy.
- Permission "Allow MCP access" on back end users and user groups; users
  without it get `mcp_access_denied`.
- Tool `page_list` (site structure in back end order, filters, `root_id`).
- OAuth 2.1 authorization server: authorization code with mandatory PKCE
  (S256), rotating refresh tokens with replay detection, protected resource
  (RFC 9728) and authorization server (RFC 8414) metadata, client ID
  metadata documents with SSRF protection, dynamic client registration only
  while the registration window is open, rate limits, consent page behind
  the Contao back end login.
- Activity log (`tl_mcp_activity`) without contents, purged after 30 days.
- Back end module "MCP server": status, configuration, activity, tools and
  personal API tokens; link from the user list.
- Commands `contao:mcp:debug-permissions`, `contao:mcp:oauth:registration`,
  `contao:mcp:oauth:rotate-keys` and `contao:mcp:oauth:cleanup`; daily
  cleanup cron job.
- Read tools `page_get`, `article_list`, `article_get`, `content_list` and
  `content_get`. Single records use Contao's field names and only the fields
  of the active palette; serialized values, file UUIDs, toggles and dates
  come structured; editorial text is listed in `_untrusted_fields`.
- Read tools `files_list`, `files_search` and `file_get` (file mounts apply,
  UUIDs, metadata per language, image size and important part).
- `search_query` (front end search index, filtered by page mounts) and
  `search_index_status`.
- Central writer (`RecordWriter`): validates values with the back end widgets
  of the DCA, checks voters and field permissions, runs save, onbeforesubmit,
  onsubmit, oncreate and ondelete callbacks in a back end form request,
  stores versions and `tl_undo` entries, logs with the username and
  invalidates cache tags. Dry runs execute inside a rolled-back transaction.
- Writer positions (`first`, `last`, `before`/`after` a sibling) with
  renumbering of the siblings, protection against moving a record into its
  own subtree, and `batch()` for all-or-nothing tree writes.
- Write tools for pages (`page_create`, `page_update`, `page_delete`,
  `page_move`, `pages_create_tree`), articles (`article_create`,
  `article_update`, `article_delete`, `article_move`) and content elements
  (`content_create`, `content_update`, `content_delete`, `content_move`,
  `content_patch`, `content_create_tree`), all with `dry_run`.
- Smoke test section `write tools` (administrator and restricted editor with
  element types and create/update/delete permissions).
- File write tools: `file_upload` (base64, in parts of up to 4 MB with
  `upload_id`, or from a public HTTPS URL with redirect and size checks),
  `folder_create`, `file_move`, `file_rename`, `file_delete` (permanent, with
  a dry-run listing), `file_meta_update`, `file_important_part` and
  `dbafs_sync`. Uploads follow the back end: allowed file types, maximum
  size, scaling of large images, file operation permissions and file mounts;
  contents must match the extension and must not contain scripts. SVG images
  are sanitized with `enshrined/svg-sanitize` (new dependency, GPL-2.0+).
- Smoke test section `file write tools` (administrator, editor with file
  mount, user without the files module).
- Generic tools for Contao tables (`Tool/Entity`): list (SQL filters, search,
  paging, per-record voter check), get, create, update and delete through
  the central writer, described by an `EntityDefinition` per table.
- Calendar tools (`contao/calendar-bundle`): `calendar_list`, `calendar_get`,
  `calendar_create`, `calendar_update`, `event_list` (date range including
  recurring events), `event_get`, `event_create`, `event_update`,
  `event_delete`. Without the bundle they return `extension_not_available`.
- Smoke test section `calendars and events` (administrator, editor with one
  calendar, user without the calendar module).
- News tools (`contao/news-bundle`): `news_archive_list`, `news_archive_get`,
  `news_archive_create`, `news_archive_update`, `news_archive_delete`,
  `news_list` (date range), `news_get`, `news_create`, `news_update`,
  `news_delete`.
- FAQ tools (`contao/faq-bundle`): `faq_category_list`, `faq_category_get`,
  `faq_category_create`, `faq_category_update`, `faq_category_delete`,
  `faq_list`, `faq_get`, `faq_create` (with position), `faq_update`,
  `faq_delete`.
- Smoke test section `news and FAQ`.
- Form tools: `form_list`, `form_get`, `form_create`, `form_update`,
  `form_delete`, `form_field_list`, `form_field_get`, `form_field_create`
  (with position), `form_field_update`, `form_field_delete`.
- `form_duplicate`: copies a form with its fields like the back end copy
  (without `doNotCopy` and unique fields), all-or-nothing.
- `form_field_sort`: puts all fields of a form into a new order.
- `form_test`: validates sample input with the front end form widgets and
  shows the Notification Center tokens, the connected notification, e-mail,
  storage and redirect. Sends, stores and redirects nothing.
- Smoke test section `forms`.
- Member tools: `member_list` (filter by group), `member_get`, `member_create`,
  `member_update`, `member_delete`, `member_group_list`, `member_group_get`,
  `member_group_create`, `member_group_update`, `member_group_delete`.
  Passwords and two-factor data are never read or set.
- Newsletter tools (`contao/newsletter-bundle`): `newsletter_channel_*`,
  `newsletter_*` and `newsletter_recipient_*` with list, get, create, update
  and delete. Nothing is sent; sending stays a manual back end action.
- Comment tools (`contao/comments-bundle`): `comment_list`, `comment_get`,
  `comment_update` (approve, reply) and `comment_delete`, limited to comments
  on records the user may edit (Contao 5.3: asks the tl_comments DCA class).
- The writer skips the DCA callbacks of `tl_comments` that send notification
  e-mails to subscribers and authors.
- Smoke test section `members, newsletter and comments`.
- SEO tools: `seo_audit` (missing, too short or too long descriptions, long
  and duplicate titles per website, noindex pages, custom canonical links,
  websites with canonical links disabled) and `seo_update_bulk` (page title,
  description, robots and canonical link of up to 100 pages in one
  transaction; nothing is saved if one page fails).
- Redirect tools: `redirect_list`, `redirect_create`, `redirect_update`,
  `redirect_delete` and `redirect_check` (loops, chains, redirects to
  themselves, duplicate sources, empty targets). Redirects are URL rewrites
  of `terminal42/contao-url-rewrite` if installed, otherwise hidden redirect
  pages in the site structure (301/303). The URL rewrite bundle does not
  support Contao 6.0 yet; there the redirect pages are used.
- Page paths of the tools match the front end URLs (prefix, suffix, start page
  as `/`).
- Smoke test section `SEO and redirects`; the CI installs the URL rewrite
  bundle in the smoke job except on Contao 6.0.
- Notification Center gateway tools (`terminal42/notification_center` 2.x):
  `nc_gateway_list`, `nc_gateway_get`, `nc_gateway_create`,
  `nc_gateway_update` and `nc_mailer_transports_list` (transport names and
  senders only, never DSNs). Not available on Contao 6.0 yet.
- Notification tools: `nc_notification_list`, `nc_notification_get` (with
  messages, gateways and languages), `nc_notification_create`,
  `nc_notification_update`, `nc_notification_delete` (refused while a form or
  module uses the notification), `nc_message_create`, `nc_message_update`,
  `nc_message_delete`, `nc_language_upsert` (recipients, sender, CC/BCC,
  Reply-To, subject, bodies, attachments per language) and `nc_tokens_list`
  (notification types and their simple tokens per field context). Messages and
  languages use the fields of their gateway type, as in the back end.
- `nc_send_test`: sends a notification as a test e-mail, only to the test
  address of the MCP configuration and only with `confirm: true`. Every
  recipient, CC and BCC is replaced at mailer level, queued e-mails are sent
  directly instead of being queued, and the subject gets `[TEST]`.
- `form_test` shows the number of published messages of the connected
  notification and points to `nc_send_test` with the returned tokens.
- `nc_notification_delete` answers with `blocked_by_usage` when a form or
  module uses the notification and names them; `nc_notification_get` lists
  them in `used_by`. The tool description asks the client to name these to
  the user and to remove the notification from them only after the user
  agreed.
- Read-only form submission tools for `terminal42/contao-leads`: `lead_list`
  (filter by form or by text in the values) and `lead_get` (values with field
  and option labels, marked as untrusted). Not available on Contao 6.0 yet.
- Language link tools for `terminal42/contao-changelanguage`:
  `page_language_link_list` (language versions of a page and the languages
  still missing) and `page_language_link_set` (link a page to its counterpart
  in the fallback language, or remove the link), with the extension's own
  duplicate check.
- RockSolid Custom Elements: `rsce_type_list` and `rsce_type_get` (fields,
  options and list limits of an element type). `content_create`,
  `content_update` and `content_get` handle `rsce_data` as an object, checked
  against the element configuration and stored like the back end does
  (sanitized HTML, file UUIDs, empty lists).
- DCA adjusters (`DcaAdjusterInterface`): extensions that build palettes only
  in the back end form can be prepared for MCP writes; they never run outside
  of MCP calls.
- Smoke test section `Notification Center`; the CI also installs
  `terminal42/contao-leads` (not on Contao 6.0), RSCE and ChangeLanguage.

- Usage check: `usage_find` lists what still points to a record or file
  (reference fields derived from the DCA including extensions, the modules
  of a layout, Notification Center links, image sizes, insert tags by ID or
  alias, file paths in texts, and paths in style sheets, scripts and
  templates). References among records that are deleted together, history
  tables and user permission settings are ignored.
- All delete tools, `file_move` and `file_rename` are refused with
  `blocked_by_usage` while something would break, name the usages and ask
  the client to check with the user first. `ignore_references: true` goes
  ahead anyway and is logged. Moving or renaming a file only checks paths,
  because references by UUID follow the file.
- Layout tools: `theme_*`, `layout_*` (front end modules per section),
  `module_*`, `image_size_*` and `image_size_item_*` (breakpoints), each with
  list, get, create, update and delete. Permissions as in the back end: the
  themes module plus the theme permissions "Page layouts", "Front end
  modules" and "Image sizes" and the allowed module types. Deleting a used
  layout, module, image size or theme is refused with `blocked_by_usage`.
- Smoke test section `themes`.
- Template tools: `template_list` (custom templates or all, with
  identifiers and inheritance), `template_get`, `template_write` (syntax check
  for Twig and PHP, backup of the previous version, refreshes the template
  hierarchy and the Twig cache), `template_rename` (refused with
  `blocked_by_usage` while records or other templates use the identifier and
  no other template takes its place), `template_backup_list` and
  `template_backup_restore`. Only administrators may change templates
  (templates contain code); reading follows the back end (Twig templates for
  administrators like the template studio, PHP templates also for users of
  the module "Templates" in Contao 5.3 and 5.7). Contao 6 has no PHP
  templates.
- Tools `version_list` and `version_restore`: list the stored versions of a
  record with the changed fields and restore one like the version menu of
  the back end (`dry_run`, onrestore_version callbacks, cache invalidation).
- Tool `cache_clear`: the purge jobs of the module "Maintenance" that only
  delete regenerated data (shared page cache, scripts, images, previews,
  temporary files); tables such as versions or the system log are not
  offered.
- Tool `insert_tags_list`: the registered insert tags and flags with usage
  notes for the core tags.
- Tools `health_check` (database, migrations, schema, cron, environment, PHP,
  disk space, administrator e-mail, MCP endpoint) and `installed_bundles`,
  both for administrators only.
- Lazy mode (back end setting or `contao:mcp:config --lazy-mode=on`):
  `tools/list` only lists the base tools and the meta tools `tools_search`,
  `tool_describe` and `tool_call`; `tool_call` checks the arguments against
  the schema of the tool and returns its result and errors unchanged.
  Disabled tools stay unreachable. The names of the meta tools are
  reserved.
- `usage_find` with `template`: records with the template as custom template
  and templates that extend or include it.
- Smoke test section `templates`.

### Changed

- The OAuth consent page has an "Other user?" button: it logs out of the back
  end and returns to the consent page through the login, so a connector can
  be connected with a different user than the one signed in.

- New records: a mandatory field stays optional when its
  `attributes_callback` makes it optional (e.g. the page template of classic
  layouts in Contao 5.7+), and the final permission check sees the passed
  type instead of the DCA default (editors with limited module types).

- Date and time fields are returned like the back end form shows them:
  `rgxp: date` as `2026-12-31`, `rgxp: time` as `18:00`; date/time fields
  stay ISO 8601.
- Writing a record with an unknown type (e.g. a content element or form
  field type) returns `validation_failed` with "Unknown type" instead of a
  misleading `field_not_allowed` for the first field.

### Fixed

- Cache invalidation for tables without a list mode (e.g. `tl_files`) no
  longer reads the missing mode; Contao 5.3 uses the FOSHttpCache manager.
- `page_preview`: renders a page in a sub-request with the front end preview
  of the calling user (unpublished pages, articles and elements included) and
  returns it as text.
- Smoke test section `pages` (administrator, restricted editor, MCP access).
