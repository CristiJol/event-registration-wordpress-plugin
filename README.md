# Event Registration — WordPress Plugin

A WordPress plugin for event registrations, built as a portfolio project.
It reflects the kind of custom functionality I implemented professionally,
such as congress ticket reservations on client websites.

## Features
- Shortcode form: `[event_registration event="Congress 2026" capacity="100"]`
- **Seat limit per event** with a live "seats left" counter and a sold-out state
- **Duplicate protection**: the same email cannot register twice for one event
- **Confirmation email** to the participant and a notification to the admin
  (both can be switched off in settings)
- **Settings page** in wp-admin: notification email, email toggles, default
  seat limit (Settings API, sanitised on save)
- **CSV export** of all participants (name, email, event, date), protected by
  a capability check and nonce, with UTF-8 BOM for correct diacritics in Excel
- Registrations stored as a private custom post type, with email/event columns
  in the admin list
- Anti-spam honeypot field
- Security basics throughout: nonce verification, input sanitisation
  (`sanitize_text_field`, `sanitize_email`), output escaping (`esc_html`,
  `esc_attr`), capability checks, no direct file access
- Clean uninstall: settings are removed, participant data is kept on purpose
- Translation-ready (text domain `event-registration`)

## Tech
PHP · WordPress Plugin API · Custom Post Types · Shortcodes · Post Meta ·
Settings API · `wp_mail` · `admin-post.php`

## How to run
1. Copy this folder into `wp-content/plugins/event-registration/`.
2. Activate **Event Registration (Portfolio Project)** in wp-admin → Plugins.
3. Add `[event_registration event="My Event" capacity="50"]` to any page
   (`capacity` is optional; omit it or use `0` for unlimited seats).
4. Registrations appear in wp-admin → Event Registrations; settings and the
   CSV export live under Event Registrations → Settings & Export.

For local email testing, use a plugin such as WP Mail Logging or a local
SMTP catcher, since `wp_mail` needs a working mail setup.

## Roadmap
- Multiple ticket types with different prices
- Check-in view with QR codes
- Gutenberg block as an alternative to the shortcode
