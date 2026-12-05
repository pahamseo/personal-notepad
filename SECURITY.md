# Security Policy

## Scope

Personal Notepad is a small, self-hosted PHP application intended for one person on a hosting account they control. It stores notes and authentication configuration as JSON files.

This project has not undergone an independent security audit. Do not treat it as a hardened service for highly sensitive information.

## Reporting a Vulnerability

Please do not publish exploit details, authentication secrets, personal notes, or other sensitive information in a public GitHub issue.

Report suspected security vulnerabilities privately to:

**S. S. Tumengkol**  
Independent Researcher  
Email: [sst@multimodalentity.org](mailto:sst@multimodalentity.org)

When reporting, include:
- The affected version or commit.
- The hosting environment and PHP version.
- A concise description of the issue and its potential impact.
- Reproduction steps or a proof of concept that does not expose real user data.

Please allow the maintainer reasonable time to investigate and prepare a fix before publicly disclosing the issue. There is currently no published service-level response or remediation timeframe.

## Deployment Requirements

### Protect the first-run setup

**This is the most important deployment requirement.**

On an installation without `storage/auth.json`, the application generates a TOTP secret and displays it in the setup page. The first person who reaches the uninitialized application can register that secret in their authenticator and activate it.

Before the first public visit:

1. Enable HTTPS.
2. Restrict access to the notepad directory using hosting-level directory privacy/password protection or an IP allowlist.
3. Keep that restriction enabled while completing the first-time Google Authenticator setup.
4. Verify that the intended owner can log in.
5. Only then remove the temporary hosting-level restriction, if normal public reachability of the login page is required.

Do not assume that an uninitialized installation is safe to expose to the public.

### Protect private storage

- Keep `storage/auth.json` private. It contains the TOTP secret used to generate valid login codes.
- Keep `storage/notes.json` private. It contains the user's notes.
- Keep the included `storage/.htaccess` file in place on Apache-compatible hosting.
- The root `.htaccess` also denies direct access to selected configuration and data-file extensions.
- Do not deploy on Nginx alone without equivalent server-level rules denying HTTP access to `/storage/`; Nginx does not read `.htaccess`.
- Do not commit `auth.json`, real notes, backups, logs, or hosting credentials to Git.

Use the least-permissive file and directory permissions supported by the hosting provider. The application attempts to set the authentication file to mode `0600`, but actual enforcement depends on the host's filesystem and PHP configuration.

### Use HTTPS

Serve the application only over HTTPS. TOTP codes are short-lived, but they must not be transmitted over an unencrypted connection.

Ensure the hosting environment uses secure session-cookie settings. The current application calls PHP `session_start()` with the runtime's default cookie configuration; administrators should verify or enforce `Secure`, `HttpOnly`, and an appropriate `SameSite` policy at the PHP/server level.

## Current Security Controls

The current source code includes:

- TOTP verification using HMAC-SHA1, 6-digit codes, and a 30-second time step.
- Verification tolerance for the previous, current, and next time step.
- A server-validated arithmetic CAPTCHA.
- A session-based CSRF token for authentication forms and note API requests.
- Session ID regeneration after successful activation and login.
- A session-scoped login attempt limit: after eight failed OTP attempts, that PHP session is temporarily blocked for five minutes.
- JSON storage written through temporary files and rename operations.
- A 2 MB content limit per note.
- `Cache-Control: no-store` on authentication and JSON responses.
- `X-Content-Type-Options: nosniff` and `X-Frame-Options: DENY` headers on the authentication page, plus configured headers in the included root `.htaccess`.

These controls reduce some common risks but do not constitute a complete security boundary.

## Known Limitations

The following limitations are known from the current implementation:

1. **First-run ownership is not independently verified.** The first visitor to an uninitialized installation can obtain the setup secret. Hosting-level access restriction is required during activation.
2. **Login throttling is session-scoped.** The eight-attempt/five-minute limit is stored in the PHP session. It is not a global IP-based or server-wide rate limiter and can be bypassed by creating new sessions.
3. **No built-in recovery workflow.** There is no self-service TOTP reset, recovery-code system, or administrator recovery interface. Keep a secure offline backup of the TOTP secret.
4. **No explicit logout control or application-level session timeout** is currently implemented. Access remains tied to the PHP session and the hosting/PHP session lifecycle.
5. **Session cookie policy uses PHP defaults.** The application does not explicitly set secure cookie attributes before starting the session.
6. **Apache-specific protections are not portable to every web server.** `.htaccess` rules do not protect files when served by Nginx unless equivalent server configuration is added.
7. **Concurrent writes are not a collaborative workflow.** Multiple simultaneous edits may overwrite one another because the JSON store is a simple file-based store.

## Backups and Incident Response

- Back up `storage/notes.json` and `storage/auth.json` to a secure location.
- Encrypt backups and restrict access to them.
- If the TOTP secret may have been exposed, restrict access to the application immediately and replace the secret through a controlled reinitialization procedure. Do not delete authentication files on a live installation unless you understand the resulting first-run setup behavior.
- If private notes may have been exposed, restrict access, preserve relevant logs, and assess which data was accessible.

## Supported Versions

Security fixes, if provided, will target the latest code on the repository's default branch unless a specific release is explicitly listed here.

No separate long-term-support branches are currently maintained.

---

**Project:** Personal Notepad  
**Author:** S. S. Tumengkol, Independent Researcher  
**Publisher:** PahamSEO Academy  
**Contact:** [sst@multimodalentity.org](mailto:sst@multimodalentity.org)  
**Copyright:** © 2026 S. S. Tumengkol
