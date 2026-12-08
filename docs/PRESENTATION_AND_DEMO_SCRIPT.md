# BoardEase Presentation and Demo Script

Use this as a 5-7 minute presentation. Replace the bracketed details before presenting. Do not show passwords, MFA secrets, App Passwords, database credentials, or the private `config/config.php` file.

## Before the presentation

- Open the public site in a browser and confirm the URL works. Use the HTTPS URL if HTTPS is enabled.
- Sign in to the owner account in a separate tab and confirm it can access the owner workspace.
- Make sure at least one boarding house, one room, and a few images are already available. Prepare these in advance so the demo does not depend on a slow upload.
- Have the admin account ready in a separate tab. Do not display its password or authenticator secret.
- Keep a few screenshots ready in case the free host, map tiles, or network responds slowly.
- Use a test inquiry address and non-sensitive demo details. Do not use real private tenant or payment information.

## Presentation script

### 1. Introduction

> Good [morning/afternoon]. We are presenting **BoardEase**, a web application for discovering and managing boarding houses and rooms near NEMSU Cantilan Campus.
>
> The problem we wanted to address is that people looking for accommodation often need to compare details that are scattered across posts or messages: location, room type, monthly rate, availability, amenities, and house rules. BoardEase brings those details into one searchable place and gives owners a way to manage their own listings.

### 2. Users and scope

> BoardEase has three user roles. Visitors can browse houses and rooms, filter listings, view locations, and send an inquiry. Owners register their own accounts, verify their email, and then manage their own houses, rooms, photos, and inquiries. Administrators manage site settings, shared renter categories, and existing owner accounts.
>
> Administrators do not create owner accounts or manage owners' listings. Owners create their own accounts and properties. BoardEase is for discovery and inquiries: it does not create tenant accounts, process rent, or handle bookings or payments.

### 3. Main features and technology

> Visitors can search and filter available rooms by factors such as guest policy, room type, price, and amenities. They can open a room or house profile to see photos, rules, contact information, and location.
>
> The map uses Leaflet and OpenStreetMap to show house locations and the campus reference point. The application calculates distance from campus to help users compare locations.
>
> The system is built with PHP and MySQL using PDO, with prepared statements for database queries. The interface uses responsive HTML, CSS, vanilla JavaScript, and Bootstrap. Images are validated by file type and size before being stored.

### 4. Security and hosting

> We included role checks so owners can manage only their own properties, password hashing, CSRF protection for forms, server-side input validation, and administrator two-step verification. Owner email verification is configured to use Gmail SMTP; successful delivery depends on the hosting provider permitting outbound SMTP.
>
> The application is deployed on shared PHP and MySQL hosting. Because it is a free shared host, response times and upload limits can vary. We optimized demo photos so the pages are quicker to load.

### 5. Transition to demo

> I will now demonstrate the visitor experience, followed by the owner and administrator workspaces.

## Live demo walkthrough

### A. Visitor experience

1. Open the public home page.
   - Say: “This is the public landing page. It introduces BoardEase and links to house discovery, room search, and the map.”
2. Open **Find a House** or **Find a Room**.
   - Search for a prepared demo house or room.
   - Apply one filter, such as room type or price, and point out the result count and listing details.
   - Say: “Visitors can narrow results using practical details instead of browsing every listing.”
3. Open a room or house profile.
   - Show its images, monthly rate, amenities, guest policy, rules, and contact/inquiry options.
   - Say: “The details page gives a renter the information needed to decide whether to contact the owner.”
4. Open the map.
   - Point out the campus and house markers. If tiles load slowly, explain the map while they load or use a prepared screenshot.
   - Say: “The map uses OpenStreetMap data and shows the property relative to the campus.”
5. If time and network allow, submit a clearly labeled test inquiry.
   - Say: “A visitor can send a question to the owner. This is an inquiry only, not a booking or payment.”

### B. Owner workspace

1. Sign in with the prepared demo owner account.
   - Say: “Owners have a separate workspace and can only manage their own properties.”
2. Open **Boarding houses** and show the prepared listing.
   - Point out the location/map pin and cover image controls.
3. Open **Rooms**.
   - Show the room form, including optional multiple photo upload during room creation. Explain that the first selected photo becomes the cover; photos can also be managed later.
   - Do not upload large images live unless the connection and host upload limits have already been tested.
4. Open **Inquiries**.
   - If a test inquiry exists, show how its status can be reviewed or marked answered.
   - Say: “Owners can follow up on visitor questions from this workspace.”

### C. Administrator workspace

1. Sign in with the prepared admin account and complete MFA if prompted.
2. Open **Categories** and show renter-policy categories.
   - Say: “These categories describe who may rent, such as students or families; room types such as bedspace are configured separately.”
3. Open **Site settings** or **Owner accounts**.
   - Explain that the administrator configures the public site and manages existing owner accounts, but owner accounts are created through owner self-registration.
4. Point out the MFA/security option if time allows.
   - Do not display setup secrets or recovery codes.

### D. Wrap-up

> That concludes the BoardEase demo. The main flow is: visitors discover and compare listings, owners manage their own property information, and administrators maintain shared platform settings. BoardEase keeps inquiries and discovery together while leaving tenancy arrangements and payments between the renter and property owner.
>
> Thank you. We are ready for your questions.

## Short fallback if the site is slow

> The application is running on free shared hosting, so the server or map tiles may respond slowly during the demo. I have prepared screenshots of the same pages. I will continue with the workflow explanation while the page loads.

If a protected page fails to load, do not repeatedly submit forms. Switch to the prepared screenshots, describe the intended workflow, and report the issue honestly rather than claiming the action succeeded.

## Quick questions to rehearse

**What problem does BoardEase solve?**  
It gives renters one place to compare boarding houses and rooms by location, price, room type, availability, and amenities, while owners manage their listings.

**What is the role of the map integration?**  
Leaflet displays house and campus markers using OpenStreetMap tiles. The site also calculates distance from the campus reference point.

**How do you protect accounts and data?**  
Passwords are hashed, forms use CSRF protection, database operations use PDO prepared statements, pages enforce role and ownership checks, and administrators use authenticator-based MFA.

**Can renters book or pay through the site?**  
No. BoardEase supports browsing and inquiries only. It does not create tenant accounts or process bookings, rent, or payments.

**Why might uploads or pages be slow on the demo site?**  
The application is on free shared hosting, where server performance and PHP upload limits are controlled by the provider. We resize and compress images to reduce download time.

**What would you improve next?**  
Possible next steps include testing with more real listings and users, improving hosting performance, and gathering feedback on the search and owner workflows.
