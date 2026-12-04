-- Database schema of the application. The MariaDB container runs the scripts in this directory (in alphabetical order)
-- only when the database is created for the first time. To run them again, recreate the database:
--     docker compose down -v && docker compose up -d     (this deletes all data!)
-- Add the tables of your application here (or into another script, e.g. 03-my-tables.sql).

-- Users of the application, used by App\Auth\DbAuthenticator and App\Models\User
CREATE TABLE `users`
(
    `id`       INT AUTO_INCREMENT PRIMARY KEY,
    `login`    VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,              -- password hash from password_hash(), never the password itself
    `role`     VARCHAR(20)  NOT NULL DEFAULT 'user'
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
