=== Employee Verification & Document Authentication ===
Contributors:      skfreelancers, saqibabbasi
Tags:              qr code, document verification, certificate verification, employee, hr
Requires at least: 5.8
Tested up to:      7.1
Stable tag:        1.9.8
Requires PHP:      7.4
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Issue HR letters with a QR code that banks, embassies and employers scan to confirm they're genuine on your own website. Fewer verification calls.

== Description ==

**Every experience letter and salary certificate you issue can be checked in seconds, by anyone, on your own website.**

https://www.youtube.com/watch?v=oHoEu-4RVug

Watch the 5-minute walkthrough on YouTube: [Employee Verification & Document Authentication – full walkthrough](https://www.youtube.com/watch?v=oHoEu-4RVug)

Fake and edited HR letters are more common than most organisations realise. When a bank reviews a loan, an embassy checks a visa file or a company hires someone new, they all need to know one thing: *did your organisation really issue this letter?* Today that usually means an email or a phone call to your HR team, and someone has to stop what they're doing to answer it.

Employee Verification & Document Authentication takes that job off your desk. Every letter you issue carries its own verification ID and QR code. Whoever receives the letter scans the code (or types the ID) and your website answers straight away: is the letter valid, who was it issued to, and when. If you've revoked it or it has expired, they see that too.

Visitors don't need an account, nothing goes through an outside service, and your employee data never leaves your WordPress site.

= Why organisations choose it =

* **Fewer verification calls and emails.** Banks, embassies and employers check letters themselves, any time of day, without waiting on HR.
* **Fake letters don't get through.** A made-up or mistyped ID simply shows "Not found", and a genuine letter shows your logo, the employee's name and the issue date, so the receiver can compare.
* **You stay in control after a letter leaves the building.** Revoke a letter the moment it should no longer be trusted, give it an expiry date, or reissue it. The old QR code then points to the new letter.
* **Professional letters in minutes.** Ready-made templates with your logo, colours, signature, footer and reference numbers such as `EXP-2026-0007`.
* **Employee ID cards that verify themselves.** Print a corporate photo ID card for every employee or intern, with the same QR code check as your letters.
* **Built to keep working for years.** Printed QR codes and links survive every update, and your records stay safe even if the plugin is deleted, unless you choose otherwise.
* **Genuinely free.** No limits on employees, letters or letter types, and nothing in the free plugin is locked or time-limited.

= Who it's for =

If your organisation writes letters about its people, and people ask "is this letter real?", this plugin is for you.

* **Companies and corporate HR teams:** experience letters, salary certificates, NOCs and relieving letters that verify themselves.
* **Staffing and recruitment agencies:** a verifiable letter for every placement, so the next employer can trust it on sight.
* **Banks, finance and insurance firms:** salary certificates and bank account opening letters that lenders and partner institutions can confirm.
* **Hospitals, clinics and healthcare groups:** staff experience letters and internship or residency completion letters.
* **Schools, colleges and universities:** teacher and staff experience letters and internship certificates.
* **IT companies and software houses:** letters for remote and contract staff, verifiable from anywhere in the world.
* **Manufacturing, construction and logistics:** large workforces, with employee records brought in by CSV import.
* **Hotels, retail and security firms:** high-turnover teams where experience letters are requested all the time.
* **NGOs, government offices and public bodies:** official letters that anyone can check without contacting your office.
* **Small businesses:** the same trusted, professional verification that large companies use, at no cost.

= How it works =

1. **Add your employees**, one by one or by importing a CSV file.
2. **Issue a letter** in a few clicks: experience, internship completion, salary certificate, NOC, relieving letter or any type you create.
3. **The employee prints it or saves it as a PDF.** It carries a QR code, a verification ID and, if you like, a reference number.
4. **The receiver scans the code** (or opens your verification page and types the ID) and sees the result instantly.
5. **Changed your mind?** Revoke the letter and the verification page shows it as revoked from that moment on.

= What's included =

**Verification pages your visitors can trust**

* `[evda_document_verification]` checks a letter by its verification ID or reference number. QR codes open this page with the ID already filled in.
* `[evda_employee_verification]` lets visitors confirm that someone worked for you, by employee ID, name or national ID number. You decide which search fields are allowed and which details are shown, or turn this lookup off completely.
* **Block editor and Elementor:** add the "Document Verification" or "Employee Verification" block, or drag in the Elementor widget of the same name. Both show a live preview and have the same options as the shortcodes (hide the search form, choose the details shown).
* A clear result: Valid, Expired, Revoked, Replaced or Not found, shown with your logo, the issue date and the expiry date.
* Protection against abuse: a limit on lookups per visitor, exact-name search by default, and an optional second detail (date of birth, joining date or the last 4 digits of the national ID) before an employee is shown.
* Optional short links such as `/verify/ID/`. Older links keep working.
* Responsive, accessible pages. Layouts are templates you can override from your theme, and headings and button text can be changed in Settings.
* QR codes are generated on your own server.

**HR letters that look the part**

* Ready-made letter types: Experience Letter, Internship Completion Letter, Bank Account Opening Letter, Salary Certificate, Joining Letter, Promotion Letter, Warning Letter, Transfer Letter, Relieving Letter, No Objection Certificate, and a Custom Employee Letter where you type the title and body as you issue it.
* Create your own letter types with their own template, extra fields (for example "Monthly Salary" or "Bank Name"), email text and rules. No code needed.
* Edit templates in a visual editor with a placeholder picker, and preview any letter type with sample data before you save.
* Your logo, header text, colours, fonts, page margins (in millimetres), signature block and footer.
* Opening and closing lines, reference numbers and the date format, per letter type or for all letters.
* Letters are A4 pages that print or save as PDF straight from the browser.
* The wording of a letter is fixed when it is issued (since 1.6.0). Later changes to the employee or the template don't change letters already issued. Branding (logo, colours, signature) follows your current settings.
* Optionally email the employee when a letter is issued, with a button linking to the verification page.

**Full control over every letter**

* Statuses: Valid, Revoked, Expired, Replaced and Suspended.
* Revoke with a reason (shown publicly only if you choose), reactivate, or reissue with a new verification ID. The old letter's verification page then points to the new one.
* An optional validity period per letter type, adjustable for each letter.
* Letters you issued before or outside the plugin can be registered with "Import Letters", so they can be verified too.

**Employee records**

* Unlimited employees, with photo, dates, status, national ID, date of birth and your own custom fields (Settings > Custom Fields).
* Search, filter by department and status, export to CSV and import from CSV (with a preview before existing employees are updated).
* Deleting an employee who has letters archives them instead, so their letters stay verifiable.

**Team roles, logs and backup**

* HR Manager and HR Officer roles. Administrators always have full access.
* An activity log of admin actions and a log of public verification attempts (90 days by default). Visitor addresses are stored only as a one-way hash.
* Download all plugin data as one file and restore it on the same or another site. Restoring never overwrites existing records.

= Your data is safe =

Verification links and QR codes are printed on paper and handed to banks and employers, so they have to keep working for years. The plugin is built around that promise:

* Updates never remove or rename your data, settings, letter links or verification links.
* Deleting the plugin keeps your data unless you first tick **Delete all plugin data when the plugin is deleted** (Settings > Advanced).
* Database updates run in the admin area only. Before an update that changes documents, the plugin offers a backup download.

= Free and Pro =

The free plugin is complete on its own: issuing, verifying, revoking, logs, roles, privacy tools and backup are all included, with no limits on employees, letters or letter types. Letters are issued and managed one at a time.

For organisations that issue letters at scale, the optional **EVDA Pro** add-on adds real PDF files attached to emails, bulk issuing and bulk actions on many letters at once, background jobs, digital signatures, employee and verification-request portals, approvals, multiple companies, a REST API and more. Pro builds on the free plugin and uses the same data, so installing or removing it never moves or loses anything. The **Employee Verify > Pro** screen compares the two, and details are at [skfreelancers.com/evda-pro](https://skfreelancers.com/evda-pro/).

= Placeholders =

These work in letter templates and email bodies. The template editor has a picker that inserts them for you.

`{employee_name}` `{employee_id}` `{father_name}` `{cnic}` `{position}` `{department}` `{company}` `{joining_date}` `{leaving_date}` `{intern_start}` `{intern_end}` `{issue_date}` `{verification_id}` `{reference_no}` `{date_of_birth}` `{verify_url}` `{letter_type}` `{tasks_section}` `{custom_fields}`

Each extra field of a letter type also becomes a placeholder: a field with the key `salary` gives `{salary}`.

= Privacy =

The plugin stores the employee data that site administrators enter. It does not include tracking or analytics and does not contact any outside service. The public lookup forms keep a short-lived, hashed counter per visitor address (about 10 minutes) to limit repeated lookups; the address itself is not stored.

The plugin works with the WordPress privacy tools: **Tools > Export Personal Data** includes an employee's record and letters (matched by email address), and **Tools > Erase Personal Data** either keeps the record and reports it (the default, so letters stay verifiable) or anonymises it. Both choices are under **Settings > Advanced**, together with how many days public verification attempts are kept (up to 90). Suggested privacy policy text is added under **Settings > Privacy** in WordPress.

== Installation ==

1. In your WordPress dashboard, go to **Plugins > Add New**, search for "Employee Verification & Document Authentication", then click **Install Now** and **Activate**. (You can also upload the ZIP file under **Plugins > Add New > Upload Plugin**.)
2. Open **Employee Verify**. A short checklist on the dashboard walks you through the first steps:
   * **Create the verification pages.** One click creates a "Document Verification" and an "Employee Verification" page with the right shortcodes and selects them in Settings. You can also make the pages yourself with the shortcodes `[evda_document_verification]` and `[evda_employee_verification]`, the blocks of the same name, or the Elementor widgets, and select them under **Settings > General**.
   * **Upload your logo** under **Settings > General**.
   * **Add your first employee** under **Employees**.
   * **Issue your first letter** from the letter buttons next to the employee. The checklist also links to a preview with sample data.
3. Adjust the wording, styling and page margins under **Settings > Letters**, and the public lookup under **Settings > Verification**.

The checklist can be dismissed at any time. The database tables are created when you activate the plugin.

== Frequently Asked Questions ==

= Can I use the block editor or Elementor instead of shortcodes? =
Yes. In the block editor, add the "Document Verification" or "Employee Verification" block (search for "verification"). In Elementor 3.5 or later, search the widget panel for "verification" and drag in the widget. Both show the same form as the shortcodes and have the same two options: show or hide the search form, and which details the result shows. Remember to choose the page under **Settings > General** so verification links and QR codes open it. Existing shortcodes keep working, and a shortcode block can be turned into the new block with "Transform".

= How do I issue an employee ID card? =
Click **Generate** in the **ID Card** column on the **Employees** screen. The card gets its own verification ID and QR code and is emailed to the employee when they have an email address. **View / Print** opens both sides of the card, sized like a bank card (54 × 85.6 mm), ready to print on an A4 or US Letter sheet and cut out, or on a card printer. Choose the heading, colours, the details printed on each side, the text on the back and how long cards are valid under **Settings > ID Cards**. A lost card is replaced with **Reissue**: the old card then shows as replaced when it is scanned.

= What does someone see when they scan an ID card? =
Your verification page, with the card holder's name, position, department, the card's issue and expiry dates, its status (valid, expired, revoked or replaced) and, unless you switch it off, the photo on the card so they can compare it with the person in front of them.

= Is my data safe when I update the plugin? =
Yes. Updates only add things: new columns, tables and settings. They never remove or rename your employees, letters, settings, letter links or verification links, and printed QR codes keep working. New features start switched off on existing sites, or keep the behaviour you had, until you change them. If an update needs to change existing documents, the plugin asks you first and offers a backup download.

= Should I back up before updating? =
It is always a good idea. Go to **Employee Verify > Settings > Tools** and click **Download backup** to get all plugin data in one file. You can restore it from the same screen; restoring adds missing records and never overwrites existing ones. A full site backup from your host is also recommended.

= Where did the Tools screen go? =
In 1.8.0 it became the **Tools** tab of the Settings screen. Old bookmarks to the Tools screen open the new tab.

= What happens to my data if I deactivate or delete the plugin? =
Deactivating keeps everything. Deleting the plugin also keeps everything by default: your employees, letters and settings stay in the database, so printed verification IDs and QR codes work again as soon as you reinstall. Data is only removed if you tick **Delete all plugin data when the plugin is deleted** under **Settings > Advanced**, save, and then delete the plugin.

= If I change a template, do letters I already issued change? =
No, not for letters issued with 1.6.0 or later: their wording is fixed when they are issued. Branding such as the logo, colours, fonts, margins and signature does follow your current settings. Letters issued before 1.6.0 are still built from the current template; use **Freeze content** on the Documents screen to fix their wording.

= Can I see a letter before I issue it? =
Yes. On **Settings > Letters**, click **Preview** next to any template, or in the letter type editor. The preview fills the template with sample data and uses your current, even unsaved, settings. Nothing is saved or issued.

= Do I need Composer or any extra libraries? =
No. Letters are HTML pages sized for A4 paper. To get a PDF, open the letter and use the browser's print dialog (Ctrl+P, then Save as PDF).

= How do I add a new letter type? =
Go to **Employee Verify > Settings > Letters**, scroll to **Other Letter Types** and click **Add New Letter Type**. Enter a name, the template and any extra fields. Once saved, it shows up in the Other Letters menu on the Employees page.

= How secure are the verification IDs? =
Each ID is 16 uppercase hex characters created with PHP's `random_bytes()`, so they can't realistically be guessed. Letter links carry a signed token, admin actions are protected by nonces and capability checks, and database queries with user input use `$wpdb->prepare()`.

= Can people search my employee list? =
Only if you allow it. Under **Settings > Verification** you choose which search fields are allowed, whether names must match exactly, how many lookups a visitor may make, which details are shown, and whether a second detail is required. You can also switch the employee lookup off and keep only document verification.

= Can I import employees in bulk? =
Yes. Choose a file and click **Import CSV** on the Employees page. Click **Sample file** next to it for the right column names; an exported file can be imported again as it is. `employee_id` is required, and `full_name` is required for new employees. Dates use `YYYY-MM-DD`. By default, employees whose ID already exists are skipped. Choose **Update existing employees** to change them instead: you see how many will change before anything is saved, and empty cells never erase existing details.

= Is there a Pro version? =
Yes. EVDA Pro is an optional add-on for organisations that issue letters at scale. It adds to the free plugin rather than replacing it, uses the same data, and can be removed without losing anything. Nothing in the free plugin is locked or time-limited. See **Employee Verify > Pro** for the comparison, or visit [skfreelancers.com/evda-pro](https://skfreelancers.com/evda-pro/). The menu disappears when Pro is installed.

= Will I see adverts in my dashboard? =
Only one small notice, on the plugin's own dashboard, after you have issued 10 letters. Dismiss it once and it does not come back.

= Why don't emails arrive? =
The plugin sends email through `wp_mail()`, like the rest of WordPress. If emails don't arrive, install an SMTP plugin. **Employee Verify > Email Log** lists recent send attempts (the last 500).

== Screenshots ==

1. The dashboard with the first-run checklist.
2. The employee list with search, filters and letter buttons.
3. The Documents screen with statuses, filters and row actions.
4. An issued A4 letter with QR code, verification ID and reference number.
5. The public verification page showing a valid letter.
6. Settings > Letters: the template editor with the placeholder picker.
7. A letter preview with sample data.
8. Settings > Verification: public lookup and protection settings.

== External Services ==

This plugin does not connect to any external service. QR codes are generated on your own server (since 1.5.0). The Pro screen links to the developer's website, but nothing is loaded from it.

== Changelog ==

= 1.9.8 (December 5, 2026) =
* Improvement: The Employee Verify menu has a fixed, logical order: Employee Verify, Employees, Documents, Email Log, Activity Log, Import Letters, Settings (with the Pro add-on: Requests and Bulk Issue after Activity Log, Import Employees after Import Letters, then PDF Files, Analytics, Companies and Integrations before Settings, and Backups and Pro Licence at the end).
* For developers: filter `evda_admin_menu_order` (list of page slugs). Pages not in the list are shown after the listed ones.
* No database or settings change. Page addresses are unchanged.

= 1.9.7 (December 3, 2026) =
* New: Settings > Custom Fields, a tab of its own for custom employee fields (moved from Settings > Advanced). Fields are listed with their key and type; "Add New Field" opens an editor with Field Label, Field Key (filled in from the label), Field Type and an optional Help Text shown under the field on the employee screen. Adding, editing or deleting a field saves it at once.
* New: Change the order of the fields by dragging them (or with the arrow buttons); the employee screen follows that order.
* Improvement: The key of a saved field can no longer be changed by accident, because employee values are stored under it. Two fields can no longer share one key.
* Improvement: Deleting a field asks for confirmation and explains what happens to values already entered.
* For developers: filters `evda_custom_field_types`, `evda_custom_field_type_input_name` and `evda_custom_field_values`, actions `evda_custom_field_editor`, `evda_custom_fields_before` and `evda_custom_fields_after`, so add-ons can add field types and settings to the same editor.
* Unchanged: the option `evda_custom_field_defs` keeps its name and format (a field may now also carry help text), so existing fields, employee values, CSV columns, ID card details and letters stay exactly as they were. No database change.

= 1.9.6 (December 3, 2026) =
* New: Blocks "Document Verification" and "Employee Verification" for the block editor, with a live preview and two options: show the search form, and which details the result shows. A note in the block settings tells you when the page is not the one chosen as the verification page in Settings.
* New: Elementor widgets "Document Verification" and "Employee Verification" (Elementor 3.5 or later), with the same options. Elementor's own Advanced tab (spacing, background, visibility) works on them.
* New: Existing shortcode blocks can be transformed into the new blocks, and back.
* The blocks use block API version 3, so they work in the WordPress 7.0+ editor, which shows the page content in an iframe.
* The blocks and widgets print exactly what the shortcodes print, so verification links, QR codes, settings and add-on output (such as the Pro PDF file check) work the same. The shortcodes are unchanged.
* Fixed: The plugin now works on SQLite, which WordPress Playground and the WordPress.org Live Preview use. The Documents list, dashboard counts, Import Letters list, an upgrade step and reference numbers used MySQL-only SQL there and failed ("no such collation sequence"). Sites on MySQL or MariaDB run exactly the same queries as before.
* Readme: a 5-minute walkthrough video on the plugin page.
* No database or settings change.

= 1.9.5 (December 3, 2026) =
* Fixed: On the Email Log screen the Sent and Failed badges held an emoji that WordPress shows as a second coloured box inside the badge, so each status looked doubled. They are now plain badges like the ones on the Documents list, and never break onto two lines.
* Fixed: Settings > Letters > Page margins (mm): the Top, Right, Bottom and Left boxes are now lined up in an even two-by-two grid (one column on narrow screens).
* No database or settings change. Letters, letter links, QR codes and verification pages are unchanged.

= 1.9.4 (November 27, 2026) =
* Fixed: Messages in the Other Letters dialog and the letter type editor showed HTML codes instead of characters, for example "an HR Manager&#039;s approval" or &quot;Reissue&quot;. Letter type names with an "&" are shown correctly too.
* Fixed: The message for a second letter of the same type read "A Experience Letter has already been issued". It now reads "This employee already has a current Experience Letter."
* No database or settings change. Letters, letter links, QR codes and verification pages are unchanged.

= 1.9.3 (November 27, 2026) =
* Changed: Admin screens now use the full width of the browser window instead of stopping at 1200px. Forms and notes inside them keep their own comfortable reading widths.
* Readme: changelog entries now show the date of each build (added where the date is known).
* New: On the Plugins screen, a "Go Pro" link next to Deactivate opens the Pro add-on page (hidden while the Pro add-on is active), and five stars after "View details" open the WordPress.org review form.
* Changed: The Pro page link now goes to https://skfreelancers.com/evda-pro/.
* Developer: filter `evda_review_url` (address the stars open).
* Readme: tags updated to ones the WordPress.org directory lists (qr code, document verification, certificate verification, employee, hr).
* No database or settings change. Letters, letter links, QR codes and verification pages are unchanged.

= 1.9.2 (November 24, 2026) =
* Developer: filter `evda_letter_design` (lay a letter out in another design; receives every part of the letter) and action `evda_letter_settings` (fields at the top of Settings > Letters). The Pro add-on 2.6.0 uses them for four more letter designs.
* No visible change without the Pro add-on: letters, letter links and verification pages are unchanged. No database change.

= 1.9.1 (November 24, 2026) =
* Developer: hooks for add-on ID card designs: filters `evda_id_card_design` (draw the card in another design and size) and `evda_id_card_toolbar` (extra controls on the card page), action `evda_id_card_settings` (fields in Settings > ID Cards), and `EVDA_ID_Card::context()` (everything a card prints). The Pro add-on 2.5.0 uses them for four more card designs.
* No visible change without the Pro add-on: ID cards, letters and verification pages are unchanged. No database change.

= 1.9.0 (November 24, 2026) =
* New: Employee ID cards. A new "ID Card" column on the Employees screen (after Status) issues a corporate photo ID card for an employee or intern: organisation logo and name, photo, name, position, Employee ID, chosen details, "valid until" date and a QR code on the front; details, terms, return address and signature on the back.
* New: The card's QR code works exactly like a letter's: it opens your verification page, which shows whether the card is valid, expired, revoked or replaced, and (switchable) the photo on the card.
* New: Cards print from the browser at the exact card size (54 × 85.6 mm): both sides on an A4 or US Letter sheet with cutting lines, or one side per page for a card printer.
* New: The employee is emailed when a card is issued, with a link to view and print it (own subject and text under Settings > ID Cards). New placeholder `{document_url}` for every email template.
* New: Settings > ID Cards: card heading, colours, details on each side (including custom employee fields such as a blood group), text on the back, return address, signature, validity, reference numbers (for example ID-2026-0001) and a sample preview.
* New: One current card per employee; "Reissue" replaces a lost card and the old card shows as replaced. Cards can be revoked, reactivated, given a new expiry date and emailed again from the Documents screen, like letters. The card's content is fixed when it is issued.
* Fixed: The very first save of custom employee fields under Settings > Advanced stored an empty list.
* Developer: document type `evda_id_card` (class `EVDA_ID_Card`), filters `evda_id_card_content`, `evda_id_card_html` and `evda_id_card_cell_actions`. `evda_issue_document( $employee_id, 'evda_id_card' )` issues a card.
* No database change. Letters, letter links, QR codes, verification pages and emails are unchanged.

= 1.8.6 (November 19, 2026) =
* Changed: Bulk actions are now part of the Pro add-on. The free plugin issues, revokes, freezes and emails letters one at a time, from the letter buttons on the Employees screen and the row actions on the Documents screen. With the Pro add-on, the Employees screen has the "Issue letter" bulk action and the Documents screen has Revoke, Freeze content, Email again and Export to CSV for many letters at once.
* New: "Email again" row action on the Documents screen, so a letter can be emailed to the employee again without bulk actions.
* Developer: new filters `evda_employee_bulk_actions` and `evda_document_bulk_actions`, and actions `evda_employees_bulk_bar`, `evda_employees_list_after`, `evda_documents_tablenav` and `evda_documents_screen_load`, so add-ons can add bulk actions to both lists. The checkbox columns appear only when an add-on adds an action. `evda_bulk_issue_limit()` and its filter stay.
* No database or settings change. Letters, links, QR codes, verification pages and emails are unchanged.

= 1.8.5 (November 19, 2026) =
* Tools: restore also accepts compressed backup files (.json.gz), such as the automatic backups made by the Pro add-on. Existing .json backups restore as before.
* Tools: backups no longer include the Pro add-on's licence key or signing certificate. Everything else is unchanged and older backups still restore.
* Developer: `EVDA_Backup::write( $handle )` writes the backup file to any stream (used by the Pro add-on's scheduled backups). New filters `evda_backup_skip_options` (settings left out of backups), `evda_backup_sections` (add-ons add their own data to the backup file), `evda_backup_restore_section` and `evda_backup_restore_message` (add-ons restore their data), and action `evda_tools_after`. Unknown parts of a backup file are ignored when no add-on handles them.
* No visible change without an add-on, no database change.

= 1.8.4 =
* Developer: department limits. New functions `evda_user_departments()`, `evda_user_can_department()` and filter `evda_user_departments`. When an add-on limits a user to some departments, the employee and document lists, their department filters and the dashboard counts show only those departments for that user. The Pro add-on uses this for department permissions. Without an add-on nothing changes.
* Developer: `EVDA_Employee::get_all()`, `count()`, `get_departments()` and `EVDA_Document::query_list()` accept `departments` (a list) and `scope` (false = ignore the current user's limit).

= 1.8.3 =
* Developer: new function `evda_issuer()` and filter `evda_issuer`: the name, logo, letter header and footer text and email sender of a letter can now come from an add-on per letter or employee. The Pro add-on uses this for several company profiles. Without an add-on, the site's settings are used exactly as before.
* Developer: filters `evda_reference_pattern` and `evda_reference_counter_key` for reference numbers (for example a separate numbering per company). `EVDA_Email::get_headers()` accepts an optional context.
* Nothing changes for existing letters, emails or verification pages.

= 1.8.2 =
* Developer: add-ons can register their own document statuses (filter `evda_document_statuses`) and choose the status a new letter starts with (filter `evda_new_document_status`). The Pro add-on uses this for letters that wait for a manager's approval. Built-in statuses cannot be changed, and only "Valid" letters ever verify as valid.
* A letter in such an add-on status is not emailed, shows "not valid yet" on its letter link and verification page, and when it reissues another letter, the older letter stays valid until the new one is approved.
* Nothing changes for letters with the plugin's own statuses: emails, letter pages and verification results are exactly as before.

= 1.8.1 =
* Developer: new filter `evda_letter_signature_html` to replace the signature block of a letter, and new action `evda_document_result_actions` inside the result buttons of the document verification page. They are used by the Pro add-on (several signatories, PDF download button). Nothing changes on sites that do not use them.
* Note for theme overrides: if you copied `verification-document.php` into your theme, add the `evda_document_result_actions` line from the plugin's copy to show add-on buttons there.

= 1.8.0 (November 18, 2026) =
* New: Visual template editor (the WordPress editor) for letter templates, with a placeholder picker. Templates you save with the new editor use paragraph formatting; templates you have not re-saved print exactly as before.
* New: Preview any letter type with sample data, including unsaved changes, from Settings > Letters and from the letter type editor.
* New: Page margins in millimetres for letters (Settings > Letters > Layout). Left empty, letters keep their current layout.
* New: Settings reorganised into tabs: General, Verification, Letters, Email, Advanced and Tools. Every setting keeps its value. Fields are saved through the WordPress Settings API and checked one by one; an invalid reference number pattern is rejected with a message and the previous pattern is kept.
* New: First-run checklist on the dashboard: create the two verification pages with one click, upload a logo, add an employee, issue a letter. It can be dismissed.
* New: "Pro" screen comparing the free plugin with the planned Pro add-on, and one dismissible notice after 10 issued letters. Both are hidden when Pro is installed.
* Changed: The Tools screen (backup and restore) is now the Tools tab of Settings. Old links redirect.
* Changed: Text pasted into multi-line settings is saved with plain line breaks.
* Fixed: The developer function `evda_issue_document()` no longer creates a letter when the employee ID is empty or unknown; it returns an error instead.
* Docs: readme rewritten around employment verification and HR letters; new screenshots; FAQ on data safety, updating and Pro; corrected the email log size (500 entries) and setting locations.
* Developer: Add-on settings tabs (`evda_settings_tabs`) now register their options in the group `evda_settings_{slug}` and print fields on `evda_settings_tab_{slug}`. `evda_settings_saved` receives the tab slug. New filter `evda_pro_url` and constant `EVDA_PRO_URL`.
* No database changes.

= 1.7.0 (November 18, 2026) =
* New: Translation ready. Every text in the admin screens, letters, emails, public pages and JavaScript can be translated; a .pot file is included in /languages. Letters use the site language (`lang`) and right-to-left direction where needed.
* New: "Date format on letters" setting (Settings > Letter Templates). Existing sites keep the current English format until you choose another; new installs use the site's date format and language.
* New: Opening line and closing line per letter type. They default to the current "To Whom It May Concern," and "Sincerely,", so letters look the same. When a template already starts with "Dear ..." or ends with "Yours sincerely", the settings show a one-click fix for the duplicated line.
* New: Reference numbers per letter type (for example `{TYPE}-{YYYY}-{SEQ:4}` gives EXP-2026-0001), printed on new letters and available as `{reference_no}`. Letters issued earlier keep only their verification ID.
* New: Optional second detail for public lookups: date of birth (new employee field), joining date or the last 4 digits of the national ID. It is needed to find an employee and to check a letter by its reference number. Verification IDs and QR codes never need it.
* New: The "CNIC" label can be renamed (for example "National ID" or "Emirates ID").
* New: Redesigned, responsive and accessible verification pages with a status banner, company logo, and issue and expiry dates. Templates can be overridden from the theme. New shortcode attributes `show_form` and `fields`. Headings and button texts can be changed. The stylesheet now loads only on pages that show a shortcode, and uses `evda-` class names (the old `ev-` classes stay on the elements, so existing custom CSS keeps working).
* New: Optional short verification links `/verify/ID/` (off by default). All older links keep working.
* New: Privacy tools: personal data exporter and eraser, suggested privacy policy text, and a retention setting for the public verification log.
* New: Bulk issue: issue one letter type to up to 25 selected employees at once, with shared fields, a preview, optional emails and a result report.
* Fixed: The "Remove" button for the signature image did nothing.
* Developer: New filters `evda_document_result_fields`, `evda_template_path`, `evda_format_date`, `evda_pretty_url_base`, `evda_reference_type_code`.
* Database: adds an optional `date_of_birth` column to employees and an `evda_counters` table. This runs automatically; nothing existing is changed.

= 1.6.0 (November 17, 2026) =
* New: Letters issued from now on keep the wording they had when they were issued. Changing an employee's details or a template no longer changes letters already issued. Each fixed letter carries an integrity check. Letters issued before 1.6.0 look exactly as before.
* New: "Freeze content" (row and bulk action) fixes the current wording of a letter issued before 1.6.0.
* New: Document statuses (Valid, Revoked, Expired, Replaced, Suspended). Revoking asks for a reason; the reason is shown publicly only if you switch that on in Settings > General.
* New: Reactivate a revoked letter, and Reissue a letter: a new letter with a new verification ID replaces the old one, whose verification page then points to the new one. The "one per employee" rule ignores revoked and replaced letters, so a letter no longer has to be deleted before issuing again.
* New: Validity period per letter type. Letters can show "Valid until" and become Expired automatically.
* New: Unfreeze content for fixed letters (with a warning), and "Restore fixed wording" to bring back the exact earlier text. Every change is in the Activity Log.
* New: "Valid until" field when issuing a letter (pre-filled from the letter type, can be changed or cleared), "Set expiry" for letters already issued, and an optional valid_until column for imports.
* New: Documents screen with search (verification ID, reference or name), filters (type, status, department, issue dates), sorting, pagination, row actions and bulk actions (revoke, freeze, email again, export to CSV), plus a details page with each letter's history.
* New: Dashboard shows issued this month, verifications this month and letters expiring in 30 days.
* New: HR Manager and HR Officer roles and capabilities. Administrators keep full access.
* New: Activity Log (admin actions) and public verification log, kept 90 days by default. Timelines on each document and employee.
* New: Tools screen to download a backup of all plugin data and restore it. Restoring adds records and never overwrites existing ones.
* New: Deleting an employee who has letters archives them instead (hidden from the list and the public lookup; letters stay verifiable). Archived employees can be restored or, after typing their Employee ID, deleted permanently.
* New: Changing an Employee ID keeps that employee's letters linked.
* New: Developer hooks and functions for add-ons: evda_loaded, evda_document_issued, evda_document_status_changed, evda_document_verified, evda_employee_saved, evda_employee_archived, evda_letter_html, evda_letter_placeholders, evda_verification_result_fields, evda_email_args, evda_admin_menu, evda_settings_tabs, evda_document_row_actions, evda_bulk_issue_limit, evda_log_retention_days, evda_capabilities; evda_get_document(), evda_issue_document(), evda_revoke_document().
* Improvement: Database updates now run as numbered migrations in the admin area only, never during a visitor's page view. Before the update that touches documents, the plugin offers a backup download.
* Improvement: The employee list loads all letters for a page in one query.
* Fixed: If the chosen verification page is deleted, verification links fall back to the built-in address instead of breaking.

= 1.5.1 =
* Fixed: Settings > General now shows the company logo you have chosen. The preview uses the same image lookup as the letters, so a logo that appears on letters (including SVG logos and images without a thumbnail size) also appears in Settings. If the saved logo has been deleted from the Media Library, Settings now says so.
* Fixed: Plugin Check error: "Tested up to" is now declared only in readme.txt, not in the main plugin file header.
* Fixed: Plugin Check warnings: the Other Letters generate handler verifies its nonce inline, the email log table name is passed through esc_sql(), and the email log clean-up query carries the complete set of phpcs annotations.

= 1.5.0 (November 14, 2026) =
* New: QR codes are now generated on your own server. No outside service is contacted, so codes work on intranets and offline hosts, pages load faster, and verification links are never sent to a third party. Existing letters and printed QR codes keep working.
* New: Public Lookup Protection settings (Settings > General): limit lookups per visitor, choose exact or partial name search, choose which employee details visitors see, or switch the employee lookup off. Existing sites keep their current behaviour until you change these.
* New: "Import Letters" screen for registering letters issued before or outside the plugin, now for every letter type, one at a time or by CSV.
* New: "Email Log" screen listing every notification email the plugin tried to send.
* New: From Name and From Address settings for notification emails.
* Improvement: The verification forms no longer rely on a security token that expires, so they work on cached pages. The document form now puts the ID in the page address, so results can be bookmarked.
* Improvement: Employee CSV export and import use the same column names, so an exported file can be imported again. Export includes custom fields and has no row limit. Import accepts files saved by Excel, lists problems line by line, and can update existing employees after showing how many will change.
* Improvement: New installs get the complete default letter wording straight away, and use exact name search by default.
* Improvement: The email log is stored in its own table instead of an option loaded on every page.
* Fixed: Verification links created while no verification page was selected (/?evda_verify_doc=...) now show the result instead of the home page.
* Fixed: The document type is shown by its proper name (for example "Salary Certificate") on the verification page and in admin lists.
* Fixed: Name search with partial matching now needs at least 3 characters.
* Security: Messages from the server are escaped before being shown in the admin screens; letter templates are filtered again when a letter is displayed; cells that a spreadsheet could run as formulas are neutralised in CSV exports; verification results are excluded from search engines.

= 1.4.3 (November 14, 2026) =
* Fixed: Adding, editing and deleting letter types under Settings > Other Letters now saves correctly. Previously the screen reported success without storing the change.
* Fixed: Deleting the plugin no longer removes your data unless you have explicitly chosen that. The setting is now "Delete all plugin data when the plugin is deleted" and is off by default.
* Fixed: A revoked letter can no longer be opened as a normal letter. Visitors see a "document revoked" notice, and the Download button is hidden on the verification page. Administrators can still open the letter, marked as revoked.
* Fixed: Emails for Other Letters now fill in the extra fields (for example the new position in a Promotion Letter) instead of showing the placeholder text.
* Fixed: "Document not found" now returns a proper 404 page.
* Security: Database error details are no longer shown on screen. They are written to the debug log when WP_DEBUG is on.
* Improvement: A letter type that already has issued letters cannot be deleted; set it to Inactive instead, so issued letters keep their wording.
* Improvement: Uninstall (when you opt in) now removes every plugin option, including letter types and their templates, and supports multisite.
* Cleanup: Removed an unused settings file and a duplicate handler.

= 1.4.2 =
* Docs: Rewrote readme.txt and README.md in plain language and corrected the External Services, privacy and uninstall details.
* Tweak: Clearer wording in admin labels, help text and messages.
* Tweak: Default email text for Other Letters now refers to the verification button instead of an attachment (applies after "Reset Templates to Default").
* Fix: Letter Templates tab no longer says template changes only apply to new letters.

= 1.4.1 =
* Fix: Removed the extra top margin on the Delete buttons in Settings > Other Letters so they line up with the Edit buttons.

= 1.4.0 =
* New: "Other Letters" system. Letter types can be added and edited under Settings > Other Letters without writing code.
* New: Nine letter types included: Bank Account Opening Letter, Salary Certificate, Joining Letter, Promotion Letter, Warning Letter, Transfer Letter, Relieving Letter, No Objection Certificate and Custom Employee Letter.
* New: Extra fields per letter type (for example "Monthly Salary" or "Bank Name"). They are shown in a modal when generating a letter, and each one becomes a {placeholder} in the template.
* New: "Other Letters" menu on the Employees page listing all active letter types. New types appear there as soon as they are saved.
* New: Letter type editor in Settings > Other Letters for name, slug, status, allow multiple, template, email subject and body, and extra fields.
* New: "Reset Templates to Default" button that restores the bundled templates and email text for the nine included letter types.
* New: Custom Employee Letter type. Enter the title and body when generating; all standard placeholders work.
* New: Other Letters are stored in Documents with verification IDs, QR codes and public verification.
* New: Other Letters can be emailed to the employee using the subject and body set for that letter type.
* Improvement: Employee filter toolbar with department and status filters, active filter badges and a result count.
* Improvement: Employee CSV export uses the active search and filters and includes a UTF-8 BOM for Excel.
* Improvement: document_type column increased to VARCHAR(100); notes column changed to TEXT to hold larger JSON values.
* Security: New AJAX endpoints (generate letter, save and delete letter type, export employees) check check_ajax_referer() and current_user_can('manage_options').
* Security: New POST inputs are unslashed and sanitized through helper methods.
* Internship and Experience letters work the same as before.

= 1.3.4 =
* Fixed: Plugin Check SQL warnings. EVDA_Employee::get_all() and count() now use a fixed query for each filter combination.
* Fixed: WordPress.DB.PreparedSQL warnings (NotPrepared, InterpolatedNotPrepared, ReplacementsWrongNumber, UnfinishedPrepare, UnescapedDBParameter).
* Fixed: Added a translators comment to the employee count string in the filter bar.
* Improvement: Employee filter and export now pass WordPress Plugin Check (PCP).

= 1.3.3 =
* New: Employee filter bar with department and status filters and active filter badges.
* New: Export employees matching the current filters to CSV.
* Improvement: Filters are kept when moving between pages of results.
* Improvement: Redesigned toolbar with search, dropdowns and action buttons.
* Security: Export AJAX handler checks check_ajax_referer() and current_user_can() and only accepts known status values.

= 1.3.2 =
* Security: Reviewed nonces and permissions on all AJAX handlers. A nonce is never the only authorization check.
* Security: Reviewed output escaping on all echo statements.
* Security: Database error messages are no longer shown in the browser.
* Fixed: QR code not showing on the document verification page.
* Fixed: Added a base64 fallback so the QR code area never shows a broken image.

= 1.3.1 =
* Fixed: Removed remaining inline script and style tags (wp_enqueue compliance).
* Fixed: Added current_user_can() and wp_verify_nonce() checks to page_employees().
* Fixed: Escaping on echo statements.
* Fixed: Table name variables are wrapped with esc_sql(validate_table()); dbDelta() is used for schema changes.
* Fixed: QR code domain validation.
* Fixed: Removed empty folders.

= 1.3.0 =
* Removed inline script and style tags in favour of enqueued files.
* Added current_user_can() and wp_verify_nonce() checks across admin pages.
* Replaced echo build_letter() with the EVDA_PDF::output_letter() method.
* Replaced raw $wpdb->query() schema changes with dbDelta().
* Renamed all ev_/EV_ identifiers to evda_/EVDA_.

= 1.2.7 =
* Added saqibabbasi as a contributor.
* Replaced the inline style block in the letter renderer with a PHP variable.
* Added server-side token validation to the QR image AJAX endpoint.
* Renamed classes, functions, constants, AJAX actions and option names from the ev_/EV_ prefix to evda_/EVDA_.

= 1.2.6 =
* Fixed the last Plugin Check warning by adding phpcs:ignore to the is_uploaded_file() line.

= 1.2.5 =
* Fixed remaining Plugin Check warnings: wp_unslash() on email colour fields, phpcs blocks around multi-line queries, and sanitization in array_map calls.

= 1.2.4 =
* Fixed Settings page tabs not switching after the JavaScript refactor.

= 1.2.3 =
* Added the evda_ prefix to shortcodes.
* Moved inline script and style blocks to enqueued files.
* Removed the qrcodejs CDN dependency. QR codes are now created on the server.
* Added the External Services section to the readme.

= 1.2.2 =
* Fixed Plugin Check warnings: wp_unslash(), output escaping with esc_html/esc_attr/esc_url, and isset() checks on POST and FILES data.

= 1.1.7 =
* Centered the footer text on letters.
* Updated the plugin header for the WordPress.org directory.

= 1.1.6 =
* Tasks and responsibilities are shown in a three-column grid on letters.

= 1.1.5 =
* Fixed live letter URLs that contained the dynamic: prefix and returned "Document not found".

= 1.1.4 =
* Letters are now rendered each time they are opened, so settings changes apply to existing letters.
* Letters are no longer stored as static HTML files.
* Added a one-click tool to convert existing static letters.

= 1.1.3 =
* Fixed deleting a document not removing its file from disk.
* Fixed the patch counter showing the wrong number.

= 1.1.2 =
* The footer now stays at the bottom of the A4 page.
* Added a custom footer message field.

= 1.1.1 =
* Fixed a fatal error on plugin deactivation.

= 1.1.0 =
* Fixed the WordPress admin footer appearing inside the settings panel.
* Letters are now a fixed A4 size (794 x 1123 px on screen, 210 x 297 mm in print).

= 1.0.9 =
* Added a signature block setting: on/off, name, title and image.
* Added a one-click tool to remove the old "Authorized Signatory" block from existing letters.

= 1.0.8 =
* Added a setting to choose which fields visitors can search by (Employee ID, Full Name, CNIC).

= 1.0.7 =
* Added Father Name, CNIC, Tasks Completed and Leaving Date fields.
* Added custom fields with per-employee values.
* Letter templates can now be edited, with placeholder support.
* Settings page now uses tabs.

== Upgrade Notice ==

= 1.9.8 =
Reorders the Employee Verify menu. Page addresses, data and settings are unchanged.

= 1.9.7 =
Custom employee fields have their own tab now: Settings > Custom Fields, with a new field editor, help text and drag-and-drop order. Your existing fields and values are kept unchanged. If you use the Pro add-on, update it to 2.7.0 to edit field types in the same tab. No database change.

= 1.9.6 =
New block editor blocks and Elementor widgets for the two verification forms, and the plugin now works in WordPress Playground (Live Preview). Shortcodes unchanged. No database or settings change.

= 1.9.5 =
Admin display fixes: Email Log status badges and the page margin boxes. No database or settings change.

= 1.9.4 =
Fixes two admin messages (stray HTML codes, wording). No database or settings change.

= 1.9.3 =
Admin screens use the full screen width; "Go Pro" and rating links on the Plugins screen. No database or settings change.

= 1.9.2 =
Adds the hooks the Pro add-on needs for more letter designs. Nothing changes on its own. No database change.

= 1.9.1 =
Adds the hooks the Pro add-on needs for more ID card designs. Nothing changes on its own. No database change.

= 1.9.0 =
Adds employee ID cards with photo and QR code (new "ID Card" column on the Employees screen, Settings > ID Cards). No database change; existing letters, links and QR codes are unchanged.

= 1.8.6 =
Bulk actions on the Employees and Documents screens moved to the Pro add-on. Every letter can still be issued, revoked, frozen and emailed one at a time. No database or settings change.

= 1.8.5 =
Restore accepts compressed (.json.gz) backups, and adds the hooks the Pro add-on needs for scheduled backups. No database change; existing backups still restore.

= 1.8.4 =
Adds the hooks the Pro add-on needs for department permissions. No visible change, no database change.

= 1.8.3 =
Adds developer hooks for company profiles (Pro). No database or settings changes; letters, links, emails and verification pages are unchanged.

= 1.8.2 =
Adds hooks for add-on statuses (used by the Pro approval workflow). No database or settings changes; existing letters, links and emails are unchanged.

= 1.8.1 =
Adds two developer hooks for the Pro add-on. No database or settings changes; letters, links and pages look exactly as before.

= 1.8.0 =
New tabbed settings, a visual template editor with preview, page margins and a setup checklist. No database changes. All employees, letters, links, QR codes and settings stay as they are, and existing templates print exactly as before.

= 1.7.0 =
Adds translation, reference numbers, a second verification detail, privacy tools, bulk issue and new verification pages. The small database update runs automatically. Existing letters, links, QR codes and settings keep working; new options start off.

= 1.6.0 =
Adds statuses, reissue, expiry, fixed letter wording, roles, logs and backup. After updating, download the offered backup, then click "Run the update". Existing letters, links, QR codes and settings keep working.

= 1.5.1 =
Fixes the company logo preview in Settings and clears the Plugin Check error and warnings. No changes to your employees, letters, settings or verification links.

= 1.5.0 =
QR codes are now generated on your own site, and the public lookup forms gain abuse protection. Your employees, letters, settings and printed verification links are not changed. After updating, review Settings > General > Public Lookup Protection.

= 1.4.3 =
Recommended for everyone. Fixes saving of custom letter types and protects your data: nothing is deleted on uninstall unless you tick the new "Delete all plugin data" option. No changes to your existing employees, letters or verification links.

= 1.4.2 =
Text and documentation update. No changes to how the plugin works.

= 1.4.1 =
Small admin fix: the Delete buttons in Settings > Other Letters now line up with the Edit buttons.

= 1.4.0 =
Adds the Other Letters system with nine new letter types. After upgrading, open Settings > Other Letters and click "Reset Templates to Default" to load the full template text for these letter types.

= 1.1.4 =
Letters are now rendered live. Use the "Convert to Live Rendering" button in Settings > Styling to convert letters created before this version.

== License ==

This plugin is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 2 of the License, or any later version.
