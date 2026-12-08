# BoardEase System Overview

## 1. What BoardEase Does

BoardEase is a web application for discovering and managing boarding houses and rooms near NEMSU Cantilan Campus. Visitors can search listings, compare rates and amenities, view property locations, and send inquiries. Verified owners manage their own properties, while administrators manage shared site settings and owner accounts.

BoardEase supports property discovery and inquiries. It does not create tenant accounts, record tenancies, process bookings, or handle rent payments.

## 2. Technology Stack

| Area | Technology |
|---|---|
| Server-side application | PHP 8 |
| Database access | PHP PDO with prepared statements |
| Production database | MySQL |
| Local development database | SQLite |
| Page structure | HTML rendered by PHP |
| Styling and responsive layout | CSS, custom styles, Bootstrap 5.3 |
| Browser behavior | Vanilla JavaScript and Bootstrap JavaScript |
| Homepage animation trial | anime.js loaded from a CDN |
| Maps | Leaflet with OpenStreetMap tiles |
| Owner verification email | Gmail SMTP over STARTTLS, configured privately |
| Hosting model | PHP-compatible shared hosting; local Windows preview uses PHP's built-in server |

The project does not use a PHP framework or require a Node/npm build step. The homepage anime.js trial is optional and is not required for the rest of the system.

## 3. Application Architecture

BoardEase follows a server-rendered PHP architecture:

1. A visitor's browser requests a PHP page.
2. PHP checks the request, session, permissions, and submitted data as needed.
3. PHP uses PDO to read from or write to the configured database.
4. The server returns HTML for the browser to display.
5. Browser JavaScript handles interactions such as the mobile navigation, image previews, maps, and optional homepage animation.

Most application pages are individual PHP files rather than routes handled by a framework. Shared functions, security checks, and page layout are kept in `includes/`.

## 4. Frontend

The frontend is mobile-first and uses semantic HTML, Bootstrap 5.3, Bootstrap Icons, and custom CSS. It provides public house and room discovery, filters, property profiles, image galleries, inquiries, maps, and separate admin and owner workspaces.

Key frontend behavior includes:

- Responsive layouts for phones, tablets, and desktop screens.
- Search and filters for room type, guest policy, price, and amenities.
- Maps and location pickers using Leaflet.
- Image previews and room photo galleries.
- Accessible labels, focus styles, image alternative text, and reduced-motion support.
- A subtle anime.js entrance animation on the homepage when motion is allowed.

The homepage animation is a progressive enhancement: the page content remains visible if JavaScript or the animation CDN is unavailable.

## 5. Backend

PHP handles page rendering, validation, authentication, authorization, file uploads, email verification, and database operations.

Examples of backend responsibilities:

- `login.php`, `register.php`, `forgot-password.php`, `reset-password.php`, and email verification pages manage account access and recovery.
- `listing.php`, `house.php`, and `room.php` display public property information.
- `inquiry.php` validates and stores visitor questions for listings without a verified owner; verified-owner listings use Guest Chat.
- `api/chat.php` handles Guest Chat, while `admin/messages.php` gives each owner an inbox scoped to their assigned houses.
- Pages under `admin/` provide administrator and owner management features.
- `api/houses.php` returns property data in JSON for the map.
- Shared functions and security helpers live under `includes/`.

User-provided values used in database queries are passed through PDO prepared statements. Server-side validation is used even when a form also has browser-side checks.

## 6. Database

The project uses MySQL on the hosted site and SQLite for local development. Both store the core application data. PDO provides a consistent PHP interface for connecting to either database.

Main data entities include:

| Table | Purpose |
|---|---|
| `users` | Administrator and owner accounts |
| `categories` | Shared guest-policy categories |
| `boarding_houses` | Property details, location, owner, and cover image |
| `rooms` | Room type, monthly rate, capacity, amenities, and availability |
| `room_images` | Room photo filenames and cover-photo selection |
| `inquiries` | Questions sent by visitors about rooms |
| `app_settings` | Public site settings managed by administrators |
| `password_reset_tokens` | One-time, hashed tokens for owner password recovery |

Foreign keys connect houses to owners and categories, rooms to houses, images to rooms, and inquiries to rooms. Related room and inquiry records are removed when their parent records are deleted, according to the schema's cascade rules.

Image files are stored in upload folders; the database stores their filenames rather than the image contents.

## 7. User Roles and Permissions

| Role | Main capabilities |
|---|---|
| Visitor | Browse and filter public listings, view maps and photos, and send an inquiry without signing in |
| Owner | After email verification, create and manage their own houses, rooms, photos, and inquiries |
| Administrator | Manage public site settings, shared guest-policy categories, and existing owner accounts; assign eligible legacy houses where needed |

Role checks control access to protected pages. Property ownership is also checked, so an owner cannot manage another owner's houses or related rooms, photos, and inquiries.

## 8. External Services and APIs

- **Leaflet:** Displays interactive maps in the browser.
- **OpenStreetMap:** Supplies map tiles. Attribution is shown where required; no API key is needed for the configured tiles.
- **Browser Geolocation:** Can help an owner place a property pin after the visitor grants permission. Manual map placement remains available.
- **Gmail SMTP:** Sends owner email-verification messages when valid private mail settings are configured and the host permits outbound SMTP connections.
- **CDNs:** Bootstrap, Bootstrap Icons, Leaflet, and the optional anime.js trial are loaded externally. Pages should keep their essential content usable if an optional animation library is unavailable.

## 9. Security

BoardEase includes these security controls:

- Passwords are stored with PHP's `password_hash()` and checked with `password_verify()`.
- PDO prepared statements are used for queries that contain user input.
- Output is escaped before it is rendered into HTML.
- State-changing forms use CSRF tokens verified on the server.
- Sessions are regenerated after login and configured with protected cookie settings.
- Login attempts are rate-limited; repeated failures trigger a temporary pause.
- Owner registration requires email verification. Verification tokens are random, stored as hashes, expire, and can only be used once.
- Owner password recovery uses emailed, single-use reset links that expire after one hour; requests are rate-limited and return a generic response that does not reveal whether an account exists.
- Administrators use authenticator-app MFA with recovery codes; MFA secrets are encrypted using a private key.
- Authorization checks enforce both account role and property ownership.
- Image uploads are limited to JPEG, PNG, or WebP, checked by MIME type, limited to 10 MB per image, and assigned random filenames.
- Security response headers are sent, with HSTS enabled only over HTTPS.
- Private configuration and uploaded user files should not be committed to a public source repository.

Security also depends on deployment settings. Hosted deployments should use HTTPS, disable displayed PHP errors, use unique credentials, restrict access to private configuration, and remove or disable the first-administrator setup page after use. These controls are a security baseline, not a guarantee that the application or hosting environment is free of vulnerabilities.

## 10. Hosting and Runtime

### Local development

On Windows, `run_boardease.bat` starts PHP's built-in development server on port `8001`. The launcher selects SQLite and sets the local base URL, so local testing does not need to connect to the hosted MySQL database. The local server can be opened on the same laptop or on another device connected to the same trusted network.

The PHP built-in server is for development and demonstration only; it is not a production web server.

### Hosted deployment

The hosted application requires a PHP-compatible web host and a MySQL database. Hosting configuration belongs in the server's private `config/config.php`; do not upload the developer's private local configuration. Upload directories must be writable, and the host's PHP upload limits must support the desired image size.

## 11. Important Project Folders

| Path | Contents |
|---|---|
| `admin/` | Administrator and owner dashboards and management pages |
| `api/` | JSON endpoints used by browser features such as the map |
| `assets/css/` | Site-wide and homepage styles |
| `assets/js/` | Browser-side scripts, including map markers and homepage animation |
| `config/` | Example configuration, private configuration, and database connection logic |
| `docs/` | Project specification, presentation material, and system documentation |
| `includes/` | Shared page layout, authentication, validation, CSRF, and security helpers |
| `sql/` | Database schema and optional sample data |
| `uploads/` | House, room, and site image files |

## 12. Scope Boundaries

BoardEase displays advertised monthly rates and room availability supplied by owners. It does not track residents, decide who occupies a room, collect payment details, calculate rent balances, process transactions, or provide a booking workflow. Renters and owners arrange tenancy and payment matters outside the system.

## 13. Related Documentation

- [Project specification](./SPEC.md)
- [Presentation and demo script](./PRESENTATION_AND_DEMO_SCRIPT.md)
