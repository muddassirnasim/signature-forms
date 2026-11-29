# Security Policy

## Supported versions

Security fixes are released for the latest version of Signature Forms.

## Reporting a vulnerability

Please do not report security problems in public issues.

Use GitHub's private reporting: open the repository's **Security** tab and choose **Report a vulnerability**. We aim to acknowledge reports within 3 working days and to publish a fix as quickly as possible.

Include the plugin version, your WordPress and PHP versions, steps to reproduce, and the impact you expect.

## Built-in protections

- Admin actions require the `manage_options` capability and a nonce.
- All database queries use `$wpdb->prepare()`.
- Output is escaped; submitted text is sanitised before storage.
- Uploads are checked by extension and real file type, stored in folders that cannot be listed or run as scripts, and deleted with their entry.
- SMTP passwords and captcha secret keys are encrypted at rest with a key derived from the site's security keys.
- Form submissions are protected by nonces, a honeypot and a per-visitor rate limit.
- Email headers are protected against injection; sender and recipient addresses are validated.
