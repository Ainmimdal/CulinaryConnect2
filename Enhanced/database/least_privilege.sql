-- Two database accounts with different rights (MySQL / MariaDB).
-- `php artisan security:database` runs this file and fills in random passwords.
-- To do it by hand: replace both CHANGE_ME texts and run it as root.

CREATE DATABASE IF NOT EXISTS culinaryconnect CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 1) The account of the website (DB_USERNAME in .env): it can only read and change data.
CREATE USER IF NOT EXISTS 'culinary_app'@'localhost';
ALTER USER 'culinary_app'@'localhost' IDENTIFIED BY 'CHANGE_ME_APP_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON culinaryconnect.* TO 'culinary_app'@'localhost';
-- Not granted on purpose: CREATE, ALTER, DROP, INDEX, TRIGGER, FILE, GRANT OPTION.

-- 2) The account that makes and changes tables. It is only used for migrations.
CREATE USER IF NOT EXISTS 'culinary_migrate'@'localhost';
ALTER USER 'culinary_migrate'@'localhost' IDENTIFIED BY 'CHANGE_ME_MIGRATE_PASSWORD';
GRANT ALL PRIVILEGES ON culinaryconnect.* TO 'culinary_migrate'@'localhost';
