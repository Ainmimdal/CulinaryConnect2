# Assignment 7 - Database Security Hardening Report
**Project:** CulinaryConnect (Laravel 11, PHP 8.2, SQLite)
**What I checked:** every controller and route that uses the database.

---

## 1. Initial audit (Step 1 - SQL injection)

### 1.1 Injection points (places where user input goes into a query)

| # | Entry point | Input | How the query is made |
|---|---|---|---|
| 1 | `POST /login` | email, password | Eloquent |
| 2 | `POST /register` | name, email, password | Eloquent |
| 3 | `POST /search` (`HomeController::search`) | category, cuisine_type, ingredients, cooking_time, level | Query builder, `LIKE` |
| 4 | `GET /recipe/{id}`, `/recipe/form/{id}`, `PUT /recipe/{id}`, `DELETE /recipe/{recipe}` | id in the URL | Eloquent |
| 5 | `POST /recipe` | name, ingredients, cooking_time, difficulty, categories | Eloquent |
| 6 | `GET /profile/{id}`, `/profile/edit/{id}`, `POST /profile/update/{id}`, `/profile/updateprofilePrivacy/{id}` | id, name, email, passwords | Eloquent |
| 7 | `POST /favorite` | user_id, recipe_id (hidden fields) | Eloquent |
| 8 | `POST /rated`, `GET /rated/{id}` | rating, recipe_id, id | Eloquent and `DB::raw('AVG(..)')` (no user input in it) |
| 9 | `POST /review`, `GET /review/{id}` | review_text, recipe_id, id | Eloquent / `DB::table()` |
| 10 | `POST /category` | categoryName | Eloquent |

### 1.2 What I found when testing the original code

* **Error exposure (typing `'`):** the app had `APP_DEBUG=true` in `.env`, so any error showed the full Laravel debug page with the stack trace, file paths and the raw SQL with the values. Some inputs were never checked before reaching the database (like `difficulty`, or `recipe_id` on reviews and ratings) and caused pages like this:
  `SQLSTATE[23000]: Integrity constraint violation ... CHECK constraint failed: difficulty (SQL: insert into "recipes" ...)`.
  So yes, the app showed detailed database errors. (See screenshot E2.)
* **Login bypass (`' OR '1'='1' --`):** this did not work. Login uses Eloquent, which sends the email as a bound value and checks the password with `Hash::check`. I also made a test for it (`test_login_sql_injection_bypass_fails`).
* **Normal string-joined SQL:** I searched the code for `DB::select`, `DB::statement`, `unprepared`, `whereRaw`, `selectRaw`, `orderByRaw` and `havingRaw`. I did not find any place where user input is joined into a SQL string. The only `DB::raw` calls are `AVG(...)` on fixed column names.
* **Other weak points, even though injection itself did not work:**
  * Number inputs (`category`, `cooking_time`, `recipe_id`, the `{id}` in routes) were not checked, so bad values went all the way to the database instead of being rejected.
  * `difficulty` was not checked against the allowed values. The forms also send lowercase `easy` but the database enum is `Easy`, so wrong input gave a raw database error.
  * The search text fields had no length limit.

The search function relied on raw request values with no type checks, for example:

```php
if ($request->cooking_time == 30) { ... }                    // loose comparison on a raw string
$query->where('recipe_category.category_id', $request->category); // no type check
```

---

## 2. Fixing it (Step 2)

### 2.1 Parameterized queries
The app already used Eloquent and the query builder everywhere. These always send values as bound parameters (`?`), so there was no concatenated SQL to replace. I checked this by searching the code and by sending payloads (`'`, `' OR '1'='1' --`, `1; DROP TABLE recipes; --`) through search and login. Results stayed normal and the `recipes` table was not touched.

Important function, before and after (`HomeController::search`):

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
$like = fn (string $v) => '%' . $v . '%';      // the value is still bound, not put into the SQL text

$query->where('recipe_category.category_id', (int) $request->category);
$query->where('cuisine_type', 'like', $like($request->cuisine_type));   // becomes: where cuisine_type like ?
if ((int) $request->cooking_time === 30) { ... }
```

### 2.2 Input validation and casting (number and fixed-value fields)

| File | Field | What I did |
|---|---|---|
| `routes/web.php` | `{id}`, `{recipe}` | `Route::pattern(..., '[0-9]+')`, so a non-number gives 404 before any query runs |
| `HomeController::search` | `category` | `integer\|min:1` and `(int)` cast |
| | `cooking_time` | `integer\|in:30,60,90` and strict `(int)` comparison |
| | `level` | only `Easy,Medium,Hard` allowed |
| `RecipeController::store/update` | `cooking_time` | `integer\|min:1\|max:10000` |
| | `difficulty` | fixed to the right case, then only `Easy,Medium,Hard` allowed |
| | `image` | `mimes:jpeg,png,jpg,gif\|max:2048` |
| `RatingController::store` | `recipe_id` | `integer\|exists:recipes,id` |
| `ReviewController::store` | `recipe_id`, `review_text` | `integer\|exists:recipes,id`, `max:5000` |
| `FavoriteController::store` | `recipe_id` | `exists:recipes,id` |
| `UserController::update` | `email` | `email\|unique` (ignoring the user's own), image `mimes` |
| `UserController::updateprofilePrivacy` | `new` | `min:8` |

---

## 3. Error handling (Step 3)

What I did in Laravel:

1. In `.env` I set `APP_DEBUG=false` and `APP_ENV=production`. The example env file (`.env copy.example`) now also has `APP_DEBUG=false`.
2. In `bootstrap/app.php` I added a handler for `QueryException`. It writes the real error to the log (`storage/logs`) and shows the generic 500 page, so raw SQL never reaches the user even if debug is turned on by mistake.
3. I added simple error pages in `resources/views/errors/` for 403, 404, 419, 429, 500 and 503 (for example "We're sorry, an error has occurred."). They do not use the main layout, so they still work if the database is down.
4. The test `test_errors_are_generic` checks that no "Stack trace" text shows up.

---

## 4. Database privileges (Step 4)

**What I found:** the project uses **SQLite** (`DB_CONNECTION=sqlite`, file `database/database.sqlite`). SQLite has no database users or `GRANT`, so there is no separate `web_app_user` to reduce. The app just uses whatever the PHP process can do to that file. So the original permission was basically full read, write and schema changes on the file, and `php artisan migrate` runs as the same user.

| | Original | Final |
|---|---|---|
| What the app can do | SELECT, INSERT, UPDATE, DELETE and also CREATE/ALTER/DROP (anything running as the PHP user can change the schema) | App only needs SELECT, INSERT, UPDATE, DELETE |
| How it is controlled | not controlled | `database/least_privilege.sql` (for MySQL/MariaDB) makes one account for the app with data access only and a different account for migrations |

Why this is enough: everything the app does while running is normal data work (`create`, `save`, `delete`, `where`, joins, `AVG`). Schema changes only happen with migrations, which use the separate account when deploying. The app account never needs `DROP`, `ALTER`, `CREATE`, `GRANT` or `FILE`. So even if an injection worked, the attacker could read or change rows but could not drop tables or change the schema. For SQLite itself, the same idea is done with file permissions: the web server user should only write to `database.sqlite` and its folder, not to the source code. Note that I did not apply this to the local SQLite file, it is documented for deployment.

---

## 5. Authorization and IDOR (Step 5)

### 5.1 Pages that use an ID directly
`/profile/{id}`, `/profile/edit/{id}`, `/profile/update/{id}`, `/profile/updateprofilePrivacy/{id}`, `/recipe/{id}`, `/recipe/form/{id}`, `/recipe/{id}` (PUT), `/recipe/{recipe}` (DELETE), `/rated/{id}`, `/review/{id}`, and the hidden form fields `user_id` and `recipe_id`.

### 5.2 Testing as User A against User B

| # | Endpoint | Result on the original code | Severity |
|---|---|---|---|
| 1 | `POST /favorite` (hidden `user_id`) | **Vulnerable.** User A changes the hidden field to B's id and adds favorites to B's account. | High |
| 2 | `POST /profile/updateprofilePrivacy/{id}` | **Vulnerable.** No ownership check, so any logged-in user could use it on another account's id (the old password is still needed, but the check is in the wrong place). | High |
| 3 | `GET /profile/edit/{id}` | **Vulnerable.** User A could open B's edit form and see B's name and email. | Medium |
| 4 | `GET /recipe/form/{id}` | **Vulnerable.** User A could open the edit form of B's recipe (saving was already blocked). | Low |
| 5 | `PUT /recipe/{id}`, `DELETE /recipe/{recipe}`, `POST /profile/update/{id}` | Already had ownership checks, so these were safe. | - |
| 6 | `GET /mailing` (no login) | Not really IDOR, but anyone could send a notification to **all users**. I removed it. | Medium |
| 7 | `GET /profile/{id}`, `/recipe/{id}`, `/review/{id}`, `/rated/{id}` | Public on purpose (profiles and recipes are shared). A missing id now gives 404. | - |

### 5.3 Detailed example - `FavoriteController::store`

```php
// BEFORE: trusts a user_id sent by the browser
$request->validate(['user_id' => 'required|exists:users,id', 'recipe_id' => 'required|exists:recipes,id']);
$existingFavorite = Favorite::where('user_id', $request->user_id)
    ->where('recipe_id', $request->recipe_id)->first();
...
Favorite::create(['user_id' => $request->user_id, 'recipe_id' => $request->recipe_id]);
```

Attack: log in as A, change `<input type="hidden" name="user_id" value="1">` to B's id, and the favorite is added to B's account.

```php
// AFTER: the user comes only from the login session
$request->validate(['recipe_id' => 'required|exists:recipes,id']);
$userId = auth()->id();
$existingFavorite = Favorite::where('user_id', $userId)
    ->where('recipe_id', $request->recipe_id)->first();
...
Favorite::create(['user_id' => $userId, 'recipe_id' => $request->recipe_id]);
```

Other checks I added (they run before the data is loaded or shown):

```php
// UserController::edit and ::updateprofilePrivacy
abort_unless((int) $id === auth()->id(), 403);

// RecipeController::edit
abort_unless($recipe->user_id === auth()->id(), 403);
```

---

## 6. Re-test (Step 6)

I wrote automated tests in `tests/Feature/SecurityHardeningTest.php` for Step 1 and Step 5. They run on an in-memory SQLite database (I set `DB_DATABASE=:memory:` in `phpunit.xml`, so `RefreshDatabase` can never wipe the real `database.sqlite`).

| Test | Before | After |
|---|---|---|
| SQL payloads in search do not cause errors, and a non-integer `category` is rejected | FAIL | PASS |
| Login `' OR '1'='1' --` bypass | PASS (already safe) | PASS |
| Non-numeric ID gives 404 | FAIL | PASS |
| IDOR: edit forms and password change for another user give 403 | FAIL | PASS |
| IDOR: favorite uses the session user and ignores the posted `user_id` | FAIL | PASS |
| Review or rating with an unknown `recipe_id` gives a validation error, not a database error | FAIL | PASS |
| `/mailing` route removed | FAIL | PASS |
| Generic 404 page, no stack trace | PASS | PASS |

Result: **2 of 8 passed before, 8 of 8 pass after** (`php artisan test --filter=SecurityHardeningTest`).

To run: `php artisan test --filter=SecurityHardeningTest`

## 6b. Demo screenshots (before and after)

These screenshots use two test accounts: Alice (a normal user) and Bob (another user who owns recipe 6). "Before" is the original code and "After" is the fixed code.

### E1. Login SQL injection (`' OR '1'='1' --`)
In the original code the login is rejected because Eloquent binds the value. After the changes it is the same. There is no bypass in either version.

![E1 before](screenshots/before_01_login_sqli.png)
![E1 after](screenshots/after_01_login_sqli.png)

### E2. Error exposure (changed `recipe_id` to `9999'` on the review form)
**Before:** the debug page shows the table name, column names, the values, the controller code and the file path. **After:** validation rejects the input. Nothing is saved (`recipe_reviews` count is 0) and no database details are shown.

![E2 before](screenshots/before_02_error_exposure.png)
![E2 after](screenshots/after_02_error_exposure.png)

### E3. Search with an injection payload (`' OR '1'='1' --` in cuisine type)
Both versions treat the payload as normal text (`LIKE ?`), so no extra rows come back and there is no error.

![E3 before](screenshots/before_03_search_sqli.png)
![E3 after](screenshots/after_03_search_sqli.png)

### E4. IDOR - Alice opens Bob's profile edit form (`/profile/edit/4`)
**Before:** Alice can see Bob's name and email. **After:** 403.

![E4 before](screenshots/before_04_idor_profile_edit.png)
![E4 after](screenshots/after_04_idor_profile_edit.png)

### E5. IDOR - Alice opens the edit form of Bob's recipe (`/recipe/form/6`)
**Before:** the form loads for Alice. **After:** 403.

![E5 before](screenshots/before_05_idor_recipe_edit.png)
![E5 after](screenshots/after_05_idor_recipe_edit.png)

### E6. IDOR - favorites with a changed hidden `user_id`
Alice changes the hidden `user_id` to Bob's id (4) and submits. The screenshots show **Bob's** favorites page after that. **Before:** the recipe shows up in Bob's favorites even though Bob never added it. **After:** Bob's list is empty and the favorite was saved to Alice (database check: `favorite_recipes` = `[{user_id: 3, recipe_id: 6}]`).

![E6 before](screenshots/before_06_idor_favorite_bob_favorites.png)
![E6 after](screenshots/after_06_idor_favorite_bob_favorites.png)

### E7. `/mailing` route without login
**Before:** someone who is not logged in gets a blank 200 page and the app sends a notification to every user. **After:** the route is removed and gives 404.

![E7 before](screenshots/before_07_mailing_route.png)
![E7 after](screenshots/after_07_mailing_route.png)

### E8. Non-numeric ID (`/recipe/1 OR 1=1`)
**Before:** it gets to the controller and the database layer. **After:** 404 before any query runs.

![E8 before](screenshots/before_08_non_numeric_id.png)
![E8 after](screenshots/after_08_non_numeric_id.png)

---

## 7. Files changed

`app/Http/Controllers/{Home,User,Recipe,Favorite,Rating,Review}Controller.php`, `routes/web.php`, `bootstrap/app.php`, `resources/views/errors/*`, `resources/views/home.blade.php` (typo `meduim` changed to `medium`), `.env copy.example`, `phpunit.xml`, `tests/Feature/SecurityHardeningTest.php`, `database/least_privilege.sql`, `docs/Security_Audit_Report.md`, `docs/screenshots/*`.

## 8. Things that could still be improved
* Add a stricter rate limit on `/login` (Laravel already throttles login by default with `Auth::routes()`).
* Move uploaded images out of `public/` into private storage and serve them through a controller.
* `/profile/{id}` shows the user's email to everyone, it could be hidden for other users.
* Use a real database server (not SQLite) in production and run `database/least_privilege.sql`.
