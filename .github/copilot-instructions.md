# Instructions for GitHub Copilot: BoardEase

BoardEase is a PHP + MySQL web app for finding and managing boarding houses in the Philippines. It is a school final project (CRUD app + third-party API + online hosting).

**Always read `docs/SPEC.md` first.** It contains the full details: roles, pages, database schema, CRUD modules, map integration, image uploads, UI/UX, responsive rules, and hosting.

## Tech rules
- Plain PHP 8.x only. No Laravel, no Composer packages, no frameworks.
- MySQL with PDO and prepared statements for every query that uses user input.
- Front end: HTML, CSS, vanilla JavaScript, Bootstrap 5.3 via CDN plus a custom theme. Mobile first and responsive.
- Map: Leaflet + OpenStreetMap from a CDN (no API key).
- Must run on free shared hosting (InfinityFree type): no shell, no Node build step, only PDO MySQL, GD, and fileinfo.

## Security rules (always follow)
- Passwords: `password_hash()` and `password_verify()`.
- Escape all output with `htmlspecialchars()`.
- Prepared statements only. Never concatenate user input into SQL.
- Every admin-only page starts with `require_role('admin')`; owner management pages start with `require_owner()`. Only admin and owner accounts may sign in.
- CSRF token on every POST form, verified on the server.
- Uploads: JPG, PNG, WebP only, max 10 MB per image, check MIME with `finfo`, random file names, never trust the original name. Hosting PHP upload and POST size limits may be lower.
- No hard-coded credentials. Use `config/config.php` (git-ignored) and provide `config/config.example.php`.
- Regenerate the session ID after login. Session cookie must be `httponly`.

## Code style
- One responsibility per file. Shared code goes in `includes/`.
- Clear names (`get_vacant_rooms()`, not `fn1()`).
- Short comments that explain why. The students must explain the code in their presentation.
- Validate input on the server. Flash message after create, update, and delete. Confirm before delete.

## Git
Conventional Commits: `type(scope): description` (feat, fix, docs, refactor, chore). Never commit `config/config.php` or files inside `uploads/`.
