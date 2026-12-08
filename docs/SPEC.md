# BoardEase: Project Specification

## 1. Overview
A web app that lists boarding houses and rooms with photos, categories, rates, and map locations. Visitors search and filter listings, see the distance from the campus (NEMSU Cantilan), and contact owners through inquiries or Guest Chat. Owners manage their own boarding-house listings, rooms, and guest conversations.

Grading focus: CRUD (25%), API integration (20%), hosting (15%), UI and responsiveness (10%), database design (10%).

## 2. Roles
| Role | Login | Can do |
|---|---|---|
| Admin | Yes | Configure the public site, manage shared guest-policy categories and existing owner accounts, and assign existing unowned houses to a verified owner. Cannot create, edit, or delete owner listings. |
| Owner | Yes, after email verification | Self-register, verify their email, then create and manage their own houses, rooms, photos, inquiries, and guest conversations. Cannot change platform settings, manage owner accounts, or change global categories. |
| Visitor | No | Browse and filter listings, view photos and map, send an inquiry, or start a Guest Chat with an assigned owner without creating an account. |

The app does not create tenant accounts, store tenancy records, record or process rent payments, or collect payment details. Owners handle private tenant and payment matters outside BoardEase.

Owner email verification and Guest Chat notifications use Gmail SMTP over STARTTLS. Configure `MAIL_SMTP_HOST` (`smtp.gmail.com`), `MAIL_SMTP_PORT` (`587`), `MAIL_SMTP_USERNAME` (the Gmail account), `MAIL_SMTP_PASSWORD` (a Google App Password), and a matching `MAIL_FROM_EMAIL` in the private `config/config.php`. Never use the normal Google account password or commit SMTP credentials. The host must permit outbound SMTP connections.

## 3. InfinityFree Deployment Change Log

Keep this section as a deployment checklist. Replace the listed files together and refresh the browser; do not upload local export files or private credentials.

### Homepage and shared-navigation redesign

- `index.php` — homepage structure, hero actions, featured content, and current-page navigation state.
- `includes/header.php` — shared floating pill navigation, active/hover/focus states, mobile menu behavior, owner navigation badge, and owner-unread polling script.
- `assets/css/homepage.css` — homepage hero and floating-navbar presentation.
- `assets/css/style.css` — shared navigation, workspace/sidebar, and unread-badge styling.

### Shared login and owner-registration modal

- `includes/header.php` — shared form-only account-modal markup, Login nav trigger, and switchable login/owner-registration panels.
- `includes/footer.php` — modal panel switching and registration-state JavaScript.
- `assets/css/style.css` — centered desktop/mobile form-modal layout and styling.
- `login.php` — keep uploaded; it remains the server-side login, MFA, throttling, verification, and fallback endpoint.
- `register.php` — keep uploaded; it remains the server-side owner-registration, CSRF, validation, and verification-email endpoint.

### Public listing and detail redesign, if used on InfinityFree

- `listing.php` — house/room listing layout and filters.
- `room.php` — room-detail page layout.
- `map.php` — map page layout.
- `inquiry.php` — inquiry form handling and return behavior.
- `login.php` — login page layout.
- `register.php` — owner registration page layout.

### Owner Messages and unread badge

- `admin/messages.php` — compact “Send” reply button and owner-conversation unread badges.
- `assets/css/guest-chat.css` — Messages workspace and reply-form sizing.
- `includes/header.php` — owner sidebar unread count and badge markup.
- `api/chat.php` — owner-scoped unread-count API action and unread database updates.
- `assets/js/owner-unread.js` — sidebar badge polling every five seconds.
- `assets/css/style.css` — badge visibility and visual styling.

No SQL migration is required for the existing unread-badge implementation because it uses `chat_conversations.owner_unread_count` in the chat schema. Re-uploading `chat.json` or files under `.github/` is not needed for hosting.

Do not upload `config/config.php` or the `uploads/` contents. For a hosting update, preserve the InfinityFree `config/config.php`, database credentials, and already-uploaded images.

## 3. Folder structure
```
boardease/
  .github/copilot-instructions.md
  docs/SPEC.md
  sql/            schema.sql, seed.sql
  config/         config.example.php, config.php (git-ignored), db.php
  includes/       header.php, footer.php, auth.php, functions.php, csrf.php, security.php
  assets/         css/style.css, js/, img/
  uploads/        houses/, rooms/, site/   (user images, git-ignored except .gitkeep)
  api/            houses.php, chat.php (map and guest-chat JSON)
  admin/          dashboard.php, messages.php, settings.php, owners/, categories/, houses/, rooms/, inquiries/
  index.php  listing.php  room.php  map.php  inquiry.php  guest-chat.php  login.php  register.php  verify-email.php  resend-verification.php  forgot-password.php  reset-password.php  setup.php  account.php  logout.php  404.php
```

## 4. Database (MySQL, InnoDB, utf8mb4)
Create the database named `boardease` locally, then select that database before importing the SQL files. For shared hosting, create the database in the hosting control panel and import `sql/schema.sql` into the selected database; the hosting provider may add an account prefix to its name. `schema.sql` creates tables only and does not create or select a database. `seed.sql` is optional demo content and should be imported only when a populated sample site is wanted.

```sql
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','owner') NOT NULL DEFAULT 'owner',
  email_verified_at DATETIME NULL,
  email_verification_token_hash CHAR(64) NULL,
  email_verification_expires_at BIGINT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- categories = who can rent (Female only, Male only, Co-ed, Students only, Working professionals, Family or couple friendly)
CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE boarding_houses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  description TEXT,
  address VARCHAR(255) NOT NULL,
  latitude DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  category_id INT,
  cover_image VARCHAR(255),
  house_rules TEXT,
  contact_number VARCHAR(30),
  facebook_url VARCHAR(255),
  social_url VARCHAR(255),
  social_label VARCHAR(60),
  owner_user_id INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE app_settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE rooms (
  id INT AUTO_INCREMENT PRIMARY KEY,
  boarding_house_id INT NOT NULL,
  room_number VARCHAR(30) NOT NULL,
  room_type ENUM('bedspace','shared','solo','studio') NOT NULL,
  monthly_rate DECIMAL(10,2) NOT NULL,
  capacity INT NOT NULL DEFAULT 1,
  has_own_cr TINYINT(1) DEFAULT 0,
  has_wifi TINYINT(1) DEFAULT 0,
  water_electricity_included TINYINT(1) DEFAULT 0,
  allows_cooking TINYINT(1) DEFAULT 0,
  has_aircon TINYINT(1) DEFAULT 0,
  inclusions TEXT,
  status ENUM('vacant','occupied') NOT NULL DEFAULT 'vacant',
  FOREIGN KEY (boarding_house_id) REFERENCES boarding_houses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE room_images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  file_name VARCHAR(255) NOT NULL,
  is_cover TINYINT(1) DEFAULT 0,
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE inquiries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  contact VARCHAR(60) NOT NULL,
  message TEXT,
  status ENUM('new','answered') NOT NULL DEFAULT 'new',
  date_sent TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Guest Chat persistence is defined in `sql/schema.sql` and initialized for both SQLite development and MySQL hosting by `config/db.php`:

- `chat_conversations` associates a visitor email/name, a house, optional room, assigned owner, conversation status, unread counts, and a hashed visitor access token.
- `chat_messages` stores the ordered guest and owner messages. Visitors are not represented as user accounts.
- `chat_guest_links` stores hashes of additional expiring guest links emailed after owner replies; the raw link token is never stored in the database.
- `users.last_seen_at` records the owner's last heartbeat from the Messages inbox for the public active/away indicator.

Seed data (`sql/seed.sql`): the 6 categories above and 2 to 3 sample boarding houses with coordinates near the configured reference place, each with 2 to 4 rooms. Do not seed a shared administrator credential. The first administrator is created through `setup.php`; existing local admin accounts are preserved during upgrades.

## 5. CRUD modules
Every module needs working Create, Read, Update, and Delete. Each list page has a table, an Add button, and Edit and Delete per row.

| Module | Create | Read | Update | Delete |
|---|---|---|---|---|
| Categories | Add | List | Rename | Delete |
| Boarding houses | Form with map picker and cover image | List and details | Edit info and location | Delete (cascades rooms) |
| Rooms | Add to a house | List per house and details | Edit rate, capacity, flags, status | Delete |
| Room images | Upload photos | Gallery | Set cover | Delete photo and file |
| Inquiries | Visitor sends form | Owner list | Mark answered | Delete |
| Guest Chat | Visitor starts chat | Owner Messages inbox | Two-way replies and unread state | Conversations remain available in the inbox |

Business rules:
- Owners set each room's public availability (`vacant` or `occupied`) themselves. Capacity is listing information and does not track individual residents.
- BoardEase displays advertised monthly rates only; it does not calculate balances, record payments, or process transactions.
- Deleting a boarding house deletes its rooms and image files. Warn the admin first.
- Guest Chat is available only for houses assigned to a verified owner. Assigned listings use Guest Chat instead of the public inquiry form; retain the inquiry form as a fallback for houses without a verified owner. A visitor provides a name and email but does not create an account; the owner and visitor exchange messages in the thread.
- “Active now” means the owner has a recent heartbeat from the Messages inbox (within three minutes), not a promise of an immediate reply. Offline messages are saved and email notifications are attempted for both parties.
- The visitor receives a private return link by email when opening a conversation and after owner replies. Links expire after 90 days; each link is random and only its SHA-256 hash is stored. The link opens the property page and grants access to that visitor's conversation in the existing secure PHP session.
- Amounts are shown as `₱1,500.00`. Dates as `Nov 12, 2026`.

Auth: `setup.php` creates the first administrator only while no admin exists. Owners self-register through `register.php` and must verify their email before signing in or managing listings. Verification links are single-use and expire after 24 hours; owners can request another link through `resend-verification.php`. Owners can request password recovery through `forgot-password.php`; the email link is single-use, expires after one hour, and invalidates existing sessions when used. Reset requests are rate-limited and use a generic response that does not disclose whether an account exists. New owners can publish listings immediately after verification, without administrator approval. Admins cannot create owner accounts, but can edit or remove existing accounts; changing an owner's email requires verification at the new address. Each owner creates their own houses, which are automatically assigned to that owner. Property-management pages and writes are owner-only and enforce owned-house access, including rooms, photos, and inquiries. Admins may assign existing unowned legacy houses to a verified owner but cannot create, edit, or delete property records. An owner account with existing houses cannot be deleted until those records are removed. Only administrator and owner roles can sign in.

Site settings: the administrator can change the site name, home hero copy and background image, public contact details, and reference place name/coordinates. The reference point is used for maps and distance calculations. Existing `config/config.php` values remain fallbacks until database settings are saved.

## 6. Public pages and filters
- `index.php`: responsive landing page with an image hero, links to room search and house discovery, one compact clickable featured-house link above its room carousel (three cards visible on desktop, one full-width room card per swipe on mobile), a three-step visitor guide, live house/room counts, and site contact/footer links. Keep navigation in the shared header; do not add a fixed bottom room-search CTA. Use Inter for interface/body text, Playfair Display for main-page headings, and Crimson Pro for the boarding-house name and House rules profile headings.
- `houses.php`: searchable directory of boarding houses with a filter for houses that have vacant rooms. Show live availability based on each house's room statuses.
- `house.php?id=`: boarding-house profile with its photos, guest policy, location and map, rules, room availability and rates, and Guest Chat for assigned verified owners. Keep the inquiry form as a fallback for houses without a verified owner. Link back to the house directory and retain a separate action to browse rooms.
- `listing.php`: a prominent search above results for house name, room type, or room number, separate from structured filters. Preserve search and selected filters when sorting or applying either form. Filters (GET, combined with AND): guest policy category, room type, min and max monthly price, and amenity checkboxes (own CR, wifi, water and electricity included, cooking, aircon). Use plain-language groups, labeled controls, a visible active-filter count on mobile, and clear Apply/Reset actions. Sort: price low to high, price high to low, nearest to campus. Shows vacant rooms by default.
- `room.php?id=`: gallery, rate, inclusions, house rules, category, distance, mini map, and Guest Chat for assigned verified owners. Keep the inquiry form as a fallback for rooms without a verified owner, and retain a link back to the house profile.
- `house.php` and `room.php` expose Guest Chat instead of the inquiry form for verified-owner listings; listings without a verified owner retain the inquiry form as a fallback. The chat uses short polling for near-live updates on shared hosting; it does not require WebSockets or a visitor account.
- `admin/messages.php`: verified owners' private inbox. The owner workspace navigation shows a live unread guest-message total and clears it as conversations are read. Every conversation query and write must be scoped to the signed-in owner and an owned house; administrators do not receive access to private conversation content.
- `map.php`: all boarding houses on a map.
- `inquiry.php`: handles the inquiry form.
- Price brackets for the filter UI: below ₱1,000, ₱1,000 to 2,000, ₱2,000 to 3,500, above ₱3,500 (adjust to real prices near the campus).

The admin dashboard links to owner accounts, global guest-policy categories, and site settings. Owner dashboard cards show that owner's boarding houses, vacant and occupied rooms, and new inquiries.

## 7. Map API: Leaflet + OpenStreetMap (the required third-party API)
CDN, no key:
```html
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
```
Street tiles: `https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png` with the attribution "© OpenStreetMap contributors". BoardEase also offers Esri World Imagery as an optional satellite basemap; retain its required imagery attribution and follow Esri's service terms.

Config in `config/config.php`:
```php
define('CAMPUS_NAME', 'NEMSU Cantilan Campus');
define('CAMPUS_LAT', 9.3370070);   // NEMSU Cantilan school building pin from OpenStreetMap
define('CAMPUS_LNG', 125.9682163);
```
These coordinates identify the mapped "Department of Computer Studies - NEMSU Cantilan" building in OpenStreetMap (way 1137650160). Confirm the pin with the school before using measured distances for real listings.

Features (the API must have a real purpose):
1. **Location picker** in the admin boarding house form: click the map, drag the marker, or use the browser's opt-in current-location permission to set the pin. Save coordinates in hidden `latitude` and `longitude` fields, and show the saved marker when editing. Keep the readable address as a separate editable field; current location sets the map pin, not the address text. If location permission is unavailable or denied, the owner can still place the pin manually.
2. **Map page**: markers for all boarding houses and a different icon for the campus. Popups show the photo, name, category, lowest rate, distance, and a link. Data comes from `api/houses.php` (JSON).
3. **Distance from campus** with the Haversine formula (PHP or SQL), shown as "350 m from campus" or "1.2 km from campus". Used by the "nearest" sort and map/room details.
4. **Room page mini map** with the house and campus markers.

Haversine in SQL:
```sql
SELECT bh.*,
  (6371 * ACOS(
    COS(RADIANS(:campus_lat1)) * COS(RADIANS(latitude)) *
    COS(RADIANS(longitude) - RADIANS(:campus_lng)) +
    SIN(RADIANS(:campus_lat2)) * SIN(RADIANS(latitude))
  )) AS distance_km
FROM boarding_houses bh
HAVING distance_km <= :max_km
ORDER BY distance_km;
```
No payment gateway or payment API is used.

## 8. Images and uploads
- Files go in `uploads/houses/` and `uploads/rooms/`. The database stores only the file name.
- `uploads/.htaccess` should block script execution and directory listing. Add `.gitkeep` files and git-ignore the rest.
- `handle_image_upload($file, $targetDir)` in `includes/functions.php`: check the upload error, max 10 MB per image, real MIME with `finfo_file()` (`image/jpeg`, `image/png`, `image/webp`), confirm the image can be read and is at most 25 megapixels, random name `bin2hex(random_bytes(8)) . '.' . $ext` (extension from the MIME type), `move_uploaded_file()`, return the new name. Hosting PHP settings may impose a lower per-file limit and a total POST size limit for multi-image uploads.
- Admin: upload a cover photo for each house; optionally upload multiple room images while creating a room (`images[]`), with the first image as the cover, and manage/add/remove room images later. Deleting a room or house also deletes its image files.
- Display: cover on cards (placeholder if none), gallery on the room page, `loading="lazy"`, and `alt` text.
- Free hosts have storage and upload limits, so test uploads on the hosted site early.

## 9. UI/UX
Clean, friendly, mobile first. Most students browse on phones with slow connections.

Stack: Bootstrap 5.3 CDN, Bootstrap Icons CDN, and `assets/css/style.css` for the theme.

Theme (`:root`):
```css
:root {
  --primary: #245442;  --primary-dark: #173e32;  --accent: #a77946;
  --bg: #f3f0e8;  --surface: #fffdf8;  --text: #26352e;  --muted: #647168;
  --success: #27724e;  --warning: #a9681f;  --danger: #aa4136;  --radius: 14px;
}
```
Use a system sans-serif stack for body copy at 16 px and 1.5 line height, with restrained serif headings for an editorial feel. Use a layered warm-ivory background with subtle CSS-only paper grain and soft sage/brass color washes; keep off-white surfaces, deep forest-green primary actions, and muted brass accents. Buttons: primary forest green, secondary outline, danger red (delete only). Preserve strong text contrast and visible focus states.

Badges: vacant green, occupied gray, new inquiry blue, answered gray.

Page layouts:
- **Navbar**: BoardEase on the left, links Home, Find a Room, Map, Login. On mobile, the hamburger opens a compact floating menu so navigation does not push page content downward; tapping outside or pressing Escape closes it. Do not repeat these links in a shared footer. Show a fixed, accessible return-to-top control after the visitor scrolls down, on every page; position it clear of mobile sticky actions.
- **Home**: a single hero filling the viewport height below the navbar, using dynamic viewport units where supported and a cover-sized supplied local campus photo under a dark text-contrast overlay. Preserve the image aspect ratio; some edge cropping is expected on screens with different proportions. Include prominent map and secondary room-listing actions. Do not add content sections below it; use the navbar for page navigation.
- **Listing**: filter sidebar on desktop, offcanvas filters on mobile. Place a prominent house/room search above results, separate from structured filters. Group filter controls by guest policy, room setup, monthly budget, and must-have amenities; use clear labels, tappable amenity rows, active-filter count, and easy Apply/Clear actions. Preserve search and filters when submitting search, sort, or filter forms. Room cards use prominent cover photos, category and room-type badges, house and room name, location, a clear monthly price, and a visible details affordance; make the whole card open details. Use a responsive image-led card grid, show result count and sort dropdown, and retain an empty state with "Clear filters".
- **Room details**: gallery (main image and thumbnails, swipe on mobile), info, amenity icons, rules, mini map, and Guest Chat for verified-owner listings. Keep the inquiry form and sticky "Send inquiry" button only for listings without a verified owner.
- **Map**: full width, height about 70 vh, legend for the campus marker. On phones, use a compact heading and action row so the map starts near the top of the screen.
- **Login**: centered card with a clear error message.
- **First-time setup**: keep the welcome copy near the brand instead of pinning it to the bottom of a tall panel. On desktop, constrain the setup card to the viewport and let the administrator form scroll within its panel; on phones, use natural page scrolling to avoid nested scroll traps.
- **Admin/owner**: The owner workspace uses a compact dropdown showing the current page; its menu contains clearly labeled links, short descriptions, and Logout. The owner dashboard explains the setup sequence (category, house, rooms) and provides compact, touch-friendly linked status cards. Management pages briefly explain what owners can do there. Data tables retain their desktop layout and become labeled, stacked record cards on phone and narrow-tablet widths, with primary and secondary actions paired in a consistent grid and destructive actions clearly separated; all mobile action targets are at least 44 px tall. Empty states remain readable. Forms have labels above fields, delete confirmations explain what will be removed, and image previews appear before upload.

Feedback and states: Bootstrap alerts for results (auto-dismiss), disable the submit button after click, empty states for every list, a custom 404 page.

Accessibility: semantic HTML, `alt` on images, a `label` for every input, visible focus outlines, do not rely on color alone, enough text contrast. The shared return-to-top control has an accessible name and respects reduced-motion preferences.

Text: simple English, short labels.

## 10. Responsive layout for all devices
Put this in `includes/header.php`, so every page has it:
```html
<meta name="viewport" content="width=device-width, initial-scale=1">
```

| Device | Width | Bootstrap | Layout |
|---|---|---|---|
| Small phone | 320 to 575 px | default | 1 column, hamburger, offcanvas filters, stacked forms |
| Large phone / landscape | 576 to 767 px | `sm` | 1 to 2 columns |
| Tablet | 768 to 991 px | `md` | 2 columns |
| Laptop | 992 to 1199 px | `lg` | 3 columns, sidebars visible |
| Desktop | 1200 px and up | `xl`, `xxl` | 3 to 4 columns, centered container (about 1320 px) |

Rules:
- Write CSS mobile first (`@media (min-width: 768px)` and up). No fixed pixel widths for layout. Use the Bootstrap grid (`col-12 col-md-6 col-lg-4`), `rem`, flex, and grid.
- Images: `img-fluid`, `aspect-ratio`, `object-fit: cover`. Headings can use `clamp()`.
- Tables in `.table-responsive`; owner data tables become labeled record cards at phone and narrow-tablet widths and remain tabular on larger screens. Owner pages use a compact dropdown navigation that identifies the active page and exposes all destinations on demand. The mobile hamburger menu opens as an anchored overlay and does not shift page content. Forms single column on phones, two columns from `md`. Navbar `navbar-expand-lg`. Admin sidebar visible from `lg`, offcanvas below.
- Leaflet container needs an explicit height (`height: 70vh; min-height: 320px; width: 100%`) and `map.invalidateSize()` when shown inside a hidden tab, modal, or collapse. Do not let a full-screen map trap page scrolling on phones.
- Tap targets at least 44 x 44 px. No important actions behind hover.
- Test portrait and landscape, 320 px to 1920 px, and browser zoom up to 200%.

Testing: Chrome or Edge, F12, then Ctrl+Shift+M. Check iPhone SE (375), iPhone 12/14 (390), Pixel or Galaxy (360 to 412), iPad (768), iPad Pro (1024), laptop (1366), desktop (1920). Check every page type, then test on a real phone with the hosted URL.

Checklist:
- [ ] Viewport meta tag on every page
- [ ] No horizontal scrolling from 320 to 1920 px
- [ ] Tap targets at least 44 px
- [ ] Images scale and use `loading="lazy"`
- [ ] Tables scroll inside their container
- [ ] Map and gallery work by touch
- [ ] Forms are single column on mobile

## 11. Hosting and deployment
Must run on a public URL, not only localhost. Deadline: November 30 or December 1, 2026.

For local Windows development with SQLite, double-click `run_boardease.bat`. It starts PHP's built-in development server on all interfaces at port 8001, opens the laptop's detected LAN URL, and uses `BOARDEASE_BASE_URL` so links work from other devices on the same trusted Wi-Fi/LAN. `http://127.0.0.1:8001` remains available on the laptop. Allow PHP through Windows Defender Firewall on a private network if needed; guest Wi-Fi may isolate devices. Keep its console open while using the app. This development server is not for production or public internet.

Before uploading: use `config/config.php` created on the server, relative paths or a `BASE_URL` constant (no `localhost` in code), `display_errors` off in production, remove test and debug pages.
Set `DB_DRIVER` to `sqlite` for local SQLite development or `mysql` for hosting. `run_boardease.bat` selects SQLite with the local-only `BOARDEASE_DB_DRIVER` environment variable and sets the local `BOARDEASE_BASE_URL`; the configuration defaults to MySQL and the hosted base URL when those variables are unset. Database connection errors are reported instead of silently switching databases.

Steps (InfinityFree or similar):
1. Create the hosting account and website. Note the public URL.
2. Create a MySQL database. Note the host name (not `localhost`), database name, username, and password.
3. Import `sql/schema.sql` and `sql/seed.sql` with phpMyAdmin.
4. Upload all files to `htdocs` (FTP or the online file manager). Make sure `uploads/` is writable.
5. Create `config/config.php` on the server with the host's database details, default reference-place coordinates, a private 64-hex-character MFA key generated from 32 random bytes, `MAIL_FROM_EMAIL`, `MAIL_FROM_NAME`, and the absolute public `BASE_URL`.
6. Open the public URL and create the first administrator using the one-time setup page.
7. Confirm the hosting provider supports PHP `mail()` for owner verification messages. Sign in, configure site security, and enroll administrator authenticator MFA. Owners create their own accounts from the public registration page and must verify their email before managing or publishing listings.
8. Remove or disable `setup.php` after creating the administrator. Keep the MFA encryption key in the private configuration and keep a separate offline backup of it.

The schema and seed files are for fresh installs. Existing databases are not automatically stripped of legacy tenant/payment tables or records; the current app no longer reads or exposes them. Tenant-role accounts in an older database can no longer sign in.

Backups and restore:
- Enable the hosting provider's scheduled backups if available. Before code changes, database imports, or upgrades, export the MySQL database from phpMyAdmin and separately download `uploads/` and the private `config/config.php`.
- Store backup copies encrypted and outside `htdocs`, the repository, and shared public folders. Never upload database dumps or backup archives into the public site.
- Test restoration in a separate local copy or test database before relying on backups. Verify sign-in, listings, uploaded images, and administrator MFA; the original MFA encryption key is needed to read saved authenticator secrets.
- Record backup dates and keep at least one separate copy. Do not test a restore by overwriting the live database.

Hosted test checklist:
- [ ] Home, listing, and room pages load with images
- [ ] Filters and sorting work
- [ ] First-administrator setup works on a fresh install; existing administrator logins remain valid after upgrades
- [ ] Owners can manage only the houses they created and related records
- [ ] Public room details display house phone and valid social links
- [ ] Create, Read, Update, Delete work for every module
- [ ] Image upload and delete work
- [ ] Map loads, markers show, location picker saves coordinates
- [ ] Distance from campus is correct
- [ ] Pages work on a phone
- [ ] The URL is pasted on the instructor's Google Sheet
- [ ] Admin MFA enrollment, TOTP sign-in, and recovery codes work
- [ ] Login throttling and forced password changes work
- [ ] Owner registration sends verification email; expired/reused tokens fail; resend works
- [ ] Unverified owners cannot sign in or manage listings; verified owners can publish listings immediately
- [ ] Admin owner-management cannot create accounts and requires verified owners for legacy house assignment
- [ ] Database, upload, and configuration backups can be restored in a test copy

## 12. Security baseline
- Store passwords with `password_hash()` and verify them with `password_verify()`. Require the current password to change an account password.
- Use PDO prepared statements for queries containing user input, escape rendered values with `htmlspecialchars()`, and enforce role and record-ownership checks on every protected page and write.
- Require CSRF tokens on every state-changing request, including logout; logout must use POST, not a link or GET request.
- Use strict, cookie-only PHP sessions, regenerate the session ID after login, and set `HttpOnly`, `SameSite=Lax`, and `Secure` cookies on HTTPS. Send browser security headers and HSTS only over HTTPS.
- Restrict uploads to validated JPG, PNG, and WebP images, with random server-generated names and a 10 MB per-image limit. Disable directory listing and block executable file types in upload directories. Confirm the hosting PHP upload and POST size limits permit the required upload size.
- Keep `config/config.php` and uploads out of source control. On hosting, use HTTPS, disable displayed PHP errors, use a unique database password, and remove or disable first-admin setup after creating the administrator.
- Login attempts are limited per account-and-IP pair: five failures trigger a 15-minute pause. Successful sign-in clears the counter.
- Owner self-registration requires email verification before access. Verification tokens are random, stored as SHA-256 hashes, single-use, and expire after 24 hours. Configure Gmail SMTP, `MAIL_FROM_EMAIL`, `MAIL_FROM_NAME`, and an absolute `BASE_URL`; delivery depends on the host permitting outbound SMTP connections.
- Owner password recovery uses random one-time tokens stored as SHA-256 hashes. Reset links expire after one hour; requests are rate-limited and return a generic response. Successful resets revoke existing sessions and invalidate other outstanding reset links. Password reset email uses the configured Gmail SMTP connection and requires the host to permit outbound SMTP.
- Guest Chat requires CSRF verification for all writes, validates house/room ownership relationships, limits message sizes, applies a per-session start cooldown and a per-conversation message cooldown, escapes visitor content in the browser, and never exposes a conversation by sequential ID alone. Guest return tokens are random, hashed in storage, and expire after 90 days. Owner API access checks the verified owner session and house assignment on each request. Email delivery failures are surfaced in the chat UI; the message itself remains saved.
- Administrators must use authenticator-app TOTP and receive one-time recovery codes. TOTP secrets are encrypted using a private 32-byte `MFA_ENCRYPTION_KEY`; losing this key can prevent admin MFA verification, so keep its offline backup.
- Admins can reset owner passwords. Reset accounts must choose a new password at their next sign-in, and existing sessions are revoked. Changing an owner's email clears verification and requires verification at the new address. Admin account lockout or lost MFA requires hosting-provider support.
- Use hosting-provider scheduled backups plus manual database, upload, and configuration backups before changes. Restore only in a separate test environment first.

Presentation (December 3 or 4): demonstrate on the hosted site the problem, main features, CRUD, the map API and how it works, the database structure, and the challenges. Be ready to explain every file.
