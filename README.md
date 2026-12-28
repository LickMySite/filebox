# Filebox

A local file and note library built with PHP 8.5, MariaDB/MySQL, and vanilla
JavaScript. Upload files, attach notes, search and filter your library, and
preview supported formats without sending content to external services.

**This is a shared local workspace, not an authenticated cloud service.**
Anyone who can reach it can read, upload, edit, and delete items. Keep it on
localhost or a trusted development network.

## Features

- Multi-file drag-and-drop uploads with progress and per-file retry results.
- Search across names and notes; category filters, sorting, grid/list views.
- Dark interface with a show/hide navigation menu; its setting is saved in
  the current browser.
- Image, video, audio, PDF, and plain-text previews with previous/next navigation.
- Atomic filename/note edits and confirmed deletion.
- HTTP byte ranges for media seeking and bounded text previews.
- UTF-8 validation, CSRF-protected mutations, prepared SQL statements, and
  explicit errors.
- Private file storage, server-detected MIME types, and random storage names.
- **External drives catalog**: save a list of the files on external hard
  drives, browse/search it at any time, and play videos and audio or view
  pictures whenever the drive is plugged in. See [External drives](#external-drives).
- **Movie and TV details** from TMDB for cataloged videos: posters,
  descriptions, genres, year, runtime, and rating, saved locally so they show
  even when the drive is unplugged. See [Movie and TV details](#movie-and-tv-details).
- Favorites, video resume positions, movie filters, and ordered collections
  spanning connected or disconnected drives. See [Movie and TV details](#movie-and-tv-details).

## Architecture

This uses **lightweight MVC**, not a full framework:

```text
HTTP request -> public/index.php -> Router -> Controller
                                               |
                                           Service
                                               |
                                           Repository -> MySQL
                                               |
                                         private storage
Controller -> PHP view or JSON/stream response
```

- **Controllers** translate HTTP requests into application operations.
- **Services** own validation, upload/delete coordination, and preview policy.
- **ItemRepository** and **DriveRepository** are the persistence/model layer.
  They own SQL; no ORM is necessary for this small application.
- **Views** contain presentation, not database or request-handling logic.
- **Filebox namespaces** use Composer's PSR-4 autoloader.
- Dependencies are constructed explicitly at the application entry point.
  There is no service container, framework, or custom global-function loader.

This separation makes the code easier to test and extend without introducing
framework-sized complexity. Authentication is intentionally out of scope.

## Project structure

```text
app/
  Controllers/           Library, drives, JSON operations, file streaming
  Http/                  Request, response, router, session, HTTP errors
  Repositories/          Database access
  Services/              File storage, upload policy, drive scanning and
                         identification, range streaming, application operations
  Application.php        Route registration and error handling
  Database.php           Database connection factory
bin/
  setup.php              Non-destructive database/storage initialization
  scan-drive.php         Command-line drive cataloging
  lookup-media.php       Command-line movie/TV details lookup
  router.php             PHP development-server router
bootstrap/app.php        Autoloading and configuration
config/
  app.php                Defaults and environment configuration
  local.example.php      Optional local configuration template
database/schema.sql      Fresh-install schema
public/                  The intended web/document root
  index.php              Only HTTP PHP entry point
  .htaccess              Clean URL routing
  assets/                CSS, JavaScript, bundled Font Awesome
resources/views/         Library, drives, layout partials, error view
storage/
  uploads/               Private uploaded files
  logs/                  Private application errors
  posters/               Downloaded movie/TV posters
tests/                   PHP helper tests and Python HTTP integration tests
vendor/                  Composer-generated autoloader; not web assets
composer.json
composer.lock
```

Generated dependencies, local configuration, logs, and uploads are ignored
by Git. Keep both Composer files and the storage `.gitkeep` files.
Font Awesome remains under `public/assets/vendor` with its own license.

## Requirements

- PHP **8.2+**, with `mysqli`, `mysqlnd`, `fileinfo`, and sessions.
- MariaDB 10.4+ or MySQL 8+.
- Composer 2 for autoloader generation.
- Apache 2.4 with `mod_rewrite` and `AllowOverride All`, or PHP's built-in
  server for development.
- Python 3 only if running the HTTP integration tests.

No JavaScript build step or npm dependencies are required.

## Quick start with XAMPP

Run these from the project root. Start MySQL and Apache in XAMPP first.
If `composer` is not recognized, install [Composer 2](https://getcomposer.org/)
and select XAMPP's PHP executable during setup. The current working copy
already has its generated autoloader; Composer is needed for a fresh checkout
and for regenerating autoload metadata.

```powershell
Set-Location C:\xampp\htdocs\filebox
composer install
C:\xampp\php\php.exe bin\setup.php
```

If PHP is on your PATH, `php bin\setup.php` is equivalent.

The defaults use the local XAMPP database settings: `localhost:3306`, database
`filebox_system`, user `root`, empty password. Setup creates the database and
any missing tables and checks storage permissions. **It does not erase existing
rows or alter existing tables.** After updating Filebox, run setup again to add
new tables (for example, the external-drive catalog).

Open **http://localhost/filebox/**. The root `.htaccess` is a development
bridge that internally serves `public/` and blocks access to private folders.
The visible URLs do not contain `public` or `.php`. Nothing in the shared
XAMPP Apache configuration is modified by this project.

For manual setup through phpMyAdmin, create/select the configured database
and import [database/schema.sql](database/schema.sql).

### Recommended: a dedicated public-directory virtual host

For a normal deployment-style layout, configure Apache's document root to
`public/`, not the project root. For example, add a **new** virtual host to
your Apache configuration rather than replacing unrelated hosts:

```apache
<VirtualHost *:80>
    ServerName filebox.local
    DocumentRoot "C:/xampp/htdocs/filebox/public"

    <Directory "C:/xampp/htdocs/filebox/public">
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require local
    </Directory>
</VirtualHost>
```

Ensure the virtual-host configuration is included, add `127.0.0.1 filebox.local`
to the Windows hosts file, and restart Apache. Open http://filebox.local/.
The application detects its base URL and works at the domain root or under
a subdirectory; no hardcoded `/filebox` prefix is required.

### Alternative: PHP development server

MySQL must still be running:

```powershell
C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public bin\router.php
```

Open http://127.0.0.1:8080/. This server is for development only; it is not a
production web server. Keep it bound to localhost.

## Configuration

Defaults are in [config/app.php](config/app.php). To override them locally:

```powershell
Copy-Item config\local.example.php config\local.php
```

Edit `config/local.php`; it returns a PHP array and is ignored by Git.
Environment configuration is also supported:

| Variable                | Default            |
| ----------------------- | ------------------ |
| `FILEBOX_DB_HOST`     | `localhost`      |
| `FILEBOX_DB_PORT`     | `3306`           |
| `FILEBOX_DB_NAME`     | `filebox_system` |
| `FILEBOX_DB_USER`     | `root`           |
| `FILEBOX_DB_PASSWORD` | empty              |
| `FILEBOX_TMDB_KEY`    | empty              |

Local-file overrides take precedence over environment values. Use a
dedicated database account instead of XAMPP's root account if you extend
this beyond your development machine. Do not commit credentials.

The application upload cap is `upload_max_bytes` (default 100 MiB). The actual
per-file limit is the smallest of that cap, PHP's `upload_max_filesize`, and
`post_max_size` minus 64 KiB multipart overhead. It appears in the upload UI.
Changing PHP limits requires editing XAMPP's `php.ini` and restarting Apache.

`drives_allow_remote_add` (default `false`) controls whether drive folders can
be added from other computers. By default only requests from this computer
(127.0.0.1/::1) may add new folders, because adding one lets the web server
read media from that location.

## Routes and API

Paths below are relative to the application's base URL:

| Method     | Route                    | Purpose                                           |
| ---------- | ------------------------ | ------------------------------------------------- |
| GET / HEAD | `/`                    | Library page                                      |
| GET        | `/api/items`           | List files/notes, CSRF token, upload limit        |
| POST       | `/api/files`           | Upload one multipart `file`, optional `notes` |
| POST       | `/api/notes`           | Create a note from JSON `notes`                 |
| PATCH      | `/api/items/{id}`      | JSON `new_name` and/or `notes`                |
| DELETE     | `/api/items/{id}`      | Permanently delete an item                        |
| GET / HEAD | `/files/{id}`          | Inline preview or unsupported-format download     |
| GET / HEAD | `/files/{id}/download` | Force a download                                  |
| GET / HEAD | `/drives`              | External drives page                              |
| GET        | `/api/drives`          | Cataloged drives with connection status, CSRF token |
| POST       | `/api/drives`          | Catalog a folder/drive from JSON `path`, optional `name` (local only) |
| GET        | `/api/volumes`         | Currently connected drives                        |
| POST       | `/api/drives/{id}/scan`| Rescan a connected drive                          |
| PATCH      | `/api/drives/{id}`     | Rename a drive from JSON `name`                   |
| DELETE     | `/api/drives/{id}`     | Forget a drive's list (files are not touched)     |
| GET        | `/api/drive-files`     | Catalog search: `drive`, `kind`, `q`, `sort`, `offset`, `limit` |
| GET / HEAD | `/drive-files/{id}`    | Stream a cataloged file from a connected drive    |
| GET / HEAD | `/drive-files/{id}/download` | Download a cataloged file                   |
| GET        | `/api/media/status`    | TMDB key configured; videos pending / unmatched (optional `drive`) |
| POST       | `/api/media/lookup`    | Look up one batch; JSON `after`, optional `drive`, `retry` |
| GET        | `/api/media/search`    | Search TMDB: `type` (`movie`/`tv`), `q`, optional `year` |
| POST       | `/api/drive-files/{id}/media` | Fix a match: JSON `type`, `tmdb_id`, optional `season`/`episode`, or `ignore: true` |
| GET / HEAD | `/posters/{name}`      | A saved poster image                              |

Mutations require the session cookie and an `X-CSRF-Token` header obtained
from `/api/items`. Non-upload request bodies use JSON objects with
`Content-Type: application/json`. Uploads use `multipart/form-data`.

JSON responses retain a `success` flag. Errors include a user-facing
`message` and an appropriate HTTP status (400, 403, 404, 405, 413, or 500).
Creation returns 201 with the new `id`. Wrong methods return 405 and `Allow`;
unknown routes return 404.

List responses expose controlled `url` and `download_url` values, not storage
filenames or filesystem paths. Client-side categories use URL fragments
such as `#image`; they are views of the same library, not separate server pages.
The old `dashboard.php`, `handler.php`, and `file.php` endpoints have been
removed intentionally.

## Storage, previews, and limitations

- Uploaded content lives in `storage/uploads`, **outside the document root**.
  Files use random `.bin` names; display names are independent.
- MIME types are detected on the server. HTML, SVG, and source files are not
  executed as active web pages. Text is rendered literally.
- Text previews show the first **256 KiB**. Downloads return the complete file.
- Video/audio support depends on the browser and codec; PDF viewing depends
  on its built-in PDF viewer. Unsupported formats offer a download.
- Office documents and archives are not converted. No external preview
  services receive your files.
- Zero-byte uploads are allowed; standalone notes cannot be blank.
- Renaming never changes stored bytes. Edits are transactional; deletion
  coordinates database removal and file removal with rollback on failure.
  A database and filesystem are not a single atomic transaction: a process
  crash during deletion can leave a staged `.deleting-*` file for manual
  investigation. Uploads can similarly become orphaned if the process is
  terminated between storing bytes and inserting the database row.
- This is designed for a small local library: the list/search runs in the
  browser, with no pagination, background conversions, or thumbnail cache.

## External drives

The **External drives** page keeps a catalog of the files on your external
hard drives. Only file information (path, size, date, type) is saved in the
database; files are never copied, changed, or deleted.

1. Plug in the drive and open **External drives**.
2. Choose **Add a drive**, then pick a detected drive or type a folder such as
   `E:\` or `E:\Videos`. Filebox lists every file and sorts it into videos,
   audio, pictures, or other files.
3. Search, filter, and sort the list at any time, even when the drive is
   unplugged. On connected drives, videos and audio play and pictures display
   in the browser; other files (documents, archives, and so on) can be
   downloaded.
4. Use **Rescan** after changing the drive. Files that no longer exist are
   removed from the list; existing entries keep their links.

Use the star or preview button to mark favorites; select **Favorites only** to
find them. Browser-playable videos resume from the last saved position.
Genre, year, and minimum TMDB rating filters use saved movie and TV details,
so videos without those details do not match those filters. Open **Movie & TV
filters** to use or clear them.

Create a collection, then open a video, audio file, or picture and add it to
that collection. Select the collection to browse it in order, use the arrows
to reorder items, or remove items using the X. **Play collection** advances
automatically after audio and video, skipping disconnected items. Pictures
stay visible until you choose **Next**. Filters also apply to playback.
Favorites, progress, and collections are stored in the shared database, not
on the drives. Rescanning a drive keeps them for files that remain in the
catalog; removing a cataloged file or drive also removes its saved state and
collection memberships. Deleting a collection never deletes the actual files.

Scanning can also be done from the command line, which is convenient for very
large drives:

```powershell
C:\xampp\php\php.exe bin\scan-drive.php E:\ --name="Holiday videos"
C:\xampp\php\php.exe bin\scan-drive.php --all     # rescan every connected drive
C:\xampp\php\php.exe bin\scan-drive.php --list    # show cataloged drives
```

Notes:

- Drives are recognized by their volume serial number plus the folder inside
  the drive, so a drive is still found if Windows assigns it a different
  letter. Cloned drives sharing a serial number cannot be told apart, and
  reformatting a drive gives it a new serial (add it again).
- Hidden files/folders, system folders such as `$RECYCLE.BIN` and
  `System Volume Information`, and Windows metadata files (`Thumbs.db`,
  `desktop.ini`) are skipped; symbolic links and junctions are not followed.
- File types are decided by extension. Files that are not videos, audio, or
  pictures are always sent as plain downloads and never opened in the browser.
- Scans take time on large drives (roughly a minute per 20,000 files on a
  USB hard drive). Only one scan runs at a time. If the drive is unplugged
  during a scan, the previously saved list is kept unchanged.
- Browsers play MP4/WebM/MOV (H.264), MP3/AAC/WAV/FLAC/OGG and show common
  image formats. MKV, AVI, WMV, WMA, RAW photos, and HEIC are cataloged but
  usually cannot be played in the browser; download them instead.
- The web server (Apache) must run as a user that can read the drive.

## Movie and TV details

Filebox can look up videos on [TMDB](https://www.themoviedb.org/) (The Movie
Database) and save the poster, description, genres, year, runtime, and rating.
Everything is stored in the database and `storage/posters`, so details and
posters stay visible when the drive is unplugged. Only titles guessed from
file names are sent to TMDB; your files are never uploaded.

1. Create a free account at themoviedb.org, then open **Settings > API** and
   request an API key (personal use). Either the **API Key** or the longer
   **API Read Access Token** works.
2. Put it in `config/local.php` (ignored by Git; never commit it):

   ```php
   <?php
   return [
       'tmdb' => ['key' => 'your key here'],
   ];
   ```

3. Run `C:\xampp\php\php.exe bin\setup.php` once to create the new tables.
4. On **External drives**, choose **Find movie info**. Lookups run in small
   batches; you can keep browsing or choose **Stop**. Or use the command line:

   ```powershell
   C:\xampp\php\php.exe bin\lookup-media.php             # videos not looked up yet
   C:\xampp\php\php.exe bin\lookup-media.php --drive=2   # one drive only
   C:\xampp\php\php.exe bin\lookup-media.php --retry     # also retry unmatched videos
   C:\xampp\php\php.exe bin\lookup-media.php --status    # counts only
   ```

Videos with details show their poster and title in the file list, and the
preview shows the description, genres, runtime, rating, and a TMDB link.
In grid view, hover over or keyboard-focus a card to see its description and
actions; hovering never starts playback. On touch devices, actions remain
visible and tapping the card opens its preview. Search also matches titles
and genres (for example `comedy`).

Titles are guessed from file and folder names. `Movie Title (2010).mkv`,
`Movie.Title.2010.1080p.mkv`, `Show Name S01E02.mkv`, and
`Show Name/Season 1/S01E02.mkv` work best. Samples and trailers are skipped.
If a video is wrong or unmatched, open it and choose **Fix match** or
**Find details** to search TMDB yourself, or mark it as not a movie or show.
Rescans keep details for files that still exist; details and posters no longer
used by any file are removed after rescans, drive removals, and CLI lookups.

TMDB is reached over HTTPS with PHP's curl extension when available, otherwise
with PHP's built-in HTTPS streams. On Windows both verify certificates against
the Windows certificate store; set `tmdb.ca_file` to use a CA bundle instead.

This product uses the TMDB API but is not endorsed or certified by TMDB.

## Errors and troubleshooting

Unexpected application errors are logged to `storage/logs/app.log`, while
users receive a generic message. PHP errors during early setup go to the
server's configured error log. Browser validation/API errors remain visible
in the relevant form or library banner.

| Symptom                        | Check                                                                                |
| ------------------------------ | ------------------------------------------------------------------------------------ |
| Application setup failed       | Run `composer install`; check config and log-directory permissions                 |
| Database error                 | Start MySQL; check credentials; run `php bin/setup.php`                            |
| Clean routes return Apache 404 | Enable `mod_rewrite` and `AllowOverride All`                                     |
| Old bookmark returns 404       | Use the new library URL, not `dashboard.php`                                       |
| Upload rejected                | Check the displayed limit, `php.ini`, temporary directory, and storage permissions |
| Media won't play               | Try a compatible codec/browser or download the original                              |
| Missing stored file            | Delete the stale library entry; the response reports the missing file                |
| Drive shows "Not connected"    | Plug it in and reload; check Apache's user can read it; rescan after reformatting    |
| Drive table missing            | Run `php bin/setup.php` to create the drive catalog tables                          |
| "Add your free TMDB API key"   | Put `tmdb.key` in `config/local.php`; see [Movie and TV details](#movie-and-tv-details) |
| "TMDB rejected the API key"    | Copy the key again from themoviedb.org **Settings > API**                           |
| Wrong movie or no match        | Open the video and choose **Fix match** / **Find details**, or rename and use `--retry` |

The web server must be able to write `storage/uploads` and `storage/logs`.
Never make the entire source tree writable merely to resolve an upload error.
Do not publicly serve configuration, Composer files, SQL, tests, or storage.

## Tests

From the project root, with PHP on PATH:

```powershell
composer validate --strict
composer test:unit
composer test:http
```

Or run them directly with XAMPP:

```powershell
C:\xampp\php\php.exe tests\test_helpers.php
python -B -m unittest discover -s tests -v
```

HTTP tests default to `http://localhost/filebox/`. To test another base URL:

```powershell
$env:FILEBOX_TEST_URL = "http://127.0.0.1:8080/"
python -B -m unittest discover -s tests -v
Remove-Item Env:FILEBOX_TEST_URL
```

Tests create disposable records/files and delete only their own fixtures.
The test that simulates a missing stored file runs only against the local
XAMPP workspace. Drive tests catalog a temporary folder (so they need a local
server) and remove only the drive they create. Helper tests cover MIME
classification, validation, drive scanning rules, and domain-root/subdirectory
path handling. Exact PHP upload thresholds can also
be checked:

```powershell
C:\xampp\php\php.exe -d upload_max_filesize=2M -d post_max_size=1M tests\test_helpers.php 983040
```

## Scope

Production-style structure does **not** make this an internet-ready product.
Authentication/authorization, quotas, malware scanning, backups, rate limits,
and operational monitoring are deliberately not implemented. Keep this
shared tool local; add those capabilities before considering public use.
