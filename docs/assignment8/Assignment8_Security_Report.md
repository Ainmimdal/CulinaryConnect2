# Assignment 8 - Enhancing File Security in Laravel Web Applications
**Project:** CulinaryConnect (Laravel 11, PHP 8.2, SQLite)
**Branch with the fixes:** `security-hardening-assignment-8`

I checked the project against the three phases in the assignment. I tested the web server settings on a local Apache server (XAMPP), because things like directory listing and backup files depend on the web server. Each check shows "before" (the code from Assignment 7) and "after" (the fixed code).

## Summary of what I found

| # | Finding | Phase | Severity | Fixed? |
|---|---|---|---|---|
| 1 | If the web server document root is the project folder (common mistake on XAMPP), anyone can download `.env`, the whole database file, `.git`, source code, and see folder listings | 1, 2 | High | Yes (root `.htaccess`) |
| 2 | A backup file copied into `public/` (for example `index.php.bak`, `app.zip`, `dump.sql`) can be downloaded | 1 | High | Yes (`.htaccess` rules, `.gitignore`) |
| 3 | Seed users were created with a hardcoded password (`abc123`) in `UserFactory` | 1 | Medium | Yes (`.env` setting, random fallback) |
| 4 | 38 developer HTML comments were sent to the browser (visible in View Source) | 1 | Low | Yes (Blade comments) |
| 5 | A script placed in an upload folder runs when requested | 2 | Medium (second layer) | Yes (`.htaccess` rule) |
| 6 | Deleting or changing a recipe never removed the old image file, so images of deleted recipes stayed public | 2 | Medium | Yes |
| 7 | Ownership checks were written by hand in each controller | 2 | Low | Yes (Laravel Policies) |
| 8 | Recipe update accepted any category id, giving a raw database error | 2 | Low | Yes |
| 9 | No security headers were sent | 2 | Low | Yes |
| 10 | A hidden `user_id` field was still in the favorite form (not used by the server anymore) | 3 | Low | Yes (removed) |

Things that were already fine: no secrets in code, `.env` is not in Git, directory listing was already off in `public/`, no `include`/`require` with user input, uploaded files get a name made by the server, and no business logic in JavaScript.

---

## Phase 1: Source code and sensitive data

### 1.1 Credentials

**Check:** I searched `app/`, `config/`, `routes/`, `resources/`, `database/` for hardcoded passwords, keys and tokens, and checked how Laravel reads settings.

* All database and mail settings are read from `.env` through the `config/` files:

```php
// config/database.php
'mysql' => [
    'host'     => env('DB_HOST', '127.0.0.1'),
    'database' => env('DB_DATABASE', 'laravel'),
    'username' => env('DB_USERNAME', 'root'),
    'password' => env('DB_PASSWORD', ''),
],
'sqlite' => [
    'database' => env('DB_DATABASE', database_path('database.sqlite')),
],

// config/mail.php
'username' => env('MAIL_USERNAME'),
'password' => env('MAIL_PASSWORD'),
```

* The application code does not call `env()` at all. It only uses `config()`, so nothing sensitive is in controllers or views (`grep "env(" app routes resources` gives no results).
* `.env` is in `.gitignore` and it was never committed (`git log --all -- .env` gives nothing). The shared file is `.env copy.example`, which has an empty `APP_KEY` and no real passwords.
* The project uses SQLite, so there is no database password at the moment. If it moves to MySQL, the username and password only go in `.env`.

**Problem found:** `database/factories/UserFactory.php` had a hardcoded password, and `UserSeeder` uses it, so a seeded user always had a known password:

```php
// BEFORE
protected static ?string $password = 'abc123';
...
'password' => bcrypt(self::$password),
```

**Fix:** the password now comes from `.env` (`SEED_USER_PASSWORD`). If it is empty, a random password is used, so no default password exists in the code.

```php
// config/app.php
'seed_password' => env('SEED_USER_PASSWORD'),

// AFTER (UserFactory)
protected static ?string $password = null;
...
'password' => bcrypt(self::$password ??= (config('app.seed_password') ?: Str::random(24))),
```

### 1.2 Backup management

**Check:** I looked for backup, dump, archive and editor files (`*.bak`, `*~`, `*.zip`, `*.sql`, `*.old`, `*.swp`, and so on) in the whole project. There were none inside `public/` (the only match was `database/least_privilege.sql`, which is a script, not a dump, and is outside the web root). The SQLite database file is in `database/`, outside `public/`, and is ignored by Git.

**Test:** to see what would happen if somebody copied a backup by mistake, I placed three test files in `public/` (`index.php.bak`, `app.zip`, `dump.sql`) and tried to open them in the browser.

| Request | Before | After |
|---|---|---|
| `/index.php.bak` | 200, source code shown | 403 Forbidden |
| `/app.zip` | 200, downloaded | 403 Forbidden |
| `/dump.sql` | 200, downloaded | 403 Forbidden |

Before (the browser shows the source code of the front controller):

![Before: backup file is readable](screenshots/before_A4_public_backup_source.png)

After:

![After: backup file blocked](screenshots/after_A4_public_backup_source.png)

**Fix (in `public/.htaccess`):**

```apache
# Never serve backup, temp, dump, archive or config style files
<FilesMatch "(?i)(\.(bak|backup|old|orig|save|swp|swo|tmp|temp|dist|dump|sql|sqlite3?|db|log|zip|tar|gz|tgz|bz2|rar|7z|ini|conf|env)|~)$">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
</FilesMatch>
```

I also added the same file types to `.gitignore` so backups cannot be committed by accident.

**Backup policy for the group:**
1. Backups are never stored inside `public/` or any folder the web server can reach.
2. If automatic backups are needed, they go to an external place (a separate backup server or a cloud bucket such as S3) or at least to a folder outside `public/` (for example `storage/app/backups`, which the web server does not serve). Laravel's filesystem disks (`config/filesystems.php`) can be pointed to S3 for this.
3. Database dumps are never kept in the project folder.
4. Editor temp files (`file.php~`, `.swp`) are ignored by Git and blocked by the server rule above as a second layer.

### 1.3 Hiding secrets from static content

**Check of static files:** `public/` has `css/home.css` and the Vite build (`build/assets/app-*.js` and `.css`). I searched them for words like `secret`, `api key`, `password`, `token`, `APP_KEY`. The only match was `dataApiKeydownHandler`, which is part of the Bootstrap library (not a secret). The JavaScript source (`resources/js`) only loads Bootstrap and axios. The only `VITE_` setting is `VITE_APP_NAME`, which is not sensitive.

**Problem found: HTML comments.** The views used normal HTML comments (`<!-- ... -->`), so 38 developer comments were sent to every visitor, for example `Filter by Cuisine Type`, `Input for the instructions (required)` and the note `Update these routes to match your actual route names` in the dashboard. They did not contain passwords, but they show how the pages are built and leave internal notes in the page.

**Test (View Source):** the home page had 12 comments in its source before, and 0 after.

Before:

![Before: View Source with comments](screenshots/before_A5_view_source.png)

After:

![After: View Source without comments](screenshots/after_A5_view_source.png)

**Fix:** all 38 comments in `resources/views` were changed to Blade comments, which are removed on the server and never sent to the browser:

```blade
<!-- Filter by Cuisine Type -->        (before)
{{-- Filter by Cuisine Type --}}        (after)
```

---

## Phase 2: Path manipulation and forceful browsing

### 2.1 Directory listing

**Check:** `public/.htaccess` already has `Options -Indexes`, and Laravel sends every other request to `index.php`. I tested two setups on Apache:

* **A. Document root = `public/`** (the correct setup)
* **B. Document root = the project folder** (a very common mistake when the project is copied into `htdocs` on XAMPP)

**Setup A results (document root = `public/`):**

| Request | Before | After |
|---|---|---|
| `/uploaded_img_recipes/`, `/css/`, `/build/`, `/storage/` (folders) | 403 | 403 |
| `/uploaded_img_recipes/..%2f..%2f.env` | 404 | 404 |
| `/uploaded_img_recipes/../../.env` | 400 | 400 |
| `/recipe/..%2f..%2f.env` | 404 | 404 |

So in the correct setup directory listing was already off and the dot-dot-slash URLs did not work.

**Setup B results (document root = project folder). This was a real problem:**

| Request | Before | After |
|---|---|---|
| `/` (home) | 200, **"Index of /" listing of the whole project, including `.env` and `.git/`** | 200, the real home page |
| `/.env` | **200 (1132 bytes, secrets)** | 403 |
| `/database/database.sqlite` | **200 (126,976 bytes, whole database)** | 404 |
| `/.git/config` | **200** (the whole Git repository can be downloaded) | 403 |
| `/composer.json`, `/package.json`, `/phpunit.xml` | 200 | 404 |
| `/.env copy.example` | 200 | 403 |
| `/storage/`, `/storage/logs/`, `/resources/views/`, `/vendor/`, `/database/`, `/tests/` | 200, file list | 404 |
| `/artisan`, `/config/database.php`, `/routes/web.php` | 200 | 404 |

(I only checked the status and file size for `.env`, I did not open it.)

The assignment's own example, `/resources/views`, before:

![Before: /resources/views is listed](screenshots/before_A1_root_views_listing.png)

After:

![After: /resources/views is not reachable](screenshots/after_A1_root_views_listing.png)

Before, `/storage/` listing (shows `app`, `framework`, `logs`):

![Before: /storage listing](screenshots/before_A2_root_storage_listing.png)

After:

![After: /storage](screenshots/after_A2_root_storage_listing.png)

Before, `/database/` listing and `composer.json`:

![Before: /database listing](screenshots/before_A3_root_database_listing.png)

![Before: composer.json readable](screenshots/before_A6_root_composer.png)

After:

![After: /database](screenshots/after_A3_root_database_listing.png)

![After: composer.json not reachable](screenshots/after_A6_root_composer.png)

`/.env` after the fix:

![After: /.env is forbidden](screenshots/after_A8_root_env_403.png)

**Fix 1: a new `.htaccess` in the project root.** If the web server points at the project folder by mistake, every request is sent into `public/`, so nothing outside `public/` can be requested:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
<IfModule mod_autoindex.c>
    Options -Indexes
</IfModule>
```

**Fix 2: hidden files blocked in `public/.htaccess`** (this is what returns 403 for `.git` and `.env`):

```apache
RewriteRule (^|/)\.(?!well-known/) - [F,L]
```

**Fix 3: security headers** (before: none sent; after: all three sent):

```apache
Header always set X-Content-Type-Options "nosniff"
Header always set X-Frame-Options "SAMEORIGIN"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
```

**Notes:**
* The correct and best setup is still to point the web server at `public/`. The root `.htaccess` is a safety net. These rules work on Apache only. For Nginx the same idea is: `root /path/to/project/public;`, `location ~ /\.(?!well-known) { deny all; }`, and `location ~* \.(bak|old|sql|zip|tar|gz|log|env)$ { deny all; }`.
* `php artisan serve` also uses `public/` as its root.

### 2.2 Secure file handling and direct object references

**How the app uses files:** the app has no download route and never takes a file name from the user. Recipe and profile pictures are saved with a name made by the server and the name is stored in the database (`image_path`). The pages show the picture with `asset('uploaded_img_recipes/' . $recipe->image_path)`. Recipe and profile pictures are meant to be public content, like the recipes themselves, so they do not need a login. That means there is no "insecure `Storage::get($request->input('filename'))`" case in this project.

What does take an ID from the URL is the records behind the files (recipes and profiles). Assignment 7 fixed the IDOR problems there. For this assignment I moved those checks into Laravel Policies, as the assignment suggests, instead of repeating hand-written checks in each controller.

```php
// app/Policies/RecipePolicy.php
public function update(User $user, Recipe $recipe): bool { return $user->id === $recipe->user_id; }
public function delete(User $user, Recipe $recipe): bool { return $user->id === $recipe->user_id; }

// app/Policies/UserPolicy.php
public function update(User $user, User $target): bool { return $user->id === $target->id; }
```

```php
// RecipeController (before)
if (auth()->user()->id !== $recipe->user->id) {
    return redirect()->back()->with('error', 'You do not have permission to delete this recipe.');
}

// RecipeController (after)
Gate::authorize('delete', $recipe);     // 403 if the user is not the owner
```

The same `Gate::authorize(...)` is used in `RecipeController::edit/update/destroy` and `UserController::edit/update/updateprofilePrivacy`. This is the same idea as the secure example in the assignment (`Invoice::where('user_id', Auth::id())...`): the server decides, using the logged-in user, before the resource is used.

**Problem found: image files were never deleted.** The old code deleted images with `Storage::delete('public/uploaded_img_recipes/' . $recipe->image_path)`, but the images are saved in `public/uploaded_img_recipes/`, not in Laravel's storage disk. So the delete did nothing, and the picture of a deleted recipe stayed downloadable forever. Changing a recipe's picture left the old one too.

```php
// BEFORE
$recipe->delete();
Storage::delete('public/uploaded_img_recipes/' . $recipe->image_path);   // wrong place, deletes nothing

// AFTER
$recipe->delete();
$this->deleteUploadedImage('uploaded_img_recipes', $recipe->image_path);

private function deleteUploadedImage(string $folder, ?string $name): void
{
    if (!$name) { return; }
    File::delete(public_path($folder . '/' . basename($name)));   // basename() removes any ../
}
```

The same cleanup is used when a recipe image or a profile picture is replaced.

### 2.3 Directory traversal

**Check of the code:**
* There is no `include`, `require`, `file_get_contents`, `readfile` or `response()->download()` with user input anywhere in `app/`, `routes/` or `resources/views` (I searched for all of them). Laravel's own code is not changed.
* The names of uploaded files are never taken from the user. They are built by the server: `uniqid() . '-' . time() . '.' . $request->image->extension()`, and the extension comes from the real file type, not from the name the user sent.
* Uploads are validated: `image|mimes:jpeg,png,jpg,gif|max:2048` for recipes and profile pictures (the profile picture rule was added in Assignment 7).
* Route ids only accept numbers (`Route::pattern('id', '[0-9]+')`, from Assignment 7).

**Traversal URLs I tried in the browser** (`/uploaded_img_recipes/..%2f..%2f.env`, `/uploaded_img_recipes/../../.env`, `/recipe/..%2f..%2f.env`): they return 404 or 400, before and after (see the table in 2.1). Because file names are made by the server, a name like `../../evil.php.jpg` sent by a user is never used. The code that deletes images uses `basename()`, so even a bad value in the database cannot point outside the upload folder.

**Extra protection: scripts inside upload folders.** The app does not let a script into the upload folders, but if one ever got there by another route (for example a server problem or a future bug), it should not run. I tested this by placing a harmless `note.php` in `public/uploaded_img_recipes/`: before the fix it ran (it printed `SCRIPT-EXECUTED`), after the fix it is blocked.

Before:

![Before: script in uploads runs](screenshots/before_A7_uploads_script.png)

After:

![After: script in uploads blocked](screenshots/after_A7_uploads_script.png)

```apache
# public/.htaccess
RewriteRule ^uploaded_img_[^/]+/.*\.(php[0-9]?|phtml|phar|pht|phps)(\.|$) - [F,L,NC]
```

**Other fix found while testing:** `RecipeController::update` accepted any category id, and a made-up id caused a database error. It now checks `categories.*` with `exists:categories,id`.

---

## Phase 3: Defensive programming and functionality placement

### 3.1 Move sensitive logic to the server

**Check:** I looked at all client-side code.
* `resources/js/app.js` and `bootstrap.js` only load Bootstrap and axios (the Pusher/Echo part is commented out and not used).
* The views have no `<script>` blocks, no `fetch`/`axios`/AJAX calls. The only inline JavaScript is the logout link (`onclick` that submits the logout form).
* The app has no coupons, prices or calculations in the browser.

So there is no sensitive logic in the client that needs to be moved. What the browser does have are form limits and hidden things, and I checked that each one is also enforced on the server, because a user can edit the HTML or send a request without the form:

| In the browser | On the server |
|---|---|
| Rating field `min="1" max="100"` | `rating` must be an integer from 1 to 100 (0, 101, -5, `abc`, SQL text are rejected) |
| `required` on the recipe form | `required` rules on every field, `cooking_time` integer 1 to 10000, `difficulty` only Easy/Medium/Hard, at least one valid category |
| Hidden field `user_id` in the favorite form | Removed from the form, and the server only uses the logged-in user |
| Edit/Delete buttons only shown to the owner (`@if (... == auth()->user()->id)`) | `RecipePolicy` returns 403 for anyone else, even if the request is sent by hand |
| Pages for logged in users only | `auth` middleware on all create/change routes (a POST without login redirects to `/login`) |

### 3.2 Avoiding security through obscurity

The project does not rely on hidden names or on users not knowing a URL. For example, the folder names (`uploaded_img_recipes`) and the numeric ids are easy to guess, so they are not treated as secret. Security comes from several layers that each work on their own:

| Layer | What it does here |
|---|---|
| Authentication | `auth` middleware on all routes that change data |
| Authorization | Laravel Policies (`RecipePolicy`, `UserPolicy`) give 403 to non-owners |
| Input validation | Rules on every field, numeric route ids, `exists:` checks, upload type and size checks |
| Safe database access | Eloquent / query builder with bound parameters (Assignment 7) |
| Secure configuration | Secrets only in `.env` (not in Git), `APP_DEBUG=false`, generic error pages |
| Web server rules | Block backup/hidden/dump files, no directory listing, root `.htaccess` safety net, scripts blocked in upload folders, security headers |
| Safe file handling | Server-made file names, MIME checks, `basename()` before deleting |
| Output | Blade `{{ }}` escapes output, and comments are Blade comments |

---

## Test results

The before/after tables are in each section above. In short:
* Backup files in `public/`: 200 before, 403 after.
* Project folder as document root: `.env`, database file, `.git`, source and folder listings were exposed before, and are 403/404 after.
* Script in upload folder: ran before, 403 after.
* Security headers: none before, 3 after.
* The app still works normally after the changes (login, profile, recipe pages, favorites and dashboard all return 200, and other users' edit pages return 403).

## Files changed

* Web server: `public/.htaccess` (changed), `.htaccess` (new, project root), `.gitignore`
* Policies: `app/Policies/RecipePolicy.php`, `app/Policies/UserPolicy.php` (new)
* Controllers: `RecipeController.php`, `UserController.php`
* Views: 12 files in `resources/views` (comments changed to Blade comments), and the hidden `user_id` removed from `recipes/show.blade.php`
* Seed password: `config/app.php`, `database/factories/UserFactory.php`, `.env copy.example`
* Report and screenshots: `docs/assignment8/`

## What is still left to improve
* Run the site with the document root set to `public/` (and HTTPS) in production. The root `.htaccess` is only a safety net.
* Move uploaded images from `public/` to private storage and serve them through a controller. This would allow login checks on files and remove the need for the upload-folder rules.
* Add a Content-Security-Policy header and HTTPS-only (HSTS) once the site is on HTTPS.
* Set up real backups to an external place (for example S3) when the project is deployed, following the policy above.
