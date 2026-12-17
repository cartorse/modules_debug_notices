# Modules Debug Notices

Hides the **"Enable debug mode"** button on PrestaShop's error screen and
audits every activation/deactivation of debug mode, with an optional email
notification.

| | |
|---|---|
| **Author** | cartorse |
| **Version** | 1.0.0 |
| **PrestaShop compatibility** | 8.0.0 – 9.99.99 |
| **Tab** | Administration |
| **License** | Proprietary (see `composer.json`) |

## What it does

On PrestaShop's error screen there is a button that enables debug mode
(`_PS_MODE_DEV_`) with one click. This module:

1. **Hides that button** — both the form posting to
   `/errors/enable-debug-mode` and links pointing to `debug-mode` — using CSS
   injected through three complementary layers (see *How it works*).
2. **Audits debug-mode changes.** Whenever the value of `_PS_MODE_DEV_` differs
   from the last known state, it records who was logged in (employee ID and
   email), their IP address, the action (`activate` / `deactivate`) and the
   timestamp in its own database table.
3. **Notifies by email** (optional). If notifications are enabled, the
   configured recipient receives an email for every toggle, with the shop
   name, action, date, employee ID/email and IP.
4. **Shows the audit log in its configuration page** — the last 100 recorded
   changes, newest first.

## How it works

### Hiding the button (three layers)

1. **Symfony event subscriber**
   (`src/EventSubscriber/InjectHideDebugBtnSubscriber.php`), registered in
   `config/services.yml` and `config/admin/services.yml` as a
   `kernel.event_subscriber`. It listens to `kernel.response` (priority
   `-1000`, i.e. very late) and injects a `<style>` block right before
   `</head>` in every HTML response. This also covers error screens, where
   back-office hooks may not run at all.
2. **Back-office media hook** — `hookActionAdminControllerSetMedia()` adds
   `views/css/hide-debug-btn.css` when the *Hide button* option is enabled.
3. **Back-office header hook** — `hookDisplayBackOfficeHeader()` injects the
   same CSS inline as a fallback, and also performs the debug-state check
   described below.

### Auditing debug-mode changes

`hookDisplayBackOfficeHeader()` calls `detectAndLogStateChange()` on every
back-office page load. It compares the current `_PS_MODE_DEV_` value with the
`MODULES_DEBUG_NOTICES_LAST_STATE` configuration value:

- If they differ, the change is written to the audit table and the stored
  state is updated.
- The change is therefore recorded the first time the back office is loaded
  after debug mode was toggled — not at the exact instant of the toggle.

### The bundled `vendor/` autoloader

Most modules generate `vendor/` with `composer install`. This module has **no
Composer dependencies**: `vendor/` only contains a small hand-written PSR-4
autoloader (`vendor/autoload.php`) plus an `.htaccess` denying web access.
It maps the `Modules\DebugNotices\` namespace to `src/`, exactly as declared
in `composer.json`, so the Symfony subscriber class can be loaded without
running Composer on the server. The main module file loads it defensively
(`if (is_file(...))`), but without it the subscriber in `config/services.yml`
would not be found and layer 1 above would stop working.

### Audit table

Created on install, dropped on uninstall:

| Column | Type | Notes |
|---|---|---|
| `id_log` | `INT UNSIGNED` (PK, auto-increment) | |
| `id_employee` | `INT UNSIGNED` | Back-office employee, `0` if none |
| `employee_email` | `VARCHAR(255)` | Email of the logged-in employee |
| `action` | `ENUM("activate","deactivate")` | Debug mode turned on or off |
| `ip` | `VARCHAR(45)` | IPv4/IPv6 of the employee |
| `date_add` | `DATETIME` | When the change was detected |

## Requirements

- PrestaShop 8.0.0 or higher (up to 9.99.99), per
  `$this->ps_versions_compliancy` in `modules_debug_notices.php`.
- A PHP version supported by your PrestaShop version.
- No Composer dependencies and no `composer install` step required.

## Installation

1. Download this repository (or clone it) and zip its **contents** — keeping
   `modules_debug_notices.php`, `composer.json`, `config.xml`,
   `config_es.xml`, `logo.png`, `config/`, `src/`, `vendor/` and `views/` —
   or copy the whole folder to `/modules/modules_debug_notices/` on the
   server.
2. In the back office, go to **Module Manager → Upload a module** (zip
   option) or click **Install** if you copied the files manually.
3. Installation registers the `actionAdminControllerSetMedia` and
   `displayBackOfficeHeader` hooks, creates the audit table and initialises
   the configuration values (all options off, empty notification email).

## Configuration

Go to **Module Manager → Modules Debug Notices → Configure**:

| Option | Configuration key | Default | Description |
|---|---|---|---|
| Hide "Enable debug mode" button | `MODULES_DEBUG_NOTICES_HIDE_BTN` | Off | Injects the CSS that hides the button on error screens and in the back office. |
| Notify by email on debug-mode changes | `MODULES_DEBUG_NOTICES_NOTIFY` | Off | Sends an email to the recipient below on every activation/deactivation. |
| Notification recipient email | `MODULES_DEBUG_NOTICES_EMAIL` | Empty | Address that receives the notifications. Must be a valid email address. |

The configuration page also lists the **last 100 debug-mode changes** recorded
in the audit table (date, action, employee ID, employee email, IP).

## Usage

- Enable **Hide button** and trigger any error (for example, open a broken
  page with debug mode off): the error screen should no longer show the
  "Enable debug mode" button/form.
- Toggle debug mode on/off by whatever means your shop uses (the error-screen
  button if visible, or your deployment process), then load any back-office
  page: the change is added to the audit log on the configuration page and,
  if enabled, emailed to the notification recipient.

## Uninstallation

Click **Uninstall** in the Module Manager. This removes the module, deletes
its four configuration values and **drops the audit table**. Export the log
table first if you need to keep the history.

## File structure

```
modules_debug_notices/
├── composer.json                         # PSR-4 mapping: Modules\DebugNotices\ → src/
├── config.xml                            # Module metadata (default language)
├── config_es.xml                         # Module metadata (Spanish)
├── logo.png                              # Module logo shown in the Module Manager
├── modules_debug_notices.php             # Module class: hooks, config form, audit log
├── config/
│   ├── services.yml                      # Registers the event subscriber (front)
│   └── admin/
│       └── services.yml                  # Registers the event subscriber (back office)
├── src/
│   └── EventSubscriber/
│       └── InjectHideDebugBtnSubscriber.php  # Injects the hiding CSS into HTML responses
├── vendor/
│   ├── autoload.php                      # Hand-written PSR-4 autoloader (no Composer needed)
│   └── .htaccess                         # Denies web access to vendor/
└── views/
    └── css/
        └── hide-debug-btn.css            # CSS loaded via the back-office media hook
```

## Security considerations

- **Hiding is cosmetic, not access control.** The CSS only hides the button
  in the browser; it does not block the `/errors/enable-debug-mode` endpoint
  or disable debug mode itself. Do not rely on it as a security boundary —
  keep debug mode off in production and restrict who can toggle it.
- **The audit table contains personal data by design**: employee email
  addresses, IP addresses and timestamps. It is only visible to employees who
  can open this module's configuration page. The same data is sent to the
  configured notification email when notifications are enabled.
- No secrets, passwords or API keys are stored by the module. The notification
  recipient is a plain, validated email address kept in PrestaShop's
  configuration.
- The event subscriber appends one trace line per HTML response (request path
  and content type) to `var/logs/modules_debug_notices.log` in the shop root.
  On busy shops, keep an eye on that file's size / log rotation.

## Notes and limitations

- Back-office labels and notification emails are written in Spanish in the
  code and are not localised yet.
- The subscriber only modifies HTML responses that contain a `</head>` tag.
- A debug-mode change is logged when the back office next loads (see
  *Auditing debug-mode changes*), so a toggle during a period with no
  back-office activity is only recorded afterwards.
