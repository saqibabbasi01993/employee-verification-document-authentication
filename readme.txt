=== Employee Verification & Document Authentication - HR Letters, QR Verification & ID Cards ===
Contributors:      skfreelancers, saqibabbasi
Tags:              qr code, document verification, certificate verification, employee, hr
Requires at least: 5.8
Tested up to:      7.2
Stable tag:        2.1.0
Requires PHP:      7.4
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Issue HR letters with a QR code that banks, embassies and employers scan to confirm they're genuine on your own website. Fewer verification calls.

== Description ==

**Every experience letter and salary certificate you issue can be checked in seconds, by anyone, on your own website.**

https://www.youtube.com/watch?v=oHoEu-4RVug

Watch the 5-minute walkthrough on YouTube: [Employee Verification & Document Authentication - full walkthrough](https://www.youtube.com/watch?v=oHoEu-4RVug)

Fake and edited HR letters are more common than most organisations realise. When a bank reviews a loan, an embassy checks a visa file or a company hires someone new, they all need to know one thing: *did your organisation really issue this letter?* Today that usually means an email or a phone call to your HR team, and someone has to stop what they're doing to answer it.

Employee Verification & Document Authentication takes that job off your desk. Every letter you issue carries its own verification ID and QR code. Whoever receives the letter scans the code (or types the ID) and your website answers straight away: is the letter valid, who was it issued to, and when. If you've revoked it or it has expired, they see that too.

Visitors don't need an account, nothing goes through an outside service, and your employee data never leaves your WordPress site.

= Why organisations choose it =

* **Fewer verification calls and emails.** Banks, embassies and employers check letters themselves, any time of day, without waiting on HR.
* **Verifiers see exactly what was checked.** The result lists each check (found in your register, wording unchanged since issue, not revoked, still valid), shows a fingerprint that must match the one printed on the letter, warns visitors to trust only your official site, and offers a printable verification receipt.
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
* An issued letter is withdrawn with Revoke, never deleted by accident: only revoked or replaced documents can be deleted, after typing their verification ID.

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

= What is the fingerprint printed on a letter? =
A short code such as 3F2A-9C1B, made from the wording that was fixed when the letter was issued. The verification page shows the same code, so whoever holds the letter can compare the two: if the letter was edited after it was printed, its wording no longer matches what the page describes. Switch it on under Settings > Letters ("Print the fingerprint and verification address on documents"). Letters issued before version 1.6.0 that were never frozen have no fingerprint.

= Can I add a CAPTCHA to the verification forms? =
Yes. The forms have two hooks: the action `evda_lookup_form_fields( $form )` prints extra fields before the search button, and the filter `evda_lookup_validate( $ok, $form, $request )` checks them (return true, or a message to show). `$form` is "employee" or "document". Only typed searches are checked: a QR code or link always opens the result. The plugin itself never contacts a CAPTCHA service.

= Does the plugin show up in Site Health? =
Yes. Tools > Site Health checks the verification page, HTTPS, short links, the daily maintenance task, proxies that hide visitor addresses, your logo and signature, and whether verification results are served from a page cache. The same checks are on the plugin dashboard under "Setup health".

= What is a verification receipt? =
With Settings > Verification > "Show what was checked" switched on, a verifier can print the result as a receipt with the time of the check and a check reference such as CHK-1A2B-3C4D. If anyone later asks whether that check really happened, look the reference up under Activity Log > Public verifications > Find a check.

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

= 2.1.0 (December 15, 2026) =
* New: Action buttons at the top of Document details: Email again, Reissue, Freeze or Unfreeze content, Revoke or Reactivate. Reissue opens the new letter's details.
* New: Site Health checks: verification page published, HTTPS, short links, daily maintenance, proxies that hide visitor addresses, logo and signature, and (in the background) whether verification results are served from a page cache. Support details under Tools > Site Health > Info.
* New: Dashboard cards: "Recent checks" (the last 8 public checks, for users who can see the logs) and "Setup health" (for settings managers). The shortcode reference is folded away.
* New: Optional email to the employee when one of their documents is checked (Settings > Email, off by default): at most once per document per day, without the visitor's address.
* New: A one-time request for a review after the first time a visitor checks one of your letters. Never shown together with the Pro notice.
* For developers: CAPTCHA hooks on the public forms, action `evda_lookup_form_fields( $form )` and filter `evda_lookup_validate( $ok, $form, $request )` (typed searches only; links and QR codes are never challenged). Also filters `evda_document_detail_actions`, `evda_health_checks` and `evda_check_notice_email`.
* No database change. Verification pages, letters, links and QR codes are unchanged.

= 2.0.0 (December 8, 2026) =
* New: The verification page can list "What was checked": found in your register, content unchanged since issue, not revoked or replaced, within the validity period. If a letter's stored content no longer matches its fingerprint, the page warns the visitor and the check is logged as "content could not be confirmed". Settings > Verification > "Show what was checked".
* New: Official site warning on the verification page, with the address set under Settings > Verification (default: your site's own address).
* New: Fingerprint (for example 3F2A-9C1B) and "Check this document only at …" in the letter footer and on the back of ID cards. Settings > Letters.
* New: Printable verification receipt with the time of the check and a check reference (CHK-…). Staff can look a reference up under Activity Log > Public verifications > Find a check.
* New: A visitor who arrives from a QR code or link sees the result first, with "Check another document" below it. Typed searches keep the form on top.
* New: A helpful "Not found": what a verification ID looks like, a plain warning that the document may not be genuine, and an optional "Report a suspicious document" link (Settings > Verification).
* New: "Add a signature" step in the setup checklist, and a setting to leave out the "Date:" line under the letter title (the date is already in the header).
* Existing sites: your verification page and letters stay as they were until you switch the new options on (a notice on the Dashboard offers it). New sites get them switched on. The result-first order and the new "Not found" help apply to every site.
* Theme copies of templates/verification-document.php keep working; copy the new file to get the checks list, and templates/verification-checks.php to change the list itself.
* Display name: "Employee Verification & Document Authentication - HR Letters, QR Verification & ID Cards" (the plugin folder, slug and settings are unchanged).
* For developers: filters `evda_verification_checks( $checks, $doc )` and `evda_official_host`; add-on letter designs receive `fingerprint`, `official_host` and `date_line`; `EVDA_Audit_Log::record_verification()` returns the log row ID.
* No database change. Verification addresses, letter links and QR codes are unchanged.

= Older versions =
* The full changelog of every version is in `changelog.txt` in the plugin folder.

== Upgrade Notice ==

= 2.1.0 =
Document details action buttons, Site Health checks, dashboard "Recent checks" and "Setup health", optional email to employees when their document is checked, and CAPTCHA hooks. No database change.

= 2.0.0 =
Trust on the verification page: "What was checked" list, official site warning, fingerprint on documents, printable receipt, result first from QR codes, helpful "Not found". Existing sites keep their page and letters until they switch the new options on. No database change.

= 1.9.9 =
Letters and ID cards now fit phone screens, and issued letters can no longer be deleted by one click (Revoke instead; Delete only for revoked or replaced documents, with typed confirmation). Tested with WordPress 7.2. No database or settings change.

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
