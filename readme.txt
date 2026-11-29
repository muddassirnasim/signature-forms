=== Signature Forms ===
Contributors: muddassirnasim
Tags: signature form, e-signature, multi-step form, form builder, contact form
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.4.11
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build multi-step forms with an e-signature (draw, type or upload), email notifications, PDF copies and captcha.

== Description ==

Signature Forms lets you build professional multi-step forms that collect signatures. Visitors can draw, type or upload their signature on any device. Each submission is saved, emailed and copied to a clean PDF.

Use it for applications, consent forms, client intake, agreements, registrations and any form that needs a signed record.

= Form builder =

* Drag-and-drop editor with 20 field types: name with salutation, email, phone, text, paragraph, number, URL, dropdown (single or multiple), radio buttons, checkboxes, date, time, address, file upload, consent, e-signature, hidden field, section heading, text block and page break.
* Multi-step forms with numbered steps or a progress bar. Each step is checked before the visitor moves on.
* Conditional logic: show or hide any field based on other answers. The rules are checked again on the server.
* Default values and prefill from the page address, such as `{query:name}`, `{user_email}` or `{date}`.
* Limits and scheduling: opening and closing dates, a maximum number of submissions, and logged-in users only.

= E-signature =

* Three ways to sign: draw with a finger, mouse or stylus; type your name in a handwriting style; or upload an image of your signature.
* Signatures are saved as PNG files and shown in emails, entries and PDFs, with the method used.

= After submission =

* Show a thank-you message, or send visitors to any page on your site or to an external address.

= Email notifications =

* Any number of notifications per form, each with its own recipients (several addresses, separated by commas).
* Email routing sends each submission to different people depending on the answers.
* Conditions decide whether a notification is sent.
* Customise the sender, Reply-To, CC, BCC, subject and HTML body. Attach the PDF, the signature image or uploaded files.
* Send through your website's mail server, or through your own SMTP account.
* Email Delivery screen: every send attempt, its result, and the exact error when one fails, with a suggested fix.

= Entries and PDFs =

* Entries screen with search, filters, bulk actions and CSV export.
* Every submission can be viewed, downloaded or opened as a PDF. The PDF uses your site logo and accent colour.

= Security and spam protection =

* Honeypot field and per-visitor rate limiting.
* Optional captcha: Google reCAPTCHA (v2 or v3), hCaptcha or Cloudflare Turnstile.
* Every field is validated on the server. Uploads are checked by file type and size, and stored in folders that cannot be listed or run as scripts.

= Works with your site =

* Shortcode `[esign_form id="..."]`, a block editor block, and Elementor's Shortcode widget.
* Mobile-friendly layout that works on phones, tablets and desktops.
* Webhook to send each submission to Zapier, Make, n8n or your CRM.

= External services =

This plugin connects to the following external services only when you turn them on:

* **Google reCAPTCHA** (if chosen as the captcha): loads `https://www.google.com/recaptcha/api.js` and checks visitor tokens at `https://www.google.com/recaptcha/api/siteverify`. [Terms](https://policies.google.com/terms) · [Privacy](https://policies.google.com/privacy)
* **hCaptcha** (if chosen): loads `https://js.hcaptcha.com/1/api.js` and checks tokens at `https://api.hcaptcha.com/siteverify`. [Terms](https://www.hcaptcha.com/terms) · [Privacy](https://www.hcaptcha.com/privacy)
* **Cloudflare Turnstile** (if chosen): loads `https://challenges.cloudflare.com/turnstile/v0/api.js` and checks tokens at `https://challenges.cloudflare.com/turnstile/v0/siteverify`. [Terms](https://www.cloudflare.com/website-terms/) · [Privacy](https://www.cloudflare.com/privacypolicy/)
* **Webhook** (if you enter a URL): sends each submission as JSON to the address you choose.
* **SMTP server** (if you turn on SMTP): sends emails through the mail server you enter.

No data is sent to these services unless you enable them.

== Installation ==

1. In your dashboard, go to Plugins → Add New Plugin and search for "Signature Forms". Or upload the plugin's ZIP file under Plugins → Add New Plugin → Upload Plugin.
2. Activate the plugin.
3. Open Signature Forms in the admin menu. A sample NEA form is created for you. Edit it, or create a new one.
4. Copy the form's shortcode, `[esign_form id="ID"]`, and paste it into any page. You can also add the Signature Form block in the block editor.
5. Open Signature Forms → Settings, check the sender address and send a test email.
6. Open Signature Forms → Email Delivery to confirm that emails are being delivered.

== Frequently Asked Questions ==

= Do emails need an SMTP plugin? =

No. Emails use your website's mail server by default. If emails do not arrive, turn on SMTP under Settings, or use an SMTP plugin. The Email Delivery screen shows the exact error for any email that fails.

= What if an email is not delivered? =

Every submission is saved in Entries first, so no answers are lost. If no email reaches your team, a backup copy goes to the backup recipients under Settings (the site admin by default). Failed emails are retried automatically, and an admin alert appears if one still cannot be delivered.

= Why does the sender address matter? =

Mail sent from a free address such as Gmail is often rejected when your website sends it. By default, emails come from noreply@ your website domain. You can change this under Settings.

= Can I use my own signature style? =

Yes. The Signature field can allow drawing, typing or uploading, and each option can be switched on or off. You can also change the ink colour and the height of the signature box.

= Is the signature legally binding? =

Signature Forms records who signed, when, from which address and how the signature was made. Whether that is enough for a particular document depends on the law where you are and the type of agreement. Check with a legal professional if you need certainty.

= Can I send a copy of the PDF to the person who filled in the form? =

Yes. Add a notification sent to the email field, and turn on the PDF attachment in its Advanced tab.

= Where are the uploaded files and signatures stored? =

In your uploads folder, under esign-forms. The folders are protected from direct listing and script execution. Deleting an entry also deletes its files.

= Does the plugin store personal data? =

Yes, it stores the answers that visitors submit, in the database, until you delete them. Use the Entries screen to delete them. The plugin does not add any tracking.

== Changelog ==
= 1.4.11 =
* Fixed the form stuck on "Sending…": the visitor gets their confirmation straight away, and emails are sent right after, so a slow mail server can no longer hold the form.
* Mail server connections give up after 20 seconds instead of waiting.
* Plain form submissions (without JavaScript) use the same fast path.
= 1.4.10 =
* Emails show the site name as text in the header. The email logo setting has been removed, so emails no longer depend on images that some inboxes block.
= 1.4.9 =
* The email logo preview in Settings shows the logo URL you type, as you type.
= 1.4.8 =
* Never miss a submission: if no email reaches your team (notification off, conditions not met or sending failed), a backup copy with all the answers goes to the backup recipients (the site admin by default).
* Failed emails are retried automatically after 10 minutes, 1 hour and 6 hours.
* If the mail server refuses attachments, the email is sent without them with a link to the entry.
* A problem creating the PDF no longer stops the email.
* An admin alert appears when an email still cannot be delivered after all retries.
* Entries show Sent, Retrying, Failed or Not sent for each submission.
= 1.4.7 =
* Email Delivery now checks your domain's SPF, DKIM and DMARC records and shows step-by-step fixes for anything missing, so form emails reach the inbox instead of Spam.
* Clearer wording: "Sent" means the mail server accepted the email.
= 1.4.6 =
* If the mail server refuses a sender address that is not on your website domain, the email is sent again from the no-reply address, so it still arrives.
* The sender address field shows a warning when the address is not on your website domain.
= 1.4.4 =
* Every form now emails the team and sends the person who filled it in a confirmation.
* Confirmations go to the first email field the visitor filled in, whatever it is named.
* Existing forms with an email field receive the confirmation once after updating.
* The form builder warns when a form has no email field.
= 1.4.3 =
* All emails are sent from a no-reply address on your website domain by default.
* Replies go to the person who filled in the form.
= 1.4.2 =
* Clearer messages for visitors: a summary lists the fields to check, each linked to its field.
* Required fields are marked, and buttons read Continue and Back.
* Friendlier error text, including a clear message when the form cannot be sent.

= 1.4.1 =
* SMTP and captcha keys are stored encrypted.
* Redirect and webhook addresses must start with http or https.
* Deleting an entry removes only its own uploaded files.
* PDF and CSV downloads open safely in every browser.

= 1.4.0 =
* Renamed to Signature Forms.
* Developer credit card on the Forms and Settings screens.
* Email Delivery screen: send log, exact error for failed emails, health checks and suggested fixes.
* Default sender uses your website domain.
* PDF redesign with your site logo, sections and page numbers. View and download from each entry.
* Responsive email layout that uses your site logo by default.
* Mobile-friendly admin screens.
* Security and coding-standard fixes: prepared database queries, WordPress filesystem API, escaped output.

= 1.1.0 =
* Multiple email notifications with routing, conditions, CC, BCC, Reply-To and attachments.
* Draw, type or upload signatures.
* Redirect after submission, scheduling and submission limits.
* New fields: file upload, time, URL, hidden; multi-select dropdowns; conditional logic.
* Webhook, PDF and captcha support.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.4.2 =
Clearer messages and buttons for visitors. Your forms and settings are kept.

= 1.4.1 =
Stored SMTP and captcha keys are now encrypted. Your settings are kept.

= 1.4.0 =
Renamed to Signature Forms. Your forms, entries and settings are kept. Adds the Email Delivery screen.
