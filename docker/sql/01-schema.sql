-- Database schema of the application. The MariaDB container runs the scripts in this directory (in alphabetical order)
-- only when the database is created for the first time. To run them again, recreate the database:
--     docker compose down -v && docker compose up -d     (this deletes all data!)
-- These scripts create the INITIAL database. Later changes of the schema (new tables, new columns) belong to the
-- directory migrations/ and are applied by tools/migrate.php (see docs/32-Zmeny-databázovej-schémy.md).

-- Users of the application, used by App\Auth\DbAuthenticator and App\Models\User
CREATE TABLE `users`
(
    `id`       INT AUTO_INCREMENT PRIMARY KEY,
    `login`    VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,              -- password hash from password_hash(), never the password itself
    `role`     VARCHAR(20)  NOT NULL DEFAULT 'user'
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
