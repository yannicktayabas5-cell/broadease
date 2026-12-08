# Build prompts (for you, not for Copilot)

Open Copilot Chat in **Agent mode**. Paste one prompt at a time. Run the app in the browser and test before the next prompt. Commit after each working step.

**1. Foundation**
```
Read docs/SPEC.md. Create the folder structure from section 3, sql/schema.sql and sql/seed.sql (section 4), config/config.example.php, config/db.php using PDO, the includes/ files (header with viewport tag and Bootstrap 5 CDN, footer, auth, csrf, functions), and assets/css/style.css with the theme from section 9.
```

**2. Login and dashboard**
```
Following docs/SPEC.md, build login.php, logout.php, role checks in includes/auth.php, and admin/dashboard.php with the stat cards.
```

**3. Categories and boarding houses**
```
Build the Categories CRUD and the Boarding Houses CRUD for the admin as in docs/SPEC.md sections 5 and 9. Leave the map picker as a placeholder for now.
```

**4. Rooms and images**
```
Build the Rooms CRUD and the multi-image upload system following docs/SPEC.md sections 5 and 8.
```

**5. Public pages**
```
Build index.php, listing.php with all filters and sorting, room.php with the gallery, and the inquiry form, following docs/SPEC.md sections 6 and 9. Distance can be added in the next step.
```

**6. Map API**
```
Integrate Leaflet and OpenStreetMap following docs/SPEC.md section 7: the location picker in the boarding house form, map.php, api/houses.php, distance from the configured reference place and nearest sort, and the room page mini map. Use the site settings first, with config coordinates as fallbacks.
```

**7. Inquiries**
```
Build the owner-facing Inquiries management page, following docs/SPEC.md section 5. Do not add tenant accounts, tenant records, or payment features.
```

**8. Responsive and security review**
```
Review every page against docs/SPEC.md section 10 (responsive checklist) and the security rules in .github/copilot-instructions.md. List the problems you find, then fix them.
```

**9. Deployment prep**
```
Prepare the project for hosting following docs/SPEC.md section 11. Check for hard-coded localhost paths, display_errors settings, and file permissions for uploads.
```

## Tips
- If Copilot adds a framework or Composer, reply: "Use plain PHP only, as in the instructions."
- Skim every file Copilot writes. You must explain it during the presentation.
- Fill in `CAMPUS_LAT` and `CAMPUS_LNG` yourself (right-click the campus on openstreetmap.org and copy the coordinates).
