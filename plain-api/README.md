# Plain PHP API (in progress)

Replaces `laravel-admin-api` one part at a time. Needs PHP 8.1+ with pdo_mysql, mbstring, fileinfo, gd and zip (gd is for images; zip is for Word, Excel and PowerPoint attachments).

1. Copy `config.sample.php` to `config.php` and set your database account.
2. Stop the Laravel server (both use port 8001).
3. From the project root run:
   `php -S 127.0.0.1:8001 -t plain-api/public plain-api/public/index.php`

Done: routing, database, sessions, CSRF, CORS, role check, all `/api/auth/*` endpoints, `/api/site-settings`, `/api/dashboard`, contact form, `/api/messages`, `/api/public/*`, media/document downloads, `/api/homepage/*`, the four category types, `/api/options`, `/api/health`, campuses, colleges, departments, programs, news, announcements, events, media, documents, faculty, users and roles.
Not done: every other endpoint (they return 404).
