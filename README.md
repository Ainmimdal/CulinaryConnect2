# CulinaryConnect2: Web Application Security Enhancement

INFO 4345 Group Project

## Group Members

| Name | Matric No. |
|---|---|
| Mohamad Imad Addin Bin Ja'far | 2127923 |
| **[FILL IN]** | **[FILL IN]** |
| **[FILL IN]** | **[FILL IN]** |
| **[FILL IN]** | **[FILL IN]** |

## Title of Web Application

CulinaryConnect2, a recipe sharing website.

## Contents

1. [Introduction](#1-introduction)
2. [Objective of the enhancements](#2-objective-of-the-enhancements)
3. [Project folders and how to run](#3-project-folders-and-how-to-run)
4. [What Laravel already gives and what we added](#4-what-laravel-already-gives-and-what-we-added)
5. [Web application security enhancements](#5-web-application-security-enhancements)
   - [5.1 Input validation](#51-input-validation)
   - [5.2 Authentication](#52-authentication)
   - [5.3 Authorization](#53-authorization)
   - [5.4 XSS and CSRF prevention](#54-xss-and-csrf-prevention)
   - [5.5 Database security principles](#55-database-security-principles)
   - [5.6 File security principles](#56-file-security-principles)
6. [Before and after](#6-before-and-after)
7. [Limits](#7-limits)
8. [References](#8-references)

## 1. Introduction

CulinaryConnect2 is our web application from INFO 3305. It is made with Laravel 11, Blade and Bootstrap. The original version uses a SQLite file as its database, and the enhanced version uses MySQL. Users can register, add recipes with a picture, search recipes, save favourites, give ratings and write reviews. There is also a dashboard with the totals of the site.

The first version worked, but it only had the security that comes with Laravel. Any logged in user could open the dashboard, edit the recipe of another user, and use a password like `password123`. For this project we looked for the weak points and wrote our own security features to fix them.

## 2. Objective of the enhancements

- Check every input in the browser and again on the server.
- Make it hard to guess or steal an account.
- Let users do only what their role allows.
- Stop injected scripts (XSS) and requests from other websites (CSRF), even if the first protection fails.
- Protect the database from SQL injection and from having too many rights.
- Keep private files, and private information inside photos, from leaking.
- Write a log of security events that cannot be changed quietly.

## 3. Project folders and how to run

| Folder | What is inside |
|---|---|
| [`Original/`](Original) | The project before the security work |
| [`Enhanced/`](Enhanced) | The project after the security work |
| [`docs/`](docs) | Earlier assignment reports and the [presentation script](docs/presentation/PRESENTATION_SCRIPT.md) |

Both folders are complete Laravel projects, so Models, Views and Controllers are in the normal Laravel places:

| Part | Original | Enhanced |
|---|---|---|
| Models | [`Original/app/Models`](Original/app/Models) | [`Enhanced/app/Models`](Enhanced/app/Models) |
| Views | [`Original/resources/views`](Original/resources/views) | [`Enhanced/resources/views`](Enhanced/resources/views) |
| Controllers | [`Original/app/Http/Controllers`](Original/app/Http/Controllers) | [`Enhanced/app/Http/Controllers`](Enhanced/app/Http/Controllers) |

Most of our new code is in these places:

| Folder | Purpose |
|---|---|
| [`Enhanced/app/Security`](Enhanced/app/Security) | Our own security classes |
| [`Enhanced/app/Rules`](Enhanced/app/Rules) and [`Enhanced/app/Http/Requests`](Enhanced/app/Http/Requests) | Server side validation |
| [`Enhanced/app/Http/Middleware`](Enhanced/app/Http/Middleware) | Checks that run on every request |
| [`Enhanced/resources/js/validation.js`](Enhanced/resources/js/validation.js) | Client side validation |
| [`Enhanced/config/security.php`](Enhanced/config/security.php) | All settings: roles, limits, times |

How to run it (needs PHP 8.2, Composer, Node.js and XAMPP). Start MySQL in the XAMPP Control Panel first. Then, in a new clone:

```bash
cd Enhanced
composer install
npm install
npm run build
cp .env.example .env
php artisan key:generate
php artisan security:database setup --seed
php artisan security:demo
php artisan serve
```

`security:database setup` asks for the MySQL root password (on a new XAMPP it is empty, so just press Enter). It makes the database, its two accounts and the tables, and writes the password of the website account in `.env`. Run it again when there is a new migration. `security:demo` makes four accounts (`admin@demo.test`, `moderator@demo.test`, `alice@demo.test`, `bob@demo.test`) and prints a new random password for them. We do not write a password in this file on purpose.

## 4. What Laravel already gives and what we added

Laravel has some security built in. We still use it, but we do not count it as our work. This table shows the difference.

| Topic | Laravel default (not counted) | What we added |
|---|---|---|
| Input validation | Rules such as `required`, `email`, `max`, `image` | Own rules `SafeText`, `PersonName`, `StrongPassword`, `RealImage`, forms that refuse unknown fields, own JavaScript validation |
| Authentication | Login form, bcrypt, limit of 5 tries per minute for one email and IP together | Own login with growing locks per account and per IP, two-factor login written from the RFC, password policy and history, session guard |
| Authorization | `auth` middleware, policy system | Roles and permissions, `permission` middleware, user management with password check, suspension. We also wrote the policies, the original had none |
| XSS | `{{ }}` escapes output | Content Security Policy with a new nonce for every page, no inline JavaScript, no files from other servers |
| CSRF | One `@csrf` token per session | Check of where the request comes from, and one-time tokens for dangerous actions |
| SQL injection | Query builder uses parameters | Query firewall, two MySQL accounts with different rights |
| Database | Migrations, encryption helper | Tamper evident security log with database triggers, encrypted two-factor keys |
| Files | `public/` folder idea, `image` rule | Private upload folder, check of the file content, removal of GPS data, file integrity check, Apache rules |

## 5. Web application security enhancements

### 5.1 Input validation

Every input is checked two times. The browser check helps the user. The server check is the real protection, because anybody can turn JavaScript off or send a request without the form.

| Input | Where | Client side | Server side |
|---|---|---|---|
| Name | register, profile | `data-check="name"` | `PersonName` |
| Email | register, profile | `data-check="email"` | `email:rfc`, max length, unique, changed to small letters |
| Password | register, reset, change | `data-check="password"` and `same` | `StrongPassword`, `confirmed`, history |
| Recipe name, ingredients, instructions | add and edit recipe | `data-check="text"` with min and max | `SafeText` |
| Cooking time, rating | recipe, rating | `data-check="number"` | integer in a range |
| Cuisine, level, category | recipe, search | `<select>` | list of allowed values, or must exist in the database |
| Picture | recipe, profile | `data-check="image"` reads the first bytes | `RealImage` |
| Review, category name | review, category | `data-check="text"` | `SafeText` |
| Search words | home | `data-check="text"` | `SafeText`, max 100 |
| Record ID in the URL | all pages | none | only digits, everything else is 404 |

**Technique: allow what is known to be good.** Dropdowns only accept values from a list, names only accept letters and the signs that real names use (so `Nur'Ain a/p Lim` works), and numbers have a range.

**`SafeText`** ([file](Enhanced/app/Rules/SafeText.php)) refuses HTML and script code but still allows normal text like "cook < 30 minutes". It decodes the text two times first, because attackers hide tags as `&lt;script&gt;`.

```php
public static function hasMarkup(string $value): bool
{
    // Decode twice, so &lt;script&gt; and &amp;lt;script&amp;gt; are found too.
    $decoded = html_entity_decode(html_entity_decode($value, ENT_QUOTES | ENT_HTML5), ENT_QUOTES | ENT_HTML5);
    return (bool) preg_match('~<\s*[a-z!/?]|(javascript|vbscript)\s*:|data\s*:\s*text/html~i', $decoded);
}
```

**`StrictRequest`** ([file](Enhanced/app/Http/Requests/StrictRequest.php)) is the base of the recipe, search and profile forms. If somebody adds a field that the form does not have, for example `role=admin`, the request is refused and written to the security log.

```php
$known = array_map(fn ($key) => explode('.', $key)[0], array_keys($this->rules()));
$extra = array_diff(array_keys($this->all()), $known, self::ALWAYS_ALLOWED);
if ($extra) {
    AuditLog::record('input.unexpected_field', ['path' => $this->path(), 'fields' => array_values($extra)]);
    $validator->errors()->add('form', 'The form contains fields that are not allowed.');
}
```

**Client side** ([validation.js](Enhanced/resources/js/validation.js)): a field only says what it needs.

```html
<input type="text" name="name" data-check="text" data-min="3" data-max="100" required>
```

The picture check reads the first bytes of the file, so a program that was renamed to `.jpg` is found before it is uploaded.

```js
// Looks at the first bytes of the file, so a renamed program is found before it is uploaded.
async image(input) {
    const file = input.files[0];
    if (file.size > 2 * 1024 * 1024) return 'The image must be smaller than 2 MB.';
    const extension = file.name.split('.').pop().toLowerCase().replace('jpeg', 'jpg');
    const bytes = new Uint8Array(await file.slice(0, 8).arrayBuffer());
    const signature = SIGNATURES[extension];
    if (!signature || !signature.every((byte, i) => bytes[i] === byte)) return 'This is not a real JPG, PNG or GIF image.';
},
```

### 5.2 Authentication

Best practices we followed: do not tell if an account exists, slow down guessing, do not trust only a password, refuse weak passwords, and end sessions that should not be used any more.

**a) Our own login with growing locks** ([LoginController](Enhanced/app/Http/Controllers/Auth/LoginController.php), [LoginGuard](Enhanced/app/Security/LoginGuard.php))

Laravel counts the email and IP address together, so an attacker with many IP addresses gets new tries each time. We count the account and the IP address separately, in the database. The lock gets longer: 5 wrong tries is 1 minute, 8 is 5 minutes, 10 is 15 minutes.

```php
'login' => [
    // failed attempts on one account => seconds locked
    'account_steps' => [5 => 60, 8 => 300, 10 => 900],
    // failed attempts from one IP address (any account) => seconds locked
    'ip_steps' => [30 => 900],
    // the counter starts again after this many quiet seconds
    'forget_after' => 3600,
],
```

A wrong email, a wrong password and a suspended account all get the same message. When the email does not exist we still check a fake hash, so the answer takes the same time.

```php
// 2. Same message and same amount of work for a wrong email, a wrong password and a suspended account.
$user = User::whereRaw('lower(email) = ?', [$email])->first();
$correct = Hash::check($data['password'], $user?->getAuthPassword() ?? self::FAKE_HASH);
if (!$user || !$correct || $user->suspended_at) {
    $lock = max(LoginGuard::fail('account', $email), LoginGuard::fail('ip', $ip));
    AuditLog::record('login.failed', ['email' => $email, 'locked_for' => $lock]);
    $this->refuse('The email or password is not correct.');
}
```

**b) Two-factor login** ([Totp](Enhanced/app/Security/Totp.php), [TwoFactorController](Enhanced/app/Http/Controllers/Auth/TwoFactorController.php))

We wrote the time based code (TOTP, RFC 6238) ourselves without a package. It is tested with the official example values from the RFC and works with authenticator apps that follow the standard.

```php
public static function code(string $secret, int $step): string
{
    $hash = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
    $offset = ord($hash[19]) & 15;
    $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
    return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
}
```

After the password is correct the user is **not** logged in yet. A code works only one time, and 5 wrong codes lock the step. There are 8 recovery codes, and only their hash is saved.

**c) Password policy and history** ([StrongPassword](Enhanced/app/Rules/StrongPassword.php))

The rule checks the length, the kinds of characters, runs like `1234`, common passwords (also when written like `P@ssw0rd2024!`), and if the password contains the name or email of the user. The last 5 passwords cannot be used again.

```php
/** Refused if little is left once the common word is taken out, for example "P@ssw0rd2024!". */
private function isCommon(string $text): bool
{
    foreach (config('security.common_passwords') as $word) {
        if (str_contains($text, $word) && mb_strlen(str_replace($word, '', $text)) < 8) {
            return true;
        }
    }
    return false;
}
```

**d) Session guard** ([GuardSession](Enhanced/app/Http/Middleware/GuardSession.php))

This runs on every request. The session ends after 15 minutes without activity, after 8 hours in total, when the browser is different (a stolen cookie), when the account is suspended, or when the password or role was changed.

```php
return match (true) {
    !$guard => 'unknown session',
    $user->suspended_at !== null => 'account suspended',
    (int) $guard['version'] !== (int) $user->session_version => 'password, role or two-factor changed',
    !hash_equals($guard['browser'], self::browser()) => 'different browser',
    $now - $guard['last'] > config('security.session.idle_seconds') => 'idle too long',
    $now - $guard['started'] > config('security.session.absolute_seconds') => 'maximum time reached',
    default => null,
};
```

**e) Password again for sensitive changes** ([PasswordCheck](Enhanced/app/Security/PasswordCheck.php)): needed to change the email or password, to turn two-factor on or off, and to change the role of a user.

**f) Safer password reset**: the reset form always gives the same answer, the link is always made from `APP_URL` and not from the Host header, and the user must log in after the reset, so two-factor is not skipped.

### 5.3 Authorization

Best practices we followed: deny by default, give the least rights needed, check on the server and not only hide the button, and check the owner of every record.

**a) Roles and permissions** ([config/security.php](Enhanced/config/security.php)). The original had no roles. Every logged in user could see the dashboard and add categories.

```php
'roles' => [
    'member' => [],
    'moderator' => ['category.create', 'review.delete'],
    'admin' => ['category.create', 'review.delete', 'dashboard.view', 'users.manage', 'audit.view'],
],
```

| Action | Guest | Member | Moderator | Admin |
|---|---|---|---|---|
| See recipes, search | yes | yes | yes | yes |
| Add recipes, reviews, ratings | no | yes | yes | yes |
| Edit or delete a recipe | no | own only | own only | own only |
| Delete a review | no | own only | all | all |
| Add categories | no | no | yes | yes |
| Dashboard, users, security log | no | no | no | yes |

**b) Permission middleware** ([RequirePermission](Enhanced/app/Http/Middleware/RequirePermission.php)). A role or permission that is not in the list gives no access. Every refusal goes to the security log.

```php
public function may(string $permission): bool
{
    return in_array($permission, config("security.roles.{$this->role}", []), true);
}
```

```php
Route::prefix('/admin')->middleware('auth')->group(function () {
    Route::get('/users', [AdminController::class, 'users'])->middleware('permission:users.manage')->name('admin.users');
    Route::put('/users/{id}', [AdminController::class, 'updateUser'])
        ->middleware(['permission:users.manage', 'action:user.update,id'])->name('admin.users.update');
    Route::get('/log', [AdminController::class, 'log'])->middleware('permission:audit.view')->name('admin.log');
});
```

**c) Owner checks** ([Policies](Enhanced/app/Policies)). In the original, changing the number in `/recipe/form/1` opened the recipe of another user. Now the policy compares the owner with the logged in user.

```php
public function delete(User $user, Review $review): bool
{
    return $user->id === (int) $review->user_id || $user->may('review.delete');
}
```

**d) User management** ([AdminController](Enhanced/app/Http/Controllers/AdminController.php)). An admin can change a role or suspend a user, but must type the password again. Admins cannot change their own role, so there is always one left. The changed user is logged out everywhere at once. `role` is not in `$fillable`, so it can never be set from a normal form.

### 5.4 XSS and CSRF prevention

**XSS**

The recommended solution is to escape output, check input, and add a Content Security Policy as a second wall. Escaping is done by Blade, so we worked on the other two.

[SecurityHeaders](Enhanced/app/Http/Middleware/SecurityHeaders.php) sends a policy with a new random nonce for every page. The browser only runs scripts from our own server or scripts with this nonce. Even if somebody can put `<script>` or `onerror=""` in a page, it does not run.

```php
'Content-Security-Policy' => implode('; ', [
    "default-src 'none'",
    "script-src 'self' 'nonce-$nonce'",
    "style-src 'self' 'nonce-$nonce'",
    "img-src 'self' data:",
    "font-src 'self'",
    "connect-src 'self'",
    "form-action 'self'",
    "base-uri 'none'",
    "frame-ancestors 'none'",
]),
```

To use a strict policy without `unsafe-inline` we had to change the views: all `onclick` and `style=""` were removed, and the fonts and icons from other servers were taken out. Our JavaScript writes messages with `textContent` and never with `innerHTML`. The session cookie is `HttpOnly`, so a script cannot read it.

**CSRF**

The recommended solution is a secret token. Laravel has one token for the whole session. We added two more checks.

*Check 1: where does the request come from?* ([VerifyRequestSource](Enhanced/app/Http/Middleware/VerifyRequestSource.php)) The browser sends `Sec-Fetch-Site` and `Origin`, and another website cannot fake them. This works even if a token leaks.

```php
private function fromOurSite(Request $request): bool
{
    $site = $request->headers->get('Sec-Fetch-Site');
    if ($site !== null && $site !== 'same-origin') {
        return false;
    }
    $source = $request->headers->get('Origin') ?? $request->headers->get('Referer');
    if (!$source) {
        return $site === 'same-origin'; // no header at all: refuse
    }
    $parts = parse_url($source);
    if (!isset($parts['scheme'], $parts['host'])) {
        return false; // for example "Origin: null" from a sandboxed frame
    }
    $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    return hash_equals($request->getSchemeAndHttpHost(), $origin);
}
```

*Check 2: one-time action token* ([ActionToken](Enhanced/app/Security/ActionToken.php)). Deleting a recipe or review, changing a password and changing a role need a second token. It only works for one user, one session, one action and one record. It stops working after 15 minutes or after one use.

```php
private static function sign(string $action, string|int $subject, string|int $expires, string $nonce): string
{
    return hash_hmac('sha256', implode('|', [session()->getId(), Auth::id(), $action, $subject, $expires, $nonce]), config('app.key'));
}
```

In a form it is one line, and the route asks for it:

```blade
@actionToken('recipe.delete', $recipe->id)
```

```php
Route::delete('/{recipe}', [RecipeController::class, 'destroy'])
    ->middleware('action:recipe.delete,recipe')->name('destroyRecipe');
```

The cookies are now `SameSite=Strict`, and the favourites form no longer puts the token in the URL.

### 5.5 Database security principles

**a) SQL injection.** All queries use bound parameters. This is the recommended solution, and here is our search as an example:

```php
if (isset($filter['ingredients'])) {
    $query->where('ingredients', 'like', '%' . $filter['ingredients'] . '%');
}
```

The query builder does this for us, so we added our own second layer, the **query firewall** ([QueryFirewall](Enhanced/app/Security/QueryFirewall.php)). It looks at every SQL statement of a web request before it goes to the database. If a developer later writes an unsafe query by mistake, the usual attacks are still stopped.

```php
public static function problem(string $sql): ?string
{
    // Take quoted text out first, so a keyword inside a normal value or column name is not a false alarm.
    $plain = preg_replace(["/'(?:[^']|'')*'/", '/"(?:[^"]|"")*"/', '/`[^`]*`/'], ['§', '#', '#'], $sql);

    return match (true) {
        !preg_match('/^\s*(select|insert|update|delete)\b/i', $plain) => 'statement type not allowed',
        (bool) preg_match('/;\s*\S/', $plain) => 'more than one statement',
        (bool) preg_match('~--|/\*~', $plain) => 'comment in statement',
        str_contains($plain, "'") => 'unbalanced quote',
        (bool) preg_match('/\bunion\b/i', $plain) => 'union not allowed',
        (bool) preg_match('/\bor\s+(§|\d+)\s*(=|like)\s*(§|\d+)/i', $plain) => 'always true condition',
        (bool) preg_match('/\b(sqlite_master|sqlite_schema|information_schema|load_extension|load_file|sleep|benchmark|outfile)\b/i', $sql) => 'forbidden table or function',
        default => null,
    };
}
```

You can try it without running the statement:

```text
> php artisan security:sql "select * from users where name = '' or '1'='1'"
Refused: always true condition
```

**b) Least privilege.** The original used SQLite, which is only one file. It has no user accounts, so the database cannot limit what the website does. We moved to MySQL and made two accounts ([least_privilege.sql](Enhanced/database/least_privilege.sql)):

| Account | Used for | Rights |
|---|---|---|
| `culinary_app` | The website | SELECT, INSERT, UPDATE, DELETE on our database only |
| `culinary_migrate` | Making and changing tables | All rights, on our database only |

```sql
GRANT SELECT, INSERT, UPDATE, DELETE ON culinaryconnect.* TO 'culinary_app'@'localhost';
```

The website never uses root. Our command [SecurityDatabase](Enhanced/app/Console/Commands/SecurityDatabase.php) makes both accounts with random passwords. The password of `culinary_migrate` is not saved anywhere, it is changed every time the command runs. We can also show that MySQL refuses the website account:

```text
> php artisan security:database check
Account: culinary_app@localhost
Read recipes: allowed (5 rows)
CREATE TABLE security_test (id INT): refused by MySQL
ALTER TABLE security_test ADD name INT: refused by MySQL
DROP TABLE security_test: refused by MySQL
SELECT * FROM mysql.user: refused by MySQL
The website account can only read and change data.
```

So even if somebody finds an SQL injection and gets past the firewall, they still cannot delete a table.

**c) Connection.** The MySQL connection cannot run two statements at once or read local files ([database.php](Enhanced/config/database.php)). The password comes from `.env`, which is not in the repository.

```php
PDO::MYSQL_ATTR_MULTI_STATEMENTS => false, // "1; DROP TABLE x" can never run as two statements
PDO::MYSQL_ATTR_LOCAL_INFILE => false,
```

**d) Security log that shows if it was changed** ([AuditLog](Enhanced/app/Security/AuditLog.php)). Each row has a hash made from its own data and the hash of the row before. If one row is changed, the chain is broken and the admin page shows it. Database triggers also refuse `UPDATE` and `DELETE` on this table.

```php
private static function hash(string $previous, array $row): string
{
    $row['user_id'] = $row['user_id'] === null ? null : (int) $row['user_id'];
    return hash_hmac('sha256', $previous . '|' . json_encode($row), config('app.key'));
}
```

```php
foreach (['UPDATE', 'DELETE'] as $action) {
    $name = 'security_logs_no_' . strtolower($action);
    match (DB::getDriverName()) {
        'sqlite' => DB::unprepared("CREATE TRIGGER $name BEFORE $action ON security_logs BEGIN SELECT RAISE(ABORT, 'security_logs is append only'); END"),
        'mysql', 'mariadb' => DB::unprepared("CREATE TRIGGER $name BEFORE $action ON security_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'security_logs is append only'"),
        default => null,
    };
}
```

**e) Encrypted data and general errors.** Two-factor keys and session data are encrypted in the database. If a query fails, the user only sees a general error page and the details go to the log file.

### 5.6 File security principles

**a) Uploads are not in the web folder.** In the original, pictures were saved in `public/`. Now they are in `storage/app/uploads` with a random name, and only [PictureController](Enhanced/app/Http/Controllers/PictureController.php) can send them. Profile pictures need a login. The path is checked so `../` cannot leave the folder.

```php
public static function path(string $folder, ?string $name): ?string
{
    if (!preg_match('/^[A-Za-z0-9_-]{1,80}\.(jpe?g|png|gif)$/', (string) $name)) {
        return null;
    }
    $root = realpath(self::folder($folder));
    $path = $root ? realpath($root . DIRECTORY_SEPARATOR . $name) : false;
    return $path && dirname($path) === $root ? $path : null;
}
```

**b) The content is checked, not the name** ([ImageInspector](Enhanced/app/Security/ImageInspector.php)). The first bytes, the image header and the extension must all agree. Double extensions like `shell.php.png` and pictures with PHP or script code inside are refused.

**c) Hidden photo data is removed** ([MetadataStripper](Enhanced/app/Security/MetadataStripper.php)). Phone photos can contain the GPS position of the user's house. The original kept this data and everybody could download it. We remove it before saving and keep only the number that says which way is up.

```php
// Keep JFIF (E0), colour profile (E2) and Adobe colour info (EE). Drop the other APP parts and comments (FE).
if ((!$isApp && $marker !== 0xFE) || in_array($marker, [0xE0, 0xE2, 0xEE], true)) {
    $out .= $segment;
} elseif ($marker === 0xE1 && ($turn = self::orientation($segment)) > 1) {
    // Keep only the "which way is up" number, or phone photos would show sideways.
    $out .= "\xFF\xE1\x00\x22Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0" . chr($turn) . "\0\0\0\0\0\0";
}
```

**d) File integrity check** ([IntegrityMonitor](Enhanced/app/Security/IntegrityMonitor.php)). It saves a SHA-256 hash of all project files. Later it shows which file was changed, added or removed, for example if an attacker puts a web shell in `public/`.

```bash
php artisan security:files save
php artisan security:files check
```

**e) Web server settings** ([public/.htaccess](Enhanced/public/.htaccess)). `index.php` is the only PHP file that can run:

```apache
# index.php is the only PHP file that may run (also catches names like evil.php.jpg)
RewriteRule ^(?!index\.php$).*\.(php[0-9]?|phtml|phar|pht|phps)(\.|$|/) - [F,L,NC]
```

It also blocks hidden files such as `.env` and `.git`, blocks backup and database files (`.bak`, `.sql`, `.sqlite` and more), turns off directory listing and sends security headers. The [.htaccess](Enhanced/.htaccess) in the project folder sends everything to `public/`, so on XAMPP nobody can download `.env` or the database even if the web root is set wrong. We tested both on Apache.

## 6. Before and after

We ran both versions next to each other and did the same things in both.

| What we tried | Original | Enhanced |
|---|---|---|
| Register with `password123` | accepted | refused |
| Open the dashboard as a normal user | 200, opens | 403 |
| Open the "add category" page as a normal user | 200, opens | 403 |
| Open the edit form of another user's recipe | 200, opens | 403 |
| Open the edit form of another user's profile | 200, opens | 403 |
| See the email of another user without login | shown | hidden |
| Recipe name `<script>alert(1)</script>` | saved (Blade escapes it) | refused |
| JPG with PHP code inside | saved | refused |
| JPG with the extension `.png` | saved | refused |
| Photo with GPS data | GPS still in the file | GPS removed |
| Reset password for an unknown email | "We can't find a user" | same answer for every email |
| Login request with the Origin of another website | processed | 403 |
| Content Security Policy | none | sent on every page |
| Drop a table with the website's database account | not limited, SQLite has no accounts | refused by MySQL |

The automated tests are in [Enhanced/tests/Feature](Enhanced/tests/Feature). They use a temporary database, so they do not change your data. Run them with `php artisan test`.

## 7. Limits

- The query firewall only knows the usual attack shapes. It is a second layer, and bound parameters are still the main protection.
- The security log shows if a row was changed or removed in the middle, but not if only the last rows were removed.
- The hashes use `APP_KEY`. Somebody who has the key and can also write to the server could make new ones.
- An attacker can lock an account for some minutes by typing wrong passwords. That is why the locks are short.
- The root account of a new XAMPP has no password. On a real server it must have one, and MySQL should only accept connections from the same computer.
- The website must run on HTTPS in real use. Then `SESSION_SECURE_COOKIE` must be `true`, and the HSTS header is sent automatically.

## 8. References

1. AliiAssi, *laravel-recipe-sharing-platform* (the open source project our original application is based on). https://github.com/AliiAssi/laravel-recipe-sharing-platform
2. Laravel, *Laravel 11.x Documentation*. https://laravel.com/docs/11.x
3. OWASP, *Input Validation Cheat Sheet*. https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html
4. OWASP, *Authentication Cheat Sheet*. https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html
5. OWASP, *Session Management Cheat Sheet*. https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
6. OWASP, *Authorization Cheat Sheet*. https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html
7. OWASP, *Content Security Policy Cheat Sheet*. https://cheatsheetseries.owasp.org/cheatsheets/Content_Security_Policy_Cheat_Sheet.html
8. OWASP, *Cross-Site Request Forgery Prevention Cheat Sheet*. https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html
9. OWASP, *SQL Injection Prevention Cheat Sheet*. https://cheatsheetseries.owasp.org/cheatsheets/SQL_Injection_Prevention_Cheat_Sheet.html
10. OWASP, *File Upload Cheat Sheet*. https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html
11. IETF, *RFC 6238: TOTP, Time-Based One-Time Password Algorithm*. https://www.rfc-editor.org/rfc/rfc6238
12. Apache, *mod_rewrite*. https://httpd.apache.org/docs/2.4/mod/mod_rewrite.html
