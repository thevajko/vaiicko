-- Initial data. The user admin / admin is only for development: delete it or change its password before you deploy
-- the application to a public server. A hash of your own password is created e.g. by:
--     docker compose exec web php -r "echo password_hash('secret', PASSWORD_DEFAULT);"

INSERT INTO `users` (`login`, `password`, `role`)
VALUES ('admin', '$2y$10$GRA8D27bvZZw8b85CAwRee9NH5nj4CQA6PDFMc90pN9Wi4VAWq3yq', 'admin');
