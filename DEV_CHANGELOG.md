# Developer Changelog

Internal changelog with full technical details. **Not included in release zips.**

---

## [1.4.50] - 2026-12-14

### Security hardening

- `FileLogger::purge_credential_logs()` removes `uploads/ghl-crm-logs` logs and `syncly-logs/oauth-*` once per site. New log names carry a keyed suffix, and `cleanup_old_logs()` now runs on `syncly_cleanup_database`.
- `Restrictions` no longer depends on connection verification; `the_content` is skipped only for the queried post.
- `AccountGuard` blocks inbound email changes and deletion for privileged users, and protected meta keys.
- `SettingsRepository` writes AES-256-GCM (`syncly2:` prefix) and still reads the old CBC and plaintext values.
- REST client IP comes from `REMOTE_ADDR` (filterable). Auto-login logs out only after a token validates.
- Guest shortcode fields are allowlisted; GoHighLevel names are escaped or stripped before admin scripts render them.

### Validation

- Local PHP 8.5 PHPUnit passed (183 tests, 34,624 assertions). No new tests were added. PHP 7.4 through 8.4 run in CI.

---

## [1.4.49] - 2026-11-07

### Direct outbound sync

- `QueueManager::add_to_queue()` tries `QueueProcessor::execute_sync()` in the originating request when `SYNCLY_DIRECT_SYNC` is true, after checking older work, connection health, the per-object lease, and the rate limiter. A successful call writes a completed record to preserve queue IDs and success hooks; unsuccessful or deferred calls retain the pending queue path.
- Dependency IDs are included before duplicate detection, so follow-up tasks keep their parent reference. A same-request nested direct call can reuse its own per-object lease while another request remains excluded.
- `UserMetaSync` combines pending and family tags into one follow-up, clears the pending markers before recursive success hooks, and stores the parent tag state before the follow-up can update it. Pending markers are restored if dispatch cannot be persisted.
- `UserHooks` exposes `syncly_user_register_tags` to include known tags in the first contact payload. The Sync Logs screen reports direct mode and its queue fallback.

### Validation

- User reported successful live testing of the direct path. Local PHP 8.5 PHPUnit passed (183 tests, 34,624 assertions); `composer validate --strict --no-check-publish`, `composer lint`, and `git diff --check` passed. The release workflow's terms and privacy URLs returned HTTP 200. PHP 7.4 through 8.4 checks remain for CI after the candidate is pushed.

---

## [1.4.48] - 2026-10-23

### Fixed

- Added `Client::normalize_response_headers()` and routed the three `wp_remote_retrieve_headers()` call sites in `Client::request()` through it. WordPress can return either a `WpOrg\Requests\Utility\CaseInsensitiveDictionary` or a plain array; calling `getAll()` on the array shape caused a fatal error that surfaced from the manual queue runner as `A fatal error occurred while processing the queue: Call to a member function getAll() on array`.
- Added `ReliabilityTest::test_response_headers_are_normalized_for_array_and_dictionary_shapes()` covering dictionary, array, and unexpected scalar inputs.

### Documentation

- Refreshed `readme.txt` description, FAQs, Screenshots, and Upgrade Notice copy; retained `Tested up to: 7.1` and external service disclosures.
- Bumped `syncly.php` header and `SYNCLY_VERSION`, `readme.txt` stable tag, and the `README.md` version badge to 1.4.48.

### Validation

- `composer lint` passes.
- Focused ReliabilityTest run: 3 tests, 12 assertions passed on PHP 8.5.11.

---

## [1.4.47] - 2026-10-10

### OAuth reliability

- Added `OAuthFailure` for nested response normalization, safe error categories/messages, persistent backoff policy, and legacy queue authentication-error classification.
- Added `OptionMutex` for atomic option leases, conditional expired-owner replacement, ownership-safe release, and acquisition after stale cached lock deletion.
- Added `RecurringSchedule` for serialized version-3 migrations, exact hook/args/group checks, unique Action Scheduler recurring jobs, and WP-Cron fallback.
- Added encrypted `syncly_oauth_state` bundle storage with lazy legacy migration and revision-checked conditional SQL updates. General settings writes cannot replace OAuth-owned fields; encryption failure no longer falls back to plaintext writes.
- Reworked Client refresh, authorization-code exchange, token persistence, disconnect, circuit gating, scheduled refresh registration, notices, and Site Health. Refresh requests supply request ID, plugin version, and circuit-state headers.
- Routed OAuthHandler silent reconnect through Client refresh and removed direct proxy refresh/reconnect fallback. Callback metadata no longer rewrites token fields.
- Gated QueueManager processing on OAuth health/backoff and retained recoverable authentication-blocked items.
- OAuth proxy repository was unavailable: central idempotency, response replay, and proxy observability were not changed.

### Validation

- Full suites passed on PHP 7.4 and PHP 8.5: 173 tests and 34,584 assertions per runtime before the release metadata update.
- PHP syntax, Composer metadata, whitespace, and coding-standard checks for the new helper classes and regression file passed.
- Concurrency tests use simulated workers; no production database or live OAuth endpoints were exercised.

---

## [1.4.46] - 2026-10-09

### Documentation

- Reworked `readme.txt`: replaced the keyword-stuffed "Searched for any of these?" section with natural prose, updated the short description, added FAQ entries (free vs Pro, privacy/data protection, rate limits, WP Fusion migration), and added an Upgrade Notice and the 1.4.46 changelog entry.
- `README.md`: converted the WordPress.org-style header to Markdown, added a Free vs Pro callout, marked WooCommerce/LearnDash/custom objects as Pro, corrected the architecture tree, and replaced the personal security email with GitHub Security Advisories.
- `FEATURES-AND-BENEFITS.md`: reframed the stale header (1.3.15 / 10 tags) as an internal-only document to prevent accidental WordPress.org submission.
- `syncly.php`: switched Plugin URI and Author URI to HTTPS; bumped `SYNCLY_VERSION` to 1.4.46.

### Validation

- `php -l` clean; readme `Tested up to: 7.1` and external service URLs unchanged and present.
- No runtime code paths modified.

---

## [1.4.45] - 2026-10-01

### Added

- Added WPForms Lite and Pro integration with per-form standard/custom contact field mapping, contact tags, and update-or-skip behavior.
- Added shared upgrade messaging for the Syncly Pro WPForms automation toolkit and a new directory screenshot.

### Fixed

- Centralized WPForms assets and bundled Select2 dependencies in AssetsManager; dropdowns now work inside the builder and initialize after delayed panel rendering.
- Corrected WPForms submission argument handling and processed field values.
- Preserved distinct queued submissions for the same form and added dependent note, delay, and workflow support for Syncly Pro.
- Fixed the dashboard manual-sync click handler when controls render after document ready.

### Validation

- Live form 815 testing confirmed conditional exclusion, delayed contact delivery, tags, notes, and successful workflow enrollment; test settings were restored.
- Added regression coverage for WPForms settings, field processing, rule operators, queue dependencies, and workflow idempotency.

---

## [1.4.44] - 2026-09-30

### Meta Filter Unlimited Results & Array Parsing

**File**: `src/Core/SettingsManager.php`

- Removed `LIMIT 100` from `handle_get_user_meta_keys()` and `handle_get_user_meta_values()`.
- Unpacked serialized arrays in `handle_get_user_meta_values()` so each nested scalar option is returned individually in the values multiselect.

---

## [1.4.43] - 2026-09-30

### Minified Assets & User Meta Filter Fix

**Files**: `assets/admin/js/tools.js`, `assets/admin/js/tools.min.js`, `assets/admin/css/sync-logs.css`, `assets/admin/css/sync-logs.min.css`, `.github/workflows/release.yml`, and all `assets/**/*.min.{js,css}`

- Fixed stale `tools.min.js` which lacked `initMetaKeySelect2()` and `initMetaValueSelect2()`, causing `#bulk-sync-meta-key` and `#bulk-sync-meta-value` to fail initialization in production mode (`SCRIPT_DEBUG` false).
- Added `width: '100%'` to select2 configs in `tools.js` to ensure proper layout sizing.
- Fixed unclosed CSS rule in `assets/admin/css/sync-logs.css`.
- Recompiled all JS and CSS minified bundles via `terser` and `cleancss`.
- Added Node.js + Terser/CleanCSS build step to `deploy-wporg` in `.github/workflows/release.yml` so production SVN deployment always receives clean compiled minified assets.

---

## [1.4.42] - 2026-09-30

### Form auto-fill post-submission redirect 404

**File**: `src/Integrations/Forms/FormSettings.php`

- GHL form redirects echo auto-fill data as query args. `name` is a WP public query var, so `/?name=Jane+Doe` 404s. `FormSettings::strip_autofill_query_conflicts()` unsets `name` on `parse_request` when `email` is also present (the auto-fill payload signature), so a lone `?name=slug` permalink is left alone.

---

## [1.4.39] - 2026-08-30

### Per-user Simple/Advanced display mode

**Files**: `src/Core/UiModeManager.php` (new), `assets/admin/css/ui-mode.css` (new), `assets/admin/js/ui-mode.js` (new), `src/Core/Loader.php` (component registration), `src/Core/MenuManager.php`, `src/Core/AssetsManager.php`, `src/Core/Settings/AjaxHandler.php`, `templates/admin/spa-app.php`, `templates/admin/settings.php`, tests under `tests/Unit/Core/`.

- New `Syncly\Core\UiModeManager` component: per-user mode stored in user meta `syncly_ui_mode`. `get_mode()` falls back to site default — existing installs that have already saved settings get `advanced`, fresh installs get `simple`. Valid modes `simple|advanced`; `set_mode()` validates before persisting.
- `syncly_update_ui_mode` AJAX handler (action `wp_ajax_syncly_update_ui_mode`, nonce `syncly_ui_mode`) persists the mode and returns the active mode.
- Simple mode hides advanced-only top-level SPA views (`syncly_admin_nav_tabs` filtering by `mode` key) and advanced-only settings tabs (`syncly_settings_tabs` filtering). Currently advanced-only: Webhooks, Email Notifications, Personalization, Advanced, Tools, System Status + Sync Logs menu/view. Pro's REST API tab opts in via `'mode' => 'advanced'` (see Pro DEV_CHANGELOG).
- `setup-wizard.js` collects `wizard_ui_mode` and persists it during final save so the choice survives.

### Setup Wizard rework

**Files**: `templates/admin/setup-wizard.php`, `assets/admin/js/setup-wizard.js`, `assets/admin/css/setup-wizard.css` + `.min.css`

- Wizard is now 7 steps: Welcome → View → Connect → User Sync → Integrations → Advanced → Complete. Connect moved to step 3 after the View selection.
- View step redesigned with `ghl-mode-selector` / `ghl-mode-card` cards (role group, accent label, checkmark badge); `.selected` styling uses `--ghl-primary-light` bg + `rgba(232, 87, 22, 0.18)` ring from `--ghl-primary` warm palette in `globals.css`.
- Connect is optional — Continue is always available, so OAuth no longer blocks setup. Wizard passes `admin.php?page=syncly-setup-wizard&step=3` as the OAuth return URL.

### OAuth return-URL handling

**File**: `src/API/OAuth/OAuthHandler.php`

- Added `get_authorization_url( $return_url )`, `generate_state_token( $return_url )`, `get_state_return_url( $state )`: the post-authorization redirect target is baked into the state token, so both the admin callback and the wizard callback redirect to exactly where the connection started.
- Both `syncly-admin` and `syncly-setup-wizard` `page` values are accepted by the admin callback.
- Added `get_current_admin_return_url()`: returns `admin.php?page=syncly-setup-wizard&step=N` when the wizard page is active, otherwise the Syncly dashboard.

### Connection scopes from single source

**Files**: `src/API/Client/Client.php`, `templates/admin/connection-setup.php`

- `Client::OAUTH_SCOPES` constant + `get_oauth_scopes()` are now the single source of truth; `get_authorization_url()` builds the auth URL from it and the connection screen lists the exact scopes requested.

### Design-token audit on user profile

**File**: `src/Admin/Profile/UserProfileFields.php`, `assets/admin/css/user-profile.css` + `.min.css`

- Heading uses `SYNCLY_PLUGIN_NAME`; cloud icon + GHL link colors now use `--ghl-primary`; remaining hardcoded colors replaced with `--ghl-border-primary`, `--ghl-error-dark`, `--ghl-primary`, `--ghl-text-inverse`, `--ghl-bg-secondary`, `--ghl-text-secondary`.

---

## [1.4.38] - 2026-08-29

### Durable tag name resolution during OAuth/API outages

**File**: `src/Sync/TagManager.php`

- `get_tags()` now persists a durable, location- and site-scoped tag ID → name map to a non-autoloaded option (`syncly_tag_names_{location}_site_{site}`) on every successful tag-list fetch (`persist_tag_names()`), separate from the transient so it survives transient expiry.
- When the API is unreachable — the `_failure` transient is set, an API call throws, or the tag list is empty — `get_tags()` now falls back to the persisted map (`get_persisted_tag_names()`) instead of returning an empty array, keeping ID → name resolution alive for the whole request.
- `ensure_tag_cache()` was hardened to seed the in-memory cache from the persisted map when no API tag list is available (covers an empty cached transient too).
- Impact: stale, per-user tag IDs stored in `_ghl_contact_tags_{location}` continue to resolve to human-readable names across every consumer — the admin profile tag picker (`UserProfileFields::render_ghl_section`), direct profile saves (`save_ghl_data` → `prepare_tags_for_payload`), the `profile_update` queue payload builder (`UserHooks::queue_user_profile_sync` via `convert_ids_to_names`), and the `syncly_add_tags_to_user` / `syncly_remove_tags_from_user` helpers. Previously these paths sent raw GHL tag IDs as tag names when the transient had expired while OAuth was down, which made GHL auto-create junk tags.

**Files**: `src/Sync/TagManager.php`, `tests/Unit/Sync/TagManagerTest.php`

- Added unit tests covering offline/unhealthy resolution: `convert_ids_to_names()`, `map_ids_to_names()`, `prepare_tags_for_payload()`, and `get_user_tag_names()` all resolve names from the persisted map, and the map is persisted after a successful API fetch.

---

## [1.4.37] - 2026-08-28

### Review request banner

**File**: `src/Core/AdminNotices.php`

- Added `should_display_review_notice()` which shows the banner only after 3 days of plugin usage (`syncly_activation_date` option) and while the user has not dismissed it.
- Added `render_review_notice()` rendering a dismissible banner (`.ghl-review-notice`) linking to `https://wordpress.org/support/plugin/syncly/reviews/#new-post`.
- Added `ajax_dismiss_review_notice()` (action `syncly_dismiss_review_notice`, nonce-verified, `manage_options`-gated) storing dismissal in user meta `syncly_review_notice_dismissed`.
- Added `is_review_notice_dismissed()` / `reset_review_notice()` helpers mirroring the existing upgrade-notice pattern.

**Files**: `src/Core/Loader.php`, `templates/admin/spa-app.php`

- `Loader::activate()` now records `syncly_activation_date` (first activation only) so the banner timing has a reference point.
- `spa-app.php` renders the review banner beneath the upgrade notice.

**Files**: `src/Core/AssetsManager.php`, `assets/admin/js/review-notice.js`, `assets/admin/css/spa-app.css`

- Registered `syncly-review-notice-js` for the SPA admin page; the JS performs the nonce-authenticated dismissal AJAX and removes the banner.
- The banner CSS uses the GHL `--ghl-amber*` accent for the star/left-border and `--ghl-primary` for the CTA button, matching the design-token system.

---

## [1.4.36] - 2026-08-28

### OAuth scope alignment for Calendar Appointments

**File**: `src/API/Client/Client.php`

- Added `calendars/events.write` scope (book/manage calendar appointments) and aligned the requested scope list with the GoHighLevel marketplace draft: `calendars.readonly`/`calendars.write`, `workflows.readonly`, `conversations.readonly`/`conversations.write`, `conversations/message.readonly`/`conversations/message.write`, `locations.readonly`, plus the existing contacts/tags/customFields/objects/opportunities scopes. Removed `forms.write` and the commented `campaigns.readonly`.
- Added `set_api_version()` / `get_api_version()` so callers can switch the GHL API version header per request.

**File**: `src/API/ScopeChecker.php`

- Removed the legacy `campaigns` scope/endpoint entries.

### Cache-clear action for Pro

**Files**: `src/Core/Settings/MaintenanceHandler.php`, `src/Core/SettingsManager.php`

- Added `do_action( 'syncly_cache_cleared' )` after the dashboard Clear Cache handler wipes caches and after `purge_location_caches()` runs on connection/location changes (gated to avoid firing during early bootstrap).
- Syncly Pro listens on this action to purge its cached GHL calendars/workflows transients.

### Contact API additions (public REST)

**File**: `src/API/Resources/ContactResource.php`

- `get_by_id( $contact_id )`: GET full-detail contact (includes tags + custom field values).
- `update_custom_fields( $contact_id, $custom_fields )`: PUT `{contact}/customFields` with the `locationId` body flag disabled (that endpoint rejects it).

### Manual sync trigger enhancements

**File**: `src/API/RestAPIController.php`

- `trigger_sync()` now lowercases/validates `type` against `all|users|contacts|forms` (400 with allowed list otherwise), calls `QueueManager::process_queue()` inline (same path as the scheduled auto-sync), and returns `processed` queue status in the response.
- Pro registers additional public contact routes via the `syncly_register_public_rest_routes` action.

### UI

**File**: `templates/admin/partials/settings/webhooks.php`

- Rebuilt the Webhook Setup screen on the GHL design-token components (`ghl-settings-wrapper/card/header`, status styling) and added the settings nonce field.

**File**: `templates/admin/partials/settings/upgrade.php`

- Added Pro feature cards for Auto-Book GHL Calendar and GHL Workflow Enrollment.

---

## [1.4.31] - 2026-08-23

### Reliability, Security, and Release Hardening

- `Client`: added atomic OAuth refresh locking, bounded retries for safe transient failures, request correlation IDs, and redacted OAuth diagnostic data.
- `ConnectionManager`: now verifies the connection through the shared API client so it benefits from token lifecycle handling.
- `WebhookHandler`: validates JSON bodies, deduplicates deliveries for seven days, returns retryable errors on failed processing, and avoids logging full payloads.
- `QueueManager` and `RateLimiter`: added atomic job claims, refreshed processing locks, safe dependency waits, terminal stale-job handling, and atomic API-rate reservations.
- `Loader`, `OAuthHandler`, and `FileLogger`: fixed plugin lifecycle hooks, bound OAuth callbacks to the initiating administrator, redacted sensitive structured logs, and made file logging opt-in.
- Release tooling: aligned version/release documentation, added PHP 7.4 + 8.1 CI coverage, and changed production deployment to deploy the tagged release.

### Verification

- `composer validate --strict --no-check-publish`
- `composer lint`
- `composer test` (110 tests, 34,369 assertions)

## [1.4.10] - 2026-08-01

### Queue and Scheduler Hardening

- `src/Sync/QueueManager.php`
  - Changed `PROCESSING_INTERVAL` from 10 seconds to `5 * MINUTE_IN_SECONDS`.
  - Added one-time queue schedule migration (`syncly_queue_schedule_version`) to unschedule legacy high-frequency `syncly_process_queue` jobs before re-seeding with the new cadence.
  - Updated WP-Cron fallback to use a 5-minute schedule slug (`syncly_5min`) instead of `every_minute`.

- `src/Core/Loader.php`
  - Registered `syncly_5min` in `add_cron_schedules()` for fallback scheduling consistency.

- `syncly.php`
  - Replaced unconditional Action Scheduler bootstrap with `syncly_maybe_load_action_scheduler()`.
  - Syncly now loads bundled Action Scheduler only when no provider is already available (`as_schedule_recurring_action` / `ActionScheduler` / `ActionScheduler_Versions` checks), preserving standalone support while reducing duplicate-loader risk.

- `composer.json`
  - Kept `woocommerce/action-scheduler` as a dependency so non-WooCommerce installs remain supported.

## [1.2.0] - 2026-03-26

### Free / Pro Separation — Hook-Based Architecture

Replaced direct class references with WordPress action/filter hooks so the free plugin
has zero hard dependencies on Pro code. Pro registers handlers for each hook.

**Files modified:**

- `src/API/RestAPIController.php` — Removed 60+ lines of public endpoint registration.
  Replaced with `do_action('ghl_crm_register_public_rest_routes', $this)`. Pro hooks in
  to register contacts, sync, status, webhooks endpoints with its own settings checks.

- `src/Core/Settings/AjaxHandler.php` — `get_field_suggestions()` no longer instantiates
  `FieldMatcher`. Uses `apply_filters('ghl_crm_field_suggestions_result', null, $wp_fields, $ghl_fields)`.
  Returns 403 with Pro upsell message if filter returns null.

- `src/Core/SettingsManager.php` — `preview_user_sync()` no longer instantiates
  `SyncPreview`. Uses `apply_filters('ghl_crm_preview_user_sync_result', null, $user_id)`.
  Returns 403 if null.

- `src/Integrations/Elementor/ElementorIntegration.php` — Removed direct
  `ElementorConditions::init()` call. Uses `do_action('ghl_crm_init_elementor_conditions')`.

- `src/Membership/Restrictions.php` — Archive/REST hiding hooks extracted to
  `do_action('ghl_crm_register_advanced_restriction_hooks', $this, $settings_manager)`.
  Admin bypass / allowed-tag override gated behind `ghl_crm_restriction_overrides_enabled`.

- `src/Integrations/Users/RoleTagsManager.php` — `get_location_global_tags_config()`
  returns `[]` unless `ghl_crm_global_tags_enabled` filter returns true (Pro).

- `src/Core/MenuManager.php` — Added `family-relationships` to valid settings tabs list
  in both `get_valid_settings_tabs()` occurrences.

### Telemetry Fix

- `src/Core/Reporting/ReportingManager.php` — `capture_fatal_error()` now checks
  `strpos($file, WP_CONTENT_DIR . '/plugins/ghl-crm-integration')` and the pro dir.
  Only logs fatal errors from either plugin directory.

### Template / UI Changes

- `templates/admin/dashboard.php` — Analytics tab checks `has_action('ghl_crm_render_analytics_tab')`;
  shows upgrade CTA with greyed preview if no handler.
- `templates/admin/field-mapping.php` — Auto-Suggest button disabled + PRO badge via
  `ghl_crm_field_suggestions_enabled` filter.
- `templates/admin/settings.php` — REST API, Family Relationships, Sync Preview tabs get
  `pro` and `pro_filter` metadata. Sidebar renders PRO badge when filter returns false.
- `templates/admin/partials/settings/rest-api.php` — Full upgrade CTA + greyed-out preview
  when `ghl_crm_public_rest_api_enabled` is false.
- `templates/admin/partials/settings/sync-preview.php` — Upgrade CTA + mock table preview.
- `templates/admin/partials/settings/restrictions-manager.php` — Archive/REST checkboxes
  and override section disabled with PRO badges.
- `templates/admin/partials/settings/role-tags.php` — Global tags field disabled + PRO badge.
- `templates/admin/partials/settings/family-relationships.php` — New file. Full teaser
  template with hardcoded demo data showing family accounts feature preview.

---

## [1.1.2] - 2026-03-21

### What Changed

This is a compatibility bump — no production code was modified in the free plugin.
All fixes in this release cycle are in the Pro add-on (LearnDash modules).

### Session Work (Not Shipped in Free)

- Audited all `add_to_queue()` calls across both plugins for dedup collision bugs.
- Confirmed free plugin's `QueueManager::add_to_queue()` dedup key logic
  `(item_type, item_id, action)` is correct — the issue was in how Pro's LearnDash
  sync modules populated `item_id`.
- Verified BuddyBoss integration already uses `$user_id` as `item_id` — no bug.
- Removed `"Inter"` from CSS `--ghl-font-family` variable in `globals.css` (font was
  referenced but never loaded via @font-face or CDN).

---

## [1.1.1] - 2026-03-19

### Technical Details

- **UserMetaSync extraction**: Moved `handle_after_sync_success()`,
  `sync_contact_tags_from_ghl()`, and all post-sync user meta operations from
  `QueueManager` into `src/Sync/UserMetaSync.php`. Registered via
  `ghl_crm_after_sync_success` action in `Loader`.
- **Build pipeline**: Added `matthiasmullie/minify` ^1.3 to require-dev.
  `build-minify.php` walks asset directories, generates `.min.css`/`.min.js` siblings.
  `AssetsManager::maybe_use_min_file()` auto-serves `.min` unless `SCRIPT_DEBUG`.
- **WC product-tags routing**: `wc_product_tags` handler moved from legacy
  `ghl_crm_execute_sync` filter to `QueueProcessor::register_handler()` in
  `WooCommerceSync::register_queue_handlers()`.
- **Empty tag fix**: `array_filter($tags, 'strlen')` added to
  `process_customer_conversion()` and `process_product_tags()`.
- **Tag merge fix**: `get_user_tag_ids()` + array merge before
  `update_user_meta('_ghl_tag_ids')` in WC sync paths.
- **Error catching**: `catch (\Exception)` → `catch (\Throwable)` in WC queue handlers.

---

## [1.0.2] - 2026-03-18

- Version constant audit: replaced hardcoded `'1.0.0'` in 23 `wp_enqueue_*` calls.
- User deletion: fixed double `add_action('delete_user')` in UserHooks; switched from
  email-based lookup to stored `_ghl_contact_id` meta.
- Webhook delete: added `_ghl_skip_delete_sync` transient flag (30s) for ping-pong.
- QueueProcessor: removed dead `wc_customer`/`form` defaults; added
  `ghl_crm_queue_processor_ready` action.
- CF7: `CF7Handler` → direct `register_handler()` instead of hook-based init.
- jQuery: `CSS.escape()` for tag name selectors in 8 JS files.
- WC tag overwrite: switched to `add_tags()` (POST) from `update()` (PUT).
- Special chars: `esc_attr(wp_json_encode())` in 10 PHP templates; Select2 `<option>`
  DOM approach in 4 JS files.

---

## [1.0.1] - 2026-03-17

- LearnDash progress: `CourseProgressSync` in Pro extracts from
  `_sfwd-course_progress` user meta. 15-min debounce via `ghl_ld_progress_{uid}_{cid}`
  transient. Filterable: `ghl_crm_progress_debounce_seconds`.
- Virtual fields: `ghl_crm_resolve_field_value` filter in
  `UserHooks::prepare_contact_data()` for `ld_progress_*` keys.
- CF7: `CF7Handler` class with `wpcf7_mail_sent` hook, per-form meta
  `_ghl_cf7_field_mapping` + `_ghl_cf7_tags`.
- Sync preview: `SyncPreviewAjax` class, compares local vs remote field values,
  returns diff + estimated API calls.
- Notifications: `NotificationManager` with 6 types, HTML templates in
  `templates/emails/`, throttle via transients.
- Elementor: `ElementorRestrictions` condition in Advanced tab, 5 restriction modes.
- Gutenberg: `ghl-crm/restricted-content` block, `render_callback` checks user tags.
- Multisite: `get_site_transient` / `set_site_transient` for queue lock.
- Duplicate recovery: POST → PUT fallback on 409; email re-lookup on 404.
- Ping-pong: `_ghl_inbound_guard_{contact_id}` transient (30s).
