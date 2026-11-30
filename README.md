# Alumni registration site

The homepage opens with a 30-year Pearl Anniversary welcome for Evergreen Academy. Its hero photo and header logo use the school's image in `assets/`; the homepage QR code opens the registration page at `register.php`. Registration is available for alumni, parents/guardians, and guests. Parent registrations include one or more student names and classes. Submitted personal information is not listed publicly.

## Database setup

1. Start your MySQL Server.
2. In MySQL Workbench, open and execute `schema.sql` to create the alumni, parent/student, guest, community-account, memory-wall, live-stream, and committee tables and seed the 13 sub-committees and their member slots. Existing registrations are preserved; the committee seed keys prevent duplicate seed records if you execute the script again.
3. Configure the database connection using `ALUMNI_DB_HOST`, `ALUMNI_DB_NAME`, `ALUMNI_DB_USER`, `ALUMNI_DB_PASSWORD`, and `ALUMNI_DB_PORT`, or update the fallback values in `config.php`.
4. Open `/alumni-registration/` through the PHP web server to view the anniversary homepage and registration QR, or `/alumni-registration/register.php` to open the form directly.
5. The homepage features the Digital Head Committee. Open `/alumni-registration/committee.php` to browse all 13 leadership and sub-committees with filtering and member search.
6. Open `/alumni-registration/visitor.php` for a directory of the public webpages. The registration page links to separate alumni, parent/guardian, and guest forms.

The current local preview URL uses `127.0.0.1`; alumni on other devices cannot use that QR. Share the QR only after hosting the site at an address their phones can reach. Use HTTPS and a dedicated MySQL account before collecting real alumni information publicly.

## Anniversary pages and slideshow

The homepage links to the 30-year documentary page (`documentary.php`), anniversary live-events page (`live_events.php`), and public memory wall (`memory_wall.php`). The documentary remains a placeholder until its video is supplied, and the event schedule remains a placeholder until the details are confirmed. The live-events page displays the stream when the admin configures it and marks it live.

An administrator can configure the public stream from `admin.php`. Start a YouTube Live or Facebook Live broadcast, select the USB or built-in camera in that platform, then paste its public video/live URL into the admin form and mark the broadcast live. The site embeds the provider’s stream; it does not capture the camera directly. Viewers need a public, embeddable stream, and the hosted site must use HTTPS.

Add JPG, JPEG, PNG, or WebP photos to `assets/slideshow/` to populate the homepage slideshow. Files are shown in filename order, with keyboard-accessible previous/next, dots, and pause controls. With no added photos, the existing school image remains the fallback.

## Memory wall accounts

New alumni, parent/guardian, and guest registrations create a wall account when a password is set. Keep the registration reference code and password to sign in. Existing registrants can activate once at `/alumni-registration/wall_account.php` using the reference code and phone number on their registration, then choose a password. Wall posts are immediately public and display the registered name; each post requires explicit public-name consent. Signed-in users can remove their own posts.

## Admin access

Open `/alumni-registration/admin.php` and sign in to view alumni, parent/guardian, and guest registrations. Parent records include the student names and classes submitted with that registration. Credentials are required for every records-page request, including refreshes and pagination. The default username is `admin`; set `ALUMNI_ADMIN_USERNAME` to override it. Set `ALUMNI_ADMIN_PASSWORD_HASH` in the PHP web server's environment. The admin page stays disabled until a valid password hash is configured. Generate a hash with PHP:

```sh
php -r "echo password_hash('replace-with-a-strong-password', PASSWORD_DEFAULT), PHP_EOL;"
```

Set `ALUMNI_ADMIN_PASSWORD_HASH` to the generated hash, not the password. Keep these environment variables private and use HTTPS when accessing the admin page.

Open `/alumni-registration/admin_committee.php` to add, edit, or delete committee members and upload or remove their JPEG, PNG, or WebP photos. Admin credentials are required for each page view and each change. Edit a student slot and clear its TBA checkbox when you know the member's name. Uploaded images are stored under `uploads/committee/`.
