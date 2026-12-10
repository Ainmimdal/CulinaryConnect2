# Assignment 7 – Database Security Hardening Report
**Project:** CulinaryConnect (Laravel 11, PHP 8.2, SQLite)
**Scope:** every controller/route that touches the database.

---

## 1. Initial audit (Step 1 – SQL injection)

### 1.1 Injection points (user input that reaches a query)

| # | Entry point | Input | Query layer |
|---|---|---|---|
| 1 | `POST /login` (Laravel Auth) | email, password | Eloquent |
| 2 | `POST /register` | name, email, password | Eloquent |
| 3 | `POST /search` (`HomeController::search`) | category, cuisine_type, ingredients, cooking_time, level | Query builder, `LIKE` |
| 4 | `GET /recipe/{id}`, `/recipe/form/{id}`, `PUT /recipe/{id}`, `DELETE /recipe/{recipe}` | id (URL) | Eloquent |
| 5 | `POST /recipe` | name, ingredients, cooking_time, difficulty, categories[] … | Eloquent |
| 6 | `GET /profile/{id}`, `/profile/edit/{id}`, `POST /profile/update/{id}`, `/profile/updateprofilePrivacy/{id}` | id, name, email, passwords | Eloquent |
| 7 | `POST /favorite` | user_id, recipe_id (hidden fields) | Eloquent |
| 8 | `POST /rated`, `GET /rated/{id}` | rating, recipe_id, id | Eloquent + `DB::raw('AVG(..)')` (no user input) |
| 9 | `POST /review`, `GET /review/{id}` | review_text, recipe_id, id | Eloquent / `DB::table()` |
| 10 | `POST /category` | categoryName | Eloquent |

### 1.2 Test results (original code)

* **Error exposure (`'`)** – the app shipped with `APP_DEBUG=true` in `.env`, so *any* unhandled exception rendered the full Laravel/Ignition page (stack trace, file paths, raw SQL with bindings). Unvalidated values reaching the DB (e.g. `difficulty`, `recipe_id` on reviews/ratings) produced `QueryException` pages such as
  `SQLSTATE[23000]: Integrity constraint violation … CHECK constraint failed: difficulty (SQL: insert into "recipes" …)`.
  → **Yes, detailed database errors were exposed.**
* **Authentication bypass (`' OR '1'='1' --`)** – **not exploitable.** Login goes through Eloquent, which sends the email as a bound parameter and checks the password with `Hash::check`. Confirmed by an automated test (`test_login_sql_injection_bypass_fails`).
* **Classic string-concatenated SQL** – a grep for `DB::select/statement/unprepared`, `whereRaw`, `selectRaw`, `orderByRaw`, `havingRaw` found **no** place where user input is concatenated into SQL. The only `DB::raw` calls are `AVG(...)` over fixed column names.
* **Weaknesses that remained even though injection itself was blocked:**
  * Numeric inputs were used without type checks (`category`, `cooking_time`, `recipe_id`, route `{id}`), so malformed values reached the database layer instead of being rejected.
  * `difficulty` was not whitelisted (and the forms post lowercase `easy` while the enum is `Easy`), so bad input produced raw DB errors.
  * Search `LIKE` values were unbounded in length.

**How the vulnerable pattern would look in this code base** (what we guarded against / what the fix replaces): the search originally relied on loosely-typed request values, e.g.

```php
if ($request->cooking_time == 30) { ... }                    // loose comparison on raw string
$query->where('recipe_category.category_id', $request->category); // no type check
```

---

## 2. Mitigation (Step 2)

### 2.1 Parameterized queries
The app already used Eloquent / the query builder everywhere, which binds every value as a prepared-statement parameter (`?`). No concatenated SQL existed, so no statements needed rewriting. I verified this by grep and by running injection payloads (`'`, `' OR '1'='1' --`, `1; DROP TABLE recipes; --`) through search and login: results stayed normal and `recipes` was untouched.

Critical function – before / after (`HomeController::search`):

```php
// BEFORE
$query = Recipe::query();
if ($request->filled('category') && $request->category != '') {
    $query->join(...)->where('recipe_category.category_id', $request->category);
}
if ($request->filled('cuisine_type') && $request->cuisine_type != '') {
    $query->where('cuisine_type','like', '%' . $request->cuisine_type . '%');
}
if ($request->cooking_time == 30) { ... }
```

```php
// AFTER
$request->validate([
    'category'     => 'nullable|integer|min:1',
    'cuisine_type' => 'nullable|string|max:100',
    'ingredients'  => 'nullable|string|max:255',
    'cooking_time' => 'nullable|integer|in:30,60,90',
    'level'        => 'nullable|in:Easy,Medium,Hard',
]);
$like = fn (string $v) => '%' . $v . '%';      // value is still BOUND, never spliced into SQL

$query->where('recipe_category.category_id', (int) $request->category);
$query->where('cuisine_type', 'like', $like($request->cuisine_type));   // -> where cuisine_type like ?
if ((int) $request->cooking_time === 30) { ... }
```

### 2.2 Input validation / casting (numeric & enumerated fields)

| File | Field | Hardening |
|---|---|---|
| `routes/web.php` | `{id}`, `{recipe}` | `Route::pattern(..., '[0-9]+')` – non-numeric IDs return 404 before any query runs |
| `HomeController::search` | `category` | `integer\|min:1` + `(int)` cast |
| | `cooking_time` | `integer\|in:30,60,90` + `(int)` strict comparison |
| | `level` | whitelist `Easy,Medium,Hard` |
| `RecipeController::store/update` | `cooking_time` | `integer\|min:1\|max:10000` |
| | `difficulty` | normalised then whitelisted `in:Easy,Medium,Hard` |
| | `image` | `mimes:jpeg,png,jpg,gif\|max:2048` |
| `RatingController::store` | `recipe_id` | `integer\|exists:recipes,id` |
| `ReviewController::store` | `recipe_id`, `review_text` | `integer\|exists:recipes,id`, `max:5000` |
| `FavoriteController::store` | `recipe_id` | `exists:recipes,id` |
| `UserController::update` | `email` | `email\|unique` (ignoring self), image `mimes` |
| `UserController::updateprofilePrivacy` | `new` | `min:8` |

---

## 3. Error handling (Step 3)

Steps taken (Laravel):

1. `.env`: `APP_DEBUG=false`, `APP_ENV=production`; the committed template `.env copy.example` now also defaults to `APP_DEBUG=false`.
2. `bootstrap/app.php`: a `QueryException` renderer logs the real error server-side (`storage/logs`) and returns the generic 500 view, so raw SQL/driver text can never reach a response even if debug is turned on by mistake.
3. Added standalone, generic pages `resources/views/errors/{403,404,419,429,500,503}.blade.php` (e.g. "We're sorry, an error has occurred."). They don't extend the main layout, so they still render if the database is down.
4. Test `test_errors_are_generic` confirms no "Stack trace" text appears.

---

## 4. Database privilege reduction (Step 4)

**Audit finding:** the project uses **SQLite** (`DB_CONNECTION=sqlite`, file `database/database.sqlite`). SQLite has no database users or `GRANT`s, so the application connects with whatever the PHP process can do to that file. There is therefore no separate `web_app_user` to restrict, and the "original permissions" were effectively *full read/write/DDL on the file*, plus the DDL power of the migration commands run by the same OS user.

| | Original | Final |
|---|---|---|
| Effective rights of the app | SELECT, INSERT, UPDATE, DELETE, **and** CREATE/ALTER/DROP (any code running as the PHP user can alter schema; `php artisan migrate` shares the same identity) | App runtime needs only SELECT, INSERT, UPDATE, DELETE |
| Control | none | Deployment script `database/least_privilege.sql` (MySQL/MariaDB/PostgreSQL) creates a runtime account with DML only and a separate migration account with DDL |

Justification: all runtime code paths (`Model::create/save/delete`, `where`, joins, `AVG`) are plain DML. Schema changes happen only through migrations, run by a separate, deployment-time account. The app account never needs `DROP`, `ALTER`, `CREATE`, `GRANT`, or `FILE`, so a successful injection could read/modify rows but could not drop tables or change the schema. For SQLite itself, the recommended equivalent is OS-level: the web server user gets write access only to `database.sqlite` and its directory, not to application source. See the SQL script for the production setup. (This is documentation/deployment hardening; it was not applied to the local SQLite file.)

---

## 5. Authorization / IDOR audit (Step 5)

### 5.1 Direct object references found
`/profile/{id}`, `/profile/edit/{id}`, `/profile/update/{id}`, `/profile/updateprofilePrivacy/{id}`, `/recipe/{id}`, `/recipe/form/{id}`, `/recipe/{id}` (PUT), `/recipe/{recipe}` (DELETE), `/rated/{id}`, `/review/{id}`, and hidden form fields `user_id` / `recipe_id`.

### 5.2 Test as User A against User B – findings

| # | Endpoint | Result on original code | Severity |
|---|---|---|---|
| 1 | `POST /favorite` (hidden `user_id`) | **Vulnerable.** User A edits the hidden field to B's id and adds/removes favorites on B's account. | High |
| 2 | `POST /profile/updateprofilePrivacy/{id}` | **Vulnerable.** No ownership check; any logged-in user could target another account's password change (needs the old password, but it is the wrong trust boundary and enables guessing). | High |
| 3 | `GET /profile/edit/{id}` | **Vulnerable.** User A could open B's edit form and see B's name/email. | Medium |
| 4 | `GET /recipe/form/{id}` | **Vulnerable.** User A could open the edit form (with all data) for B's recipe. (Saving was already blocked.) | Low |
| 5 | `PUT /recipe/{id}`, `DELETE /recipe/{recipe}`, `POST /profile/update/{id}` | Already checked ownership – safe. | – |
| 6 | `GET /mailing` (unauthenticated) | Not IDOR, but anyone could trigger a notification to **all users**. Removed. | Medium |
| 7 | `GET /profile/{id}`, `/recipe/{id}`, `/review/{id}`, `/rated/{id}` | Public by design (profiles/recipes are shared content); non-existent id now returns 404. | – |

### 5.3 Detailed example – `FavoriteController::store`

```php
// BEFORE: trusts a client-supplied user_id
$request->validate(['user_id' => 'required|exists:users,id', 'recipe_id' => 'required|exists:recipes,id']);
$existingFavorite = Favorite::where('user_id', $request->user_id)
    ->where('recipe_id', $request->recipe_id)->first();
...
Favorite::create(['user_id' => $request->user_id, 'recipe_id' => $request->recipe_id]);
```

Attack: log in as A, change `<input type="hidden" name="user_id" value="1">` to B's id → the favorite is toggled on B's account.

```php
// AFTER: identity comes only from the authenticated session
$request->validate(['recipe_id' => 'required|exists:recipes,id']);
$userId = auth()->id();
$existingFavorite = Favorite::where('user_id', $userId)
    ->where('recipe_id', $request->recipe_id)->first();
...
Favorite::create(['user_id' => $userId, 'recipe_id' => $request->recipe_id]);
```

Other authorization checks added (run before the model is queried/rendered):

```php
// UserController::edit and ::updateprofilePrivacy
abort_unless((int) $id === auth()->id(), 403);

// RecipeController::edit
abort_unless($recipe->user_id === auth()->id(), 403);
```

---

## 6. Re-test (Step 6)

An automated suite, `tests/Feature/SecurityHardeningTest.php`, covers Steps 1 and 5. It runs against an in-memory SQLite database (`phpunit.xml` now sets `DB_DATABASE=:memory:` so `RefreshDatabase` can never wipe the real `database.sqlite`).

| Test | Before | After |
|---|---|---|
| SQLi payloads in search don't error / bypass; non-integer `category` rejected | FAIL (500 / unvalidated) | PASS |
| Login `' OR '1'='1' --` bypass | PASS (already safe) | PASS |
| Non-numeric ID → 404 | FAIL | PASS |
| IDOR: edit forms & password change for another user → 403 | FAIL | PASS |
| IDOR: favorite uses session user, ignores posted `user_id` | FAIL | PASS |
| Review/rating with unknown `recipe_id` → validation error, not DB error | FAIL | PASS |
| `/mailing` route removed | FAIL | PASS |
| Generic 404 page, no stack trace | PASS | PASS |

Result: **before 2/8 passing, after 8/8 passing** (`php artisan test --filter=SecurityHardeningTest`). Laravel's stock `ExampleTest` fails in this checkout because the Vite assets (`public/build`) are not built; this is unrelated to the changes.

To run: `php artisan test --filter=SecurityHardeningTest`

## 6b. Live demonstration evidence (before vs. after)

Captured from the running application in a headless browser, using two demo accounts (Alice = standard user, Bob = another user who owns recipe 6) on a **copy** of the database. "Before" = original code with `APP_DEBUG=true`; "After" = hardened code with `APP_DEBUG=false`.

### E1. Login SQL injection (`' OR '1'='1' --`)
Original code: login is rejected (Eloquent binds the value). Hardened code: unchanged, still rejected. No bypass in either version.

![E1 before](screenshots/before_01_login_sqli.png)
![E1 after](screenshots/after_01_login_sqli.png)

### E2. Error exposure (tampered `recipe_id = 9999'` on the review form)
**Before:** the full debug page leaks the table name, column names, bound values, the controller source and the file path. **After:** the input is rejected by validation; nothing is stored (`recipe_reviews` count = 0) and no database detail is shown.

![E2 before](screenshots/before_02_error_exposure.png)
![E2 after](screenshots/after_02_error_exposure.png)

### E3. Search injection payload (`' OR '1'='1' --` in cuisine type)
Both versions treat the payload as plain text (parameterized `LIKE ?`), so no extra rows are returned and no error occurs.

![E3 before](screenshots/before_03_search_sqli.png)
![E3 after](screenshots/after_03_search_sqli.png)

### E4. IDOR – Alice opens Bob's profile edit form (`/profile/edit/4`)
**Before:** Bob's name and e-mail are shown to Alice. **After:** 403.

![E4 before](screenshots/before_04_idor_profile_edit.png)
![E4 after](screenshots/after_04_idor_profile_edit.png)

### E5. IDOR – Alice opens the edit form for Bob's recipe (`/recipe/form/6`)
**Before:** the edit form for Bob's recipe loads for Alice. **After:** 403.

![E5 before](screenshots/before_05_idor_recipe_edit.png)
![E5 after](screenshots/after_05_idor_recipe_edit.png)

### E6. IDOR – favorites with a tampered hidden `user_id`
Alice changes the hidden `user_id` to Bob's id (4) and submits. The screenshots show **Bob's** favorites page afterwards. **Before:** the recipe appears in Bob's favorites although Bob never favorited it. **After:** Bob's list is empty; the favorite was saved to Alice (database check: `favorite_recipes` = `[{user_id: 3, recipe_id: 6}]`).

![E6 before](screenshots/before_06_idor_favorite_bob_favorites.png)
![E6 after](screenshots/after_06_idor_favorite_bob_favorites.png)

### E7. Unauthenticated `/mailing` route
**Before:** a logged-out visitor gets HTTP 200 (blank page) and the app sends a notification to every user. **After:** route removed, 404.

![E7 before](screenshots/before_07_mailing_route.png)
![E7 after](screenshots/after_07_mailing_route.png)

### E8. Non-numeric ID (`/recipe/1 OR 1=1`)
**Before:** reaches the controller/database layer. **After:** 404 before any query runs.

![E8 before](screenshots/before_08_non_numeric_id.png)
![E8 after](screenshots/after_08_non_numeric_id.png)

---

## 7. Files changed

`app/Http/Controllers/{Home,User,Recipe,Favorite,Rating,Review}Controller.php`, `routes/web.php`, `bootstrap/app.php`, `resources/views/errors/*`, `resources/views/home.blade.php` (typo `meduim` → `medium`), `.env copy.example`, `phpunit.xml`, `tests/Feature/SecurityHardeningTest.php`, `database/least_privilege.sql`, `docs/Security_Audit_Report.md`, `docs/screenshots/*`.

## 8. Remaining recommendations
* Rate-limit `/login` (Laravel's login throttle is on by default for `Auth::routes()`; consider a stricter policy).
* Move uploads from `public/` to private storage and serve through a controller.
* `/profile/{id}` shows the user's email publicly – consider hiding it for other users.
* Run production with a non-SQLite server and apply `database/least_privilege.sql`.
