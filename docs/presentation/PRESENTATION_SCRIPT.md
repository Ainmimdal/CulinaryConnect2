# Presentation script (10 minutes, no slides)

Everything is shown live in the browser, the terminal and the code. The talk is about 8 minutes, so 2 minutes are left for questions. It is split in four parts. If your group is smaller, one person takes two parts.

## Before the presentation

Do this at home, and again 10 minutes before class.

1. Open the XAMPP Control Panel and start **MySQL**. If it is off, the Enhanced website only shows "Something went wrong". Then open a terminal in `Enhanced`:

   ```bash
   php artisan security:database check
   php artisan security:demo
   php artisan security:files save
   php artisan serve
   ```

   On a laptop that never had the project, first follow the steps in section 3 of the README.

   Write down the password that `security:demo` prints. It is new every time you run it, and it also resets locks and two-factor.

2. Open a second terminal in `Original`:

   ```bash
   php artisan serve --port=8001
   ```

3. Open a third terminal in `Enhanced` for the commands in the demo.
4. Browser tabs: Original at `http://localhost:8001`, Enhanced at `http://localhost:8000`, and the README on GitHub.
5. In the Original, register a user called Test with the password `password123`, and stay logged in.
6. Log in as `admin@demo.test` in a second browser (or a private window) and turn on two-factor with your phone. Then log out. Check that the phone and laptop time are automatic.
7. Have these files ready on the desktop: a normal food photo, and a text file with `<?php echo 1;` inside, renamed to `shell.jpg`.

8. Keep the backup files open in case something does not work: [demo_backup.mp4](demo_backup.mp4) (2 min 40 s) and [demo_backup.pdf](demo_backup.pdf). They show the original and the enhanced version side by side.

Do not add a recipe in the Original during the demo. Its form sends `easy` but the SQLite database only accepts `Easy`, so it gives an error page. This is an old bug, not a security feature. Use the backup files to show steps 4 and 5.

## Part 1: Introduction and input validation (Speaker 1, 1.5 minutes)

**Say:** "Our app is CulinaryConnect2, a recipe sharing site made with Laravel. Laravel already has some security, like the CSRF token and escaping. We do not present those. Everything we show today is code we added."

**Show in Enhanced, logged in as alice:**

1. Go to *add recipe*. Type `<script>alert(1)</script>` as the name, press Tab, and choose `shell.jpg` as the picture. Both fields show an error.
2. **Say:** "This is the browser check. It reads the first bytes of the file, so it knows this is not a picture. But a hacker can turn JavaScript off, so the server checks everything again."
3. Show `app/Rules/SafeText.php`, the function `hasMarkup`. **Say:** "It decodes two times, because attackers hide tags."

## Part 2: Authentication and authorization (Speaker 2, 2.5 minutes)

1. **Original, logged in as Test:** open `/dashboard`, then `/recipe/form/1`. Both open. **Say:** "Any user can see the dashboard and edit the recipe of another person."
2. **Enhanced, as alice:** open the same two pages. Both say 403.
3. Show the `roles` part in `config/security.php`. **Say:** "Everything that is not in this list is denied."
4. In a private window, try to log in 6 times as `bob@demo.test` with a wrong password. The last one says it is locked. **Say:** "The lock is on the account, so changing the IP address does not help. It gets longer each time."
5. Log in as `admin@demo.test`. It asks for the code from the phone. Type it. **Say:** "We wrote this from the RFC, without a package. A code works only once."

## Part 3: XSS and CSRF (Speaker 3, 1.5 minutes)

1. In Enhanced, press F12 and open the Console. Paste this (Chrome may ask you to type `allow pasting` first, so do that before class):

   ```js
   document.body.insertAdjacentHTML('beforeend', '<img src=x onerror="alert(1)">')
   ```

   No alert comes, and the console shows a Content Security Policy error. **Say:** "Here we pretend that an attacker found a hole. The code is in the page but the browser refuses to run it, because it has no nonce."
2. In the third terminal, send a request like another website does:

   ```bash
   curl.exe -s -o NUL -w "%{http_code}" -X POST http://localhost:8000/login -H "Origin: http://evil.test"
   ```

   It prints 403. **Say:** "The browser always says where a request comes from. If it is not our site we refuse it, even before the token is checked."
3. Show one `@actionToken` line in `resources/views/profile.blade.php`. **Say:** "Deleting needs a second token. It works for one record, one time."

## Part 4: Database and files (Speaker 4, 2.5 minutes)

1. Terminal:

   ```bash
   php artisan security:sql "select * from users where name = '' or '1'='1'"
   ```

   It says refused. **Say:** "All our queries use parameters. This is a second layer, in case a developer makes a mistake later."
2. Same terminal:

   ```bash
   php artisan security:database check
   ```

   Reading is allowed, but CREATE, ALTER and DROP say *refused by MySQL*. **Say:** "The original used SQLite, which has no user accounts. We moved to MySQL, and the website has its own account that can only read and change data. Even if an attacker gets past everything else, they cannot delete a table."
3. As admin, open *Dashboard*, then *Security log*. Point to the wrong logins and the request from evil.test. **Say:** "Every row has a hash of the row before. If somebody changes one row, the chain breaks and this green message becomes red."
4. Terminal, act like a hacker who adds a file, then check:

   ```bash
   echo "hello" > public/shell.php
   php artisan security:files check
   ```

   It says `added: public/shell.php`. Delete the file after this.
5. **Say:** "Uploads are now outside the web folder with random names. We also remove the GPS position from photos, because the original gave the location of the user to everybody."

**Close:** "The README has the full list with code, and a table with before and after. Thank you, we are ready for questions."

## Questions the lecturer may ask

**Is this not already in Laravel?**
Section 4 of the README shows both side by side. Laravel gives one CSRF token per session, a limit for one email and IP together, and escaping. The role system, two-factor, query firewall, one-time tokens, session guard, the CSP and the log are our code.

**You use Laravel's hashing and encryption. Is that your work?**
No. Writing your own encryption is dangerous, so we use the normal functions. Our work is where and how they are used.

**Why validate on the client if the server does it again?**
The client is for the user, so the mistake is seen fast. The server is for security.

**What is a nonce?**
A random value that is new for every page. Only scripts with this value may run, and an attacker cannot guess it.

**What if the attacker sends a fake Origin header?**
With curl you can, but CSRF needs the browser of the victim, with the cookies of the victim. A website cannot change the Origin header in that browser. The token is also still checked.

**Can the query firewall be bypassed?**
Yes, it only knows the common patterns. That is why parameters are the main protection.

**Why did you change from SQLite to MySQL? Is SQLite not secure?**
SQLite is not unsafe by itself. But it is one file without user accounts, so the database cannot limit the website. With MySQL we can give the website only the rights it needs. We left the original as it was, so the comparison is fair.

**Is the MySQL account not just a normal MySQL function?**
GRANT is from MySQL, but Laravel does not set it up. Many projects just use root. We chose the rights, made two accounts, and wrote the command that sets them up and tests them.

**Can an admin delete the security log?**
Not in the website, and the database triggers refuse it. Somebody with full access to the server could remove the triggers, but changed rows then break the hash chain. Removing only the last rows is not detected.

**Why bcrypt and a maximum of 72 bytes?**
bcrypt is slow on purpose, so guessing takes long. It ignores everything after 72 bytes, so we refuse longer passwords instead of cutting them quietly.

**What happens if the user loses the phone?**
There are 8 recovery codes. Each works one time.

**What would you do next?**
HTTPS with secure cookies, email verification, and sending the log to another server.
