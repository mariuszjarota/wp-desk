<div align="center">

<img src="assets/wp-desk-icon.svg" alt="WP Desk" width="96" height="96">

# WP Desk

**A shared inbox for your website forms.**<br>
Collect submissions from any form plugin, answer them from inside WordPress and keep every conversation in one place.

[![License: GPL v2+](https://img.shields.io/badge/license-GPL--2.0--or--later-2271b1.svg)](LICENSE)
![WordPress 6.5+](https://img.shields.io/badge/WordPress-6.5%2B-2271b1)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4)
![No dependencies](https://img.shields.io/badge/dependencies-none-00a32a)

</div>

<p align="center">
  <img src="docs/screenshot-list.png" alt="WP Desk inbox as a list: status tabs, bulk actions and a table of tickets" width="920">
</p>

## Why

Form plugins are good at collecting messages and bad at what comes next. The answer ends up in somebody's mailbox, the history is scattered, and nobody can tell whether a request was handled. WP Desk turns every submission into a **ticket** with a status and a conversation, so the whole thing feels like a small helpdesk (think Zammad or osTicket) without leaving the WordPress admin and without a server of its own.

## Features

- **Two layouts, one click apart.** A clear **list** (ticket, subject with a preview of the last message, sender, source, status, last activity) with status tabs, search, bulk actions and paging, in the spirit of osTicket. Or a **board** with a column per status where you drag a card to change its status. WP Desk remembers your choice.
- **Finds your forms by itself.** Installed form plugins are detected automatically and start feeding the desk right away; Settings lists the forms it found and how many tickets each source produced. Each source has an on/off switch.
- **Reply from the desk.** Write the answer in the ticket; it goes out by e-mail with your signature, a `Reply-To` of your choice and the ticket number in the subject (`Re: Quote request [#1042]`).
- **Nothing gets lost.** A reply is saved before it is sent. If the mail server refuses it, the message stays in the thread marked *Not delivered*.
- **Internal notes** that are never mailed, and **Log customer reply** to paste an answer that arrived by e-mail into the thread.
- **Statuses**: New, Open, Pending, Solved. Choose the status a reply sets (default: Pending).
- **Works with the forms you already have.** Detected automatically, with an on/off switch per source in *Desk → Settings*; see the table below. Anything else can send tickets through one PHP action.
- **New ticket notifications** and an optional **auto-reply** to the customer.
- **Import** of earlier submissions (currently from *Dobry Elektryk: Formularz*), idempotent and silent.
- **Private by design.** Tickets live in your own database as private, non-public post types. No external service, no tracking, no data leaves your site except the mails you send.
- **Light.** No dependencies, no build step, no custom tables. Assets load only on the Desk screens.

<p align="center">
  <img src="docs/screenshot-board.png" alt="WP Desk board: New, Open, Pending and Solved columns with ticket cards" width="920">
</p>

<p align="center">
  <img src="docs/screenshot-ticket.png" alt="A ticket: conversation, internal note, reply composer and details" width="760">
  <br>
  <img src="docs/screenshot-settings.png" alt="WP Desk settings: detected form plugins with on/off switches" width="760">
</p>

## Supported forms

| Source | Hook used | Notes |
| --- | --- | --- |
| Contact Form 7 | `wpcf7_before_send_mail` | |
| WPForms | `wpforms_process_complete` | entry ID prevents duplicates |
| Gravity Forms | `gform_after_submission` | composite name fields are joined |
| Fluent Forms | `fluentform/submission_inserted` (and the legacy name) | |
| Ninja Forms | `ninja_forms_after_submission` | |
| Elementor Pro forms | `elementor_pro/forms/new_record` | |
| Dobry Elektryk: Formularz | `de_form_lead_saved` | plus one-click import of old submissions |
| **Any other form** | `wpdesk_submit` action | always on |

> **Status of the adapters.** Each adapter is covered by automated tests that feed it the payload documented for that plugin's hook. They have **not yet been run against the live plugins**. If one of them misbehaves on your site, please [open an issue](../../issues) with the plugin version; the field mapping is small and easy to fix.

How fields are mapped: the first e-mail-like value becomes the customer's address; fields labelled or typed as name, phone, subject and message fill the matching ticket fields (English and Polish labels are recognised); everything else is listed under *Details* in the ticket.

## Install

**With [WP-Store](https://github.com/mariuszjarota/wp-store)** (GitHub catalog, installer and updater): open **WP-Store → Sources**, make sure the `mariuszjarota` owner is listed, find `wp-desk` in the plugin catalog and install it. Updates arrive through the normal WordPress update screen. The repository ships a `wp-store.json` manifest and keeps tests and docs out of the GitHub source archive that WP-Store installs.

**Manually:**

1. Download the latest `wp-desk.zip` from [Releases](../../releases).
2. In WordPress open **Plugins → Add New → Upload Plugin**, choose the ZIP and activate it.

Then open **Desk → Settings** to review the detected sources and set your sender name and address. Nothing needs to be switched on by hand: a form plugin you install later starts sending tickets automatically.

Requires WordPress 6.5+ and PHP 7.4+. Mail is sent with `wp_mail()`, so pair it with an SMTP plugin for reliable delivery.

## Send tickets from your own code

```php
do_action( 'wpdesk_submit', array(
	'name'    => 'Maria Jensen',
	'email'   => 'maria@example.com',
	'subject' => 'Quote request',          // optional
	'message' => 'Hello, could you quote…',
	'phone'   => '+48 600 000 001',        // optional
	'source'  => 'my-form',                // optional label
	'ref'     => 'order-1042',             // optional: the same ref is never imported twice
	'fields'  => array( 'City' => 'Springfield' ), // optional extra details
) );
```

`wpdesk_create_ticket( $data )` does the same and returns the ticket ID.

### Hooks

| Hook | Type | Purpose |
| --- | --- | --- |
| `wpdesk_capability` | filter | Capability required to use the desk (default `manage_options`). |
| `wpdesk_detected_forms` | filter | Add or change the forms shown per source in Settings. |
| `wpdesk_ingest_data` | filter | Adjust or reject (return `false`) a submission before the ticket is created. |
| `wpdesk_ticket_created` | action | `( $ticket_id, $data )` after a ticket exists. |
| `wpdesk_reply_sent` | action | `( $ticket_id, $result )` after a reply was recorded. |
| `wpdesk_status_changed` | action | `( $ticket_id, $status )`. |

## Roadmap

- Read customers' e-mail replies back into the ticket (IMAP or an inbound webhook)
- Assignees, tags, canned replies and saved filters
- Attachments
- REST endpoint for intake from external forms
- Translations (the interface is English; a Polish translation is planned)

## Development

```bash
php tests/run.php     # no WordPress needed: tests run against small stubs
```

Pushes to `main` run PHP 7.4/8.2/8.3 linting, the test suite, Semgrep, a WordPress 7.1.5/7.2 install check and a package/upgrade test, then publish `wp-desk.zip` as a GitHub Release. Versions are derived from [Conventional Commits](https://www.conventionalcommits.org/) (`feat:` minor, `feat!:` major, anything else patch), so do not edit the version header by hand.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

---

<sub>Made by [Mariusz Jarota](https://www.mariuszjarota.pl). "WP Desk" is an independent open-source project and is not affiliated with any commercial WordPress vendor of a similar name.</sub>
