# Event Registration — WordPress Plugin

A small WordPress plugin for event registrations, built as a portfolio project.
It reflects the kind of custom functionality I implemented professionally,
such as congress ticket reservations on client websites.

## Features
- Shortcode form: `[event_registration event="Congress 2026"]`
- Registrations stored as a private custom post type, visible in wp-admin
- Admin list columns for participant email and event name
- Security basics: nonce verification, input sanitisation (`sanitize_text_field`,
  `sanitize_email`), output escaping (`esc_html`), no direct file access

## Tech
PHP · WordPress Plugin API · Custom Post Types · Shortcodes · Post Meta

## How to run
1. Copy the `event-registration-plugin` folder into `wp-content/plugins/`
   (rename the folder to `event-registration` if you prefer).
2. Activate **Event Registration (Portfolio Project)** in wp-admin → Plugins.
3. Add `[event_registration event="My Event"]` to any page.
4. Registrations appear in wp-admin → Event Registrations.

Tested locally with LocalWP / XAMPP before publishing.

## Roadmap
- Confirmation email on registration
- Seat limit per event
- CSV export of participants
- Settings page in wp-admin
