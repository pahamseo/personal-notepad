# Personal Notepad

**Your notes. Your server. Your privacy.**

A lightweight, self-hosted plain-text editor built with PHP and JSON
storage. It is designed for personal use on PHP hosting, including
shared hosting and cPanel, without a database, framework, Composer, or
third-party JavaScript libraries.

> This project is provided as-is. Review the security notes and test it
> in your own hosting environment before storing important information.

## Features

-   Plain-text editing with line numbers.
-   Save, update, open, list, and delete notes.
-   JSON-file storage; no MySQL database.
-   Google Authenticator-compatible TOTP login (6-digit, time-based
    codes).
-   Server-validated arithmetic CAPTCHA.
-   Light and dark themes.
-   Adjustable editor font size from 16 px to 36 px, in 2 px steps.
-   Font size and theme preferences saved in the browser.
-   Responsive layout for desktop and mobile screens.
-   Tab key inserts four spaces.
-   CSRF token validation for editor API requests.
-   Per-note content limit: 2 MB.

## Requirements

-   PHP 7.4 or newer.
-   PHP extensions: `json` and `mbstring`.
-   PHP functions: `random_bytes`, `hash_hmac`, and standard
    file/session functions.
-   Apache or LiteSpeed when using the included `.htaccess` protections.
-   HTTPS is strongly recommended.
-   The `storage/` directory must be writable by the PHP process.

**Nginx note:** `.htaccess` files are not processed by Nginx. If you use
Nginx without Apache, configure the web server to deny all direct HTTP
access to `/storage/` before deploying.

## Files

``` text
personal-notepad/
├── index.php
├── .htaccess
├── LICENSE
├── README.md
└── storage/
    ├── .htaccess
    └── notes.json
```

At runtime, the application creates `storage/auth.json` automatically.
Do not commit that file or publish it.

## Installation on cPanel

1.  Download or clone this repository.
2.  Upload the **contents** of the repository into a directory such as
    `public_html/notepad/`.
3.  Confirm that `index.php` and `.htaccess` are directly inside the
    `notepad/` directory.
4.  Confirm that `storage/` exists and is writable by PHP. Use the
    least-permissive ownership and permissions supported by your hosting
    provider; avoid making the directory world-writable.
5.  Enable HTTPS for the domain.
6.  **Protect the first-run setup before opening the application.** Use
    your hosting control panel's directory privacy/password protection
    or an IP allowlist so that only you can reach `/notepad/` during
    initial activation.
7.  Open `/notepad/` while that temporary protection is active.
8.  The first-run page creates `storage/auth.json` and displays a Base32
    secret key. In Google Authenticator, add an account manually:
    -   Account name: `Personal Notepad`
    -   Key: enter the displayed secret
    -   Key type: **Time based**
9.  Enter the current 6-digit code and solve the arithmetic CAPTCHA to
    activate TOTP.
10. Confirm that login works. Then remove the temporary hosting-level
    setup restriction if you want normal access through the
    application's TOTP login.

### Important first-run warning

The first visitor to an uninitialized installation can see the setup
secret and activate their own authenticator. The application does not
establish the owner's identity independently. Therefore, restrict access
at the hosting/server level **before the first visit** and keep that
restriction in place until you have completed activation.

Store a secure offline backup of the TOTP secret. Anyone who obtains the
secret can generate valid codes.

## Authentication details

-   TOTP uses HMAC-SHA1 with a 30-second time step.
-   Verification accepts the previous, current, or next 30-second time
    step to allow small clock differences.
-   The arithmetic CAPTCHA randomly selects one of three questions:
    `1 + 1`, `1 + 2`, or `1 + 3`.
-   CAPTCHA answers are checked on the server and expire after 10
    minutes.
-   The current implementation limits failed OTP attempts in the PHP
    session: after eight failures, that session is temporarily blocked
    for five minutes.

The login attempt limit is **session-scoped**, not a global IP- or
server-wide rate limiter. It should not be treated as a complete
brute-force defense.

## Storage and backups

-   Notes are stored in `storage/notes.json`.
-   TOTP configuration is stored in `storage/auth.json`.
-   The included `storage/.htaccess` denies direct HTTP access to the
    storage directory on supported Apache configurations.
-   Back up `notes.json` and `auth.json` securely. The TOTP secret is
    required to keep using the same authenticator.
-   Do not place passwords, API keys, recovery codes, or highly
    sensitive information in this notepad.

## Accessibility and editor controls

-   Default editor font size: 20 px.
-   Font size range: 16--36 px, adjusted in 2 px increments using **A−**
    and **A+**.
-   Line numbers follow the editor's font size and line spacing.
-   Light and dark themes are available.
-   Theme and font preferences are stored in the current browser's local
    storage; they are not synchronized between devices.

## Limitations

-   This is a plain-text editor, not a code IDE or rich-text word
    processor.
-   There is no multi-user account system.
-   There is no built-in password reset or TOTP recovery workflow.
-   There is no explicit logout control in the current version; access
    is tied to the PHP session.
-   `.htaccess` protections apply only when the hosting stack honors
    Apache-compatible `.htaccess` rules.
-   Concurrent editing from multiple browser sessions is not designed as
    a collaborative workflow.

## Security

Please read [SECURITY.md](SECURITY.md) before deploying the application
publicly.

Report suspected vulnerabilities privately to the project maintainer
rather than posting sensitive exploit details in a public issue.

## License

Released under the MIT License. See [LICENSE](LICENSE).

## Author

**S. S. Tumengkol**\
Independent Researcher\
Email: <sst@multimodalentity.org>

Published under **PahamSEO Academy**.

Copyright © 2026 S. S. Tumengkol.
