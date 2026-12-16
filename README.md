# Employee Verification & Document Authentication

WordPress plugin, version 2.1.0. Requires WordPress 5.8+ and PHP 7.4+.

Issue experience letters, salary certificates and other HR letters with a QR code that banks, embassies and employers scan to confirm they're genuine on your own website. The WordPress.org readme (`readme.txt`) has the full feature list, FAQ and changelog. This file covers setup and the code layout.

## Installation

1. Zip the `employee-verification-document-authentication` folder.
2. In WordPress, go to **Plugins > Add New > Upload Plugin**, upload the ZIP and activate it.
3. The database tables are created on activation. If they are ever missing, the plugin shows an admin notice with a **Create Tables Now** button.

## Setup

The dashboard shows a first-run checklist (dismissible) that can create both pages for you. To do it by hand:

1. Create two pages and add one shortcode to each:

   | Page | Shortcode |
   |---|---|
   | Employee Verification | `[evda_employee_verification]` |
   | Document Verification | `[evda_document_verification]` |

2. Go to **Employee Verify > Settings > General**, select those two pages and upload your company logo.
3. Adjust templates, fonts, colours, margins, the signature block and the footer on the **Letters** tab.
4. Review the other letter types under **Settings > Letters > Other Letter Types**.
5. Add employees under **Employee Verify > Employees** and generate letters from the employee list.

## Admin screens

All screens are under the **Employee Verify** menu and require the `manage_options` capability.

**Dashboard.** Employee and document counts, quick links and a shortcode reference.

**Employees.** Add, edit and delete employees. Search and filter by department and status, export the filtered list to CSV, and import employees from CSV. Each row has buttons for the internship and experience letters plus an **Other Letters** menu for the remaining letter types.

**Documents.** Search, filter, sort and page through every issued letter. Row actions: Details (with history and a "Valid until" editor), Letter, Verify page, Reissue, Freeze content, Email again (1.8.6), Unfreeze content, Set expiry, Revoke (with reason), Reactivate, Delete. Bulk actions (Revoke, Freeze content, Email again, Export to CSV) are in the Pro add-on since 1.8.6.

**Fixed and live letters.** New letters are Fixed: they keep the wording they had when issued. Unfreeze content (HR Manager or admin) makes a letter Live again, built from the current employee record and template. The fixed copy is kept, so Restore fixed wording on the Details page brings back the exact earlier text; Freeze current wording fixes the letter as it reads today.

**Valid until.** When you issue a letter, the "Valid until" field is filled in from the letter type's default validity (Settings > Letters; blank there means no expiry). Change the date or clear it before issuing. For letters already issued, use Set expiry: a past date marks the letter Expired, a future date (or no date) makes an expired letter valid again. Imports accept an optional `valid_until` column (a date, `none`, or blank for the default). The date is shown on the verification page, not printed in the letter text, so changing it never alters a letter.

**Activity Log.** Admin actions and public verification attempts (90 days by default, filter `evda_log_retention_days`).

**Settings.** Tabs: General (logo, verification pages), Verification (public lookup, second detail, short links, page texts), Letters (templates, preview, styling, margins, signature, other letter types), Email, Advanced (custom fields, privacy, data safety, convert to live rendering) and Tools (JSON backup and restore; restore adds records, never overwrites). The old `page=evda-tools` URL redirects to the Tools tab.

**Pro.** Comparison of the free plugin and the Pro add-on. Hidden when Pro is active (`EVDA_PRO_VERSION` defined or class `EVDA_Pro` exists).

## Roles and capabilities (1.6.0)

| Capability | Administrator | HR Manager | HR Officer |
|---|---|---|---|
| `evda_view` | ✔ | ✔ | ✔ |
| `evda_manage_employees` | ✔ | ✔ | ✔ |
| `evda_issue_documents` | ✔ | ✔ | ✔ |
| `evda_revoke_documents` | ✔ | ✔ | |
| `evda_view_logs` | ✔ | ✔ | |
| `evda_manage_settings` | ✔ | | |

Anyone with `manage_options` always has every plugin capability.

## Database and migrations (1.6.0)

`evda_schema_version` (currently 160) is separate from the plugin version. `EVDA_Migrations` runs on `admin_init` only: first it adds columns and tables (additive, automatic), then, after the administrator clicks "Run the update", it fills `status` from `is_valid` and `employee_ref` from the Employee ID in batches. Every status change also writes `is_valid`, so going back to 1.5.x keeps verification results correct.

New document columns: `status`, `expires_at`, `revoked_at`, `revoked_by`, `revoke_reason`, `superseded_by`, `employee_ref`, `render_mode` (`live` or `snapshot`), `content_snapshot`, `snapshot_hash`, `snapshot_version`, `reference_no`, `issued_by`, `updated_at`. New employee columns: `archived_at`, `user_id`. New tables: `{prefix}evda_audit_log`, `{prefix}evda_verification_log`.

## 1.7.0 additions

Schema step 170 (automatic, additive): employee column `date_of_birth`, table `{prefix}evda_counters` (reference number counters, incremented with `LAST_INSERT_ID()`).

New options: `evda_letter_date_format` (`legacy` when missing), `evda_opening_line_{slug}` / `evda_closing_line_{slug}` (missing = the pre-1.7 lines), `evda_reference_pattern_{slug}`, `evda_second_factor`, `evda_national_id_label` (missing = "CNIC"), `evda_label_{doc|emp}_{heading|intro|button}`, `evda_verify_show_logo`, `evda_pretty_urls`, `evda_pretty_urls_used`, `evda_verification_log_days`, `evda_privacy_erase_mode`, `evda_m170_schema`.

Snapshots are version 2: they also store the opening and closing lines used at issue. Version 1 snapshots are shown with the fixed pre-1.7 lines.

Public templates: `templates/verification-document.php` and `templates/verification-employee.php`, overridable in `yourtheme/evda/`.

## 1.8.0 additions

No schema change. Settings use the Settings API: one option group per tab, `evda_settings_{tab}`, with a sanitize callback per option (`EVDA_Settings::definitions()`). Every option key from 1.7 is unchanged. A template, opening line or closing line that was never saved and still equals the default stays unsaved, so it keeps following the bundled default.

New options: `evda_letter_margins` (array `top`/`right`/`bottom`/`left` in mm; all empty = the pre-1.8 layout), `evda_template_format_{slug}` (`rich` once a template is saved from the visual editor: rendered with `wpautop()` inside `<div class="evda-rich">`; missing = `plain`, rendered with `nl2br()` as before), `evda_onboarding_dismissed`, `evda_pro_notice_dismissed`.

Settings tabs for add-ons: add `slug => label` with the `evda_settings_tabs` filter, register your options with `register_setting( 'evda_settings_{slug}', ... )`, and print the fields on `evda_settings_tab_{slug}`. The tab gets its own form posting to `options.php`; capability `evda_manage_settings`. `evda_settings_saved` now receives the tab slug.

Pro link: constant `EVDA_PRO_URL` or filter `evda_pro_url`.

## Hooks for add-ons

Actions: `evda_loaded`, `evda_document_issued`, `evda_document_status_changed`, `evda_document_expiry_changed`, `evda_document_unfrozen`, `evda_document_verified`, `evda_employee_saved`, `evda_employee_archived`, `evda_admin_menu`, `evda_settings_saved`, `evda_settings_tab_{slug}`, `evda_document_result_actions` (1.8.1).
Filters: `evda_letter_html`, `evda_letter_placeholders`, `evda_verification_result_fields`, `evda_email_args`, `evda_settings_tabs`, `evda_document_row_actions`, `evda_bulk_issue_limit`, `evda_log_retention_days`, `evda_capabilities`, `evda_lookup_rate_limit`, `evda_client_ip`, `evda_document_result_fields`, `evda_template_path`, `evda_format_date`, `evda_pretty_url_base`, `evda_reference_type_code`, `evda_pro_url`, `evda_letter_signature_html` (1.8.1), `evda_document_statuses`, `evda_new_document_status`, `evda_email_hold_message` (1.8.2). Function `EVDA_Document::email_hold_reason()` (1.8.2). `evda_issuer`, `evda_reference_pattern`, `evda_reference_counter_key` and function `evda_issuer()` (1.8.3). `evda_user_departments` and functions `evda_user_departments()`, `evda_user_can_department()` (1.8.4). `evda_backup_skip_options`, `evda_backup_sections`, `evda_backup_restore_section`, `evda_backup_restore_message`, action `evda_tools_after` and method `EVDA_Backup::write( $handle )` (1.8.5). `evda_employee_bulk_actions`, `evda_document_bulk_actions`, actions `evda_employees_bulk_bar`, `evda_employees_list_after`, `evda_documents_tablenav`, `evda_documents_screen_load` (1.8.6). `evda_id_card_content`, `evda_id_card_html`, `evda_id_card_cell_actions` and class `EVDA_ID_Card`, document type `evda_id_card` (1.9.0). `evda_id_card_design`, `evda_id_card_toolbar`, action `evda_id_card_settings`, `EVDA_ID_Card::context()` (1.9.1). `evda_letter_design`, action `evda_letter_settings` (1.9.2). `evda_review_url` (1.9.3).
Functions: `evda_get_document( $vid )`, `evda_issue_document( $employee_id, $type, $extra )`, `evda_revoke_document( $vid, $reason )`, `evda_bulk_issue_limit()`.

## Shortcodes

`[evda_employee_verification]` shows a lookup form. Visitors search by employee ID, full name or CNIC, depending on which fields you enable in Settings > General. A match shows the employee's photo, name, ID, position, department, dates and status.

`[evda_document_verification]` shows a form for a verification ID. It also accepts the ID in the URL (`?id=VERIFICATION_ID`), which is the link the QR codes use. A match shows the letter type, employee, issue date, valid or revoked status, and a link to the letter.

## Employee CSV import and export

**Export CSV** downloads the current (filtered) list. **Import CSV** reads a file with the same column names, so an exported file can be edited and imported again. Click **Sample file** for a starting point:

```
employee_id,full_name,father_name,cnic,email,position,department,status,joining_date,leaving_date,intern_start,intern_end,tasks_completed
EMP-001,John Smith,Robert Smith,12345-6789012-3,john@example.com,Web Developer,IT,Active,2023-01-15,,,,
```

* `employee_id` is required; `full_name` is required for new employees. Columns you leave out are simply not touched.
* Custom fields use one column each, named `cf_` plus the field key.
* Dates use `YYYY-MM-DD` (forms like `15-Jan-2024` also work). `status` is `Active`, `Intern` or `Former Employee`.
* **Skip existing employees** (default) only adds new ones. **Update existing employees** changes matching IDs after showing how many will change. Empty cells never erase existing details.
* Problems are reported with their line numbers.

## Letters and PDFs

Letters are not stored as files. Each time a letter is opened it is built from the database and the current settings, so changes to your logo, styling or templates also apply to letters issued earlier. The letter URL includes a token generated with `wp_hash()` and is rejected without it.

Letters are A4-sized HTML pages. To get a PDF, open the letter and print it from the browser (Ctrl+P, then Save as PDF). No PDF library or Composer install is needed.

## QR codes

QR codes are generated on your own server by `EVDA_QR_Encoder` and served as SVG images. No outside service is contacted and no PHP extension is required.

## Public lookup protection

Under **Settings > General** you can limit lookups per visitor (default 10 every 10 minutes), choose exact or partial name search, choose which employee details visitors see, and switch the employee lookup off. If your site sits behind a proxy that hides visitor addresses from PHP, either supply the real address with the `evda_client_ip` filter or set the limit to 0.

## Security notes

* Admin forms and AJAX actions check a nonce and `current_user_can( 'manage_options' )`.
* Queries with user input use `$wpdb->prepare()`.
* Verification IDs are 16 hex characters from `random_bytes()`.
* The `wp-content/uploads/ev-documents/` folder created on install gets an `.htaccess` file with `Options -Indexes`. It is only used by letters created before version 1.1.4.

## File structure

```
employee-verification-document-authentication/
├── employee-verification.php     Main plugin file, bootstrap and some AJAX handlers
├── uninstall.php                 Keeps all data unless "Delete all plugin data" is ticked in Settings
├── readme.txt                    WordPress.org readme
├── README.md
├── admin/
│   ├── class-ev-admin.php        Admin menus, screens and AJAX handlers
│   ├── class-evda-settings.php   Settings screen (Settings API, tabs, template preview)
│   ├── class-evda-onboarding.php First-run checklist
│   ├── class-evda-pro-promo.php  Pro comparison screen and notice
│   ├── class-evda-documents-table.php  Documents list (WP_List_Table)
│   └── class-ev-import.php       Import of letters issued outside the plugin
├── includes/
│   ├── class-ev-database.php     Table schema, install and option migration
│   ├── class-evda-migrations.php Numbered database migrations (admin only)
│   ├── class-evda-capabilities.php  Capabilities and HR roles
│   ├── class-evda-snapshot.php   Letter content fixed at issue
│   ├── class-evda-id-card.php    Employee ID cards: content, card page, Employees column, settings tab
│   ├── class-evda-audit-log.php  Activity and verification logs, daily maintenance
│   ├── class-evda-backup.php     Backup and restore (Settings > Tools)
│   ├── evda-functions.php        Public PHP API for add-ons
│   ├── class-ev-employee.php     Employee queries, CSV import and export
│   ├── class-ev-document.php     Issued letters and verification IDs
│   ├── class-ev-letter-types.php Other Letters definitions and default templates
│   ├── class-ev-pdf.php          Letter templates, styling and rendering
│   ├── class-ev-qrcode.php       QR code images (SVG, generated locally)
│   ├── class-evda-qr-encoder.php QR code encoder
│   ├── class-evda-lookup.php     Public lookup settings and rate limit
│   ├── class-evda-reference.php  Reference numbers and counters
│   ├── class-evda-privacy.php    Personal data exporter and eraser
│   ├── class-ev-email.php        Notification emails and email log
│   └── class-ev-shortcodes.php   Public shortcodes
├── templates/                    Public verification layouts (overridable in the theme)
├── assets/
│   ├── css/admin.css
│   ├── css/public.css
│   └── js/admin.js
└── languages/
```

## Troubleshooting

| Problem | What to try |
|---|---|
| Database tables missing | Click **Create Tables Now** in the admin notice, or deactivate and reactivate the plugin. |
| Logo missing on letters | Upload the logo again under Settings > General. |
| Letter emails not arriving | The plugin uses `wp_mail()`. Install an SMTP plugin and use **Send Test Email** on the Email tab. |
| Old letters don't reflect new settings | Click **Convert to Live Rendering** on the Advanced tab. |
