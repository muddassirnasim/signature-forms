=== Signature Forms Pro ===
Contributors: muddassirnasim
Tags: e-signature, signature form, multi-step form, form builder, contact form
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later

Multi-step form builder with e-signature (draw, type or upload), email notifications, PDF copies, file uploads and captcha.

== Description ==
Professional multi-step forms with e-signatures, email notifications and PDF copies.

= Form builder =
* Drag & drop builder with 20 field types: name (with salutation), email, phone, text, paragraph, number, URL, dropdown (single/multi), radio, checkboxes, date, time, address, file upload, consent/GDPR, e-signature, hidden, section heading, HTML block, page break.
* Field options: required, half/third width, placeholder, default value & prefill ({query:param}, {user_email}…), min/max characters with live counter, prefix/suffix, read-only, help text, CSS class.
* Conditional logic: show/hide any field based on other answers (all/any rules, 10 operators) – enforced on the server too.
* Multi-step forms with numbered steps or progress bar, validation per step.

= E-signature =
* Three ways to sign: Draw (finger, mouse, stylus), Type (name rendered as handwriting) or Upload (photo/scan of a signature).
* Saved as PNG, embedded in emails, entries and PDF, with the signing method recorded.

= After submission =
* Show a message or redirect to a page / custom URL (optionally new tab).
* Schedule open/close dates, submission limits, logged-in users only.

= Email notifications =
* Unlimited notifications per form, each with: multiple recipients, email routing by answers, conditions (send / don't send if…), From name/email, Reply-To, CC, BCC, attachments (PDF, signature, uploaded files), HTML body with merge tags.
* Optional built-in SMTP + test email; works with any SMTP plugin.

= Entries, PDF & integrations =
* Entries list with search, filter, view, print, PDF download, CSV export, bulk delete, resend emails.
* Automatic A4 PDF per submission (no external library).
* Webhook (JSON) for Zapier, Make, n8n, Google Sheets, CRMs.

= Security =
* Honeypot, rate limiting, Google reCAPTCHA v2/v3, hCaptcha, Cloudflare Turnstile.
* Strict upload validation (extension + real file type), protected upload folders, cache-safe nonces.

== Installation ==
1. Plugins → Add New → Upload Plugin → choose esign-forms.zip → Activate.
2. Signature Forms Pro → All Forms → open "NEA Form" (created automatically) and copy its shortcode.
3. Paste the shortcode into a page (Shortcode block or Elementor Shortcode widget), or use the "eSign Form" block.
4. Signature Forms Pro → Settings: set the From email and SMTP, then send a test email.
5. In the form → Email Notifications, set your recipients (comma-separated) and → Behaviour to choose a redirect page.

== Merge tags ==
{all_fields} {all_non_empty_fields} {form_name} {entry_id} {name} {signature} {site_name} {site_url} {admin_email} {date} {user_ip} and {field_key} for any field.

== Changelog ==
= 1.3.1 =
* Developer credit card on the Forms and Settings screens, with a link to the WordPress.org profile.
= 1.3.0 =
* New Email Delivery screen: every email attempt, sent or failed, with the exact error and a plain-language fix.
* Health checks for the sending method, sender address and the last test email.
* Default sender is now noreply@your-domain, so mail is far less likely to be rejected.
* Test email shows the reason when it fails.
* Renamed to Signature Forms Pro for clearer search results.
= 1.2.0 =
* Redesigned PDF: site logo, title band, styled sections, framed signature and page-numbered footer.
* Entry screen: View PDF opens in a new tab (print from there); Download saves the file.
* Emails use your site logo by default; set a different one under Signature Forms Pro → Settings.
* Responsive email layout: field tables stack on phones.
* Mobile-friendly admin: full-screen notification editor, stacked tables and larger touch targets.
* Summary cards on the Forms screen.
* Security and coding-standard fixes: prepared database queries, WordPress filesystem API, escaped output, documented exceptions.
= 1.1.2 =
* Form styling and scripts now load inside the Elementor editor preview and other page builders.
= 1.1.1 =
* Forms now work without JavaScript: a normal submit redirects or shows the success message, and errors are listed on a page.
* Success and redirect handling fixed for plain posts.
= 1.1.0 =
* Multiple email notifications with routing, conditions, CC/BCC/Reply-To and attachments.
* Signature: Type and Upload modes.
* Redirect after submission, scheduling and submission limits.
* New fields: file upload, time, URL, hidden; multi-select; conditional logic.
* PDF generation, webhook integration, captcha (reCAPTCHA, hCaptcha, Turnstile).
= 1.0.0 =
* First release.
