-- Least-privilege accounts for production (MySQL / MariaDB syntax).
-- Local development uses SQLite, which has no users/GRANTs; use OS file permissions there.

-- 1) Runtime account used by the web app (.env DB_USERNAME): data access only.
CREATE USER 'culinary_app'@'localhost' IDENTIFIED BY 'CHANGE_ME_STRONG_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON culinaryconnect.* TO 'culinary_app'@'localhost';
-- Deliberately NOT granted: DROP, ALTER, CREATE, INDEX, GRANT OPTION, FILE, SUPER.

-- 2) Separate account used only for `php artisan migrate` during deployment.
CREATE USER 'culinary_migrate'@'localhost' IDENTIFIED BY 'CHANGE_ME_ANOTHER_PASSWORD';
GRANT ALL PRIVILEGES ON culinaryconnect.* TO 'culinary_migrate'@'localhost';

FLUSH PRIVILEGES;
-- Verify: SHOW GRANTS FOR 'culinary_app'@'localhost';
