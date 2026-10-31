# Filebox

A local file and note library built with PHP 8.2, MariaDB/MySQL, and vanilla
JavaScript. Upload files, attach notes, search and filter your library, and
preview supported formats without sending content to external services.

**This is a shared local workspace, not an authenticated cloud service.**
Anyone who can reach it can read, upload, edit, and delete items. Keep it on
localhost or a trusted development network.

## Features

- Multi-file drag-and-drop uploads with progress and per-file retry results.
- Search across names and notes; category filters, sorting, grid/list views.
- Image, video, audio, PDF, and plain-text previews with previous/next navigation.
- Atomic filename/note edits and confirmed deletion.
- HTTP byte ranges for media seeking and bounded text previews.
- UTF-8 validation, CSRF-protected mutations, prepared SQL statements, and
  explicit errors.
- Private file storage, server-detected MIME types, and random storage names.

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
- **ItemRepository** is the persistence/model layer. It owns SQL; no ORM is
  necessary for this single-table application.
- **Views** contain presentation, not database or request-handling logic.
- **Filebox namespaces** use Composer's PSR-4 autoloader.
- Dependencies are constructed explicitly at the application entry point.
  There is no service container, framework, or custom global-function loader.

This separation makes the code easier to test and extend without introducing
framework-sized complexity. Authentication is intentionally out of scope.

## Project structure

```text
app/
  Controllers/           Library, JSON operations, file streaming
  Http/                  Request, response, router, session, HTTP errors
  Repositories/          Database access
  Services/              File storage, upload policy, application operations
  Application.php        Route registration and error handling
  Database.php           Database connection factory
bin/
  setup.php              Non-destructive database/storage initialization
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
resources/views/         Library, layout partials, error view
storage/
  uploads/               Private uploaded files
  logs/                  Private application errors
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
table if missing and checks storage permissions. **It does not erase existing
rows or run schema migrations.**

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

| Variable | Default |
|---|---|
| `FILEBOX_DB_HOST` | `localhost` |
| `FILEBOX_DB_PORT` | `3306` |
| `FILEBOX_DB_NAME` | `filebox_system` |
| `FILEBOX_DB_USER` | `root` |
| `FILEBOX_DB_PASSWORD` | empty |

Local-file overrides take precedence over environment values. Use a
dedicated database account instead of XAMPP's root account if you extend
this beyond your development machine. Do not commit credentials.

The application upload cap is `upload_max_bytes` (default 100 MiB). The actual
per-file limit is the smallest of that cap, PHP's `upload_max_filesize`, and
`post_max_size` minus 64 KiB multipart overhead. It appears in the upload UI.
Changing PHP limits requires editing XAMPP's `php.ini` and restarting Apache.

## Routes and API

Paths below are relative to the application's base URL:

| Method | Route | Purpose |
|---|---|---|
| GET / HEAD | `/` | Library page |
| GET | `/api/items` | List files/notes, CSRF token, upload limit |
| POST | `/api/files` | Upload one multipart `file`, optional `notes` |
| POST | `/api/notes` | Create a note from JSON `notes` |
| PATCH | `/api/items/{id}` | JSON `new_name` and/or `notes` |
| DELETE | `/api/items/{id}` | Permanently delete an item |
| GET / HEAD | `/files/{id}` | Inline preview or unsupported-format download |
| GET / HEAD | `/files/{id}/download` | Force a download |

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

## Errors and troubleshooting

Unexpected application errors are logged to `storage/logs/app.log`, while
users receive a generic message. PHP errors during early setup go to the
server's configured error log. Browser validation/API errors remain visible
in the relevant form or library banner.

| Symptom | Check |
|---|---|
| Application setup failed | Run `composer install`; check config and log-directory permissions |
| Database error | Start MySQL; check credentials; run `php bin/setup.php` |
| Clean routes return Apache 404 | Enable `mod_rewrite` and `AllowOverride All` |
| Old bookmark returns 404 | Use the new library URL, not `dashboard.php` |
| Upload rejected | Check the displayed limit, `php.ini`, temporary directory, and storage permissions |
| Media won't play | Try a compatible codec/browser or download the original |
| Missing stored file | Delete the stale library entry; the response reports the missing file |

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
XAMPP workspace. Helper tests cover MIME classification, validation, and
domain-root/subdirectory path handling. Exact PHP upload thresholds can also
be checked:

```powershell
C:\xampp\php\php.exe -d upload_max_filesize=2M -d post_max_size=1M tests\test_helpers.php 983040
```

## Scope

Production-style structure does **not** make this an internet-ready product.
Authentication/authorization, quotas, malware scanning, backups, rate limits,
and operational monitoring are deliberately not implemented. Keep this
shared tool local; add those capabilities before considering public use.
