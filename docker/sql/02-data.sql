-- Example data. Users: admin / admin (role admin) and user / user (role user). Only the password hashes are stored,
-- a hash of your own password is created e.g. by: docker compose exec web php -r "echo password_hash('secret', PASSWORD_DEFAULT);"

INSERT INTO `users` (`id`, `login`, `password`, `role`)
VALUES (1, 'admin', '$2y$10$GRA8D27bvZZw8b85CAwRee9NH5nj4CQA6PDFMc90pN9Wi4VAWq3yq', 'admin'),
       (2, 'user', '$2y$10$V06srJcEDvNLq2jH.K8DyejsG/Fbi6GWEddeqR6C5G0kxdpCT.jeG', 'user');

INSERT INTO `posts` (`userId`, `text`)
VALUES (1, 'Welcome to the example application. Log in as admin / admin or user / user and try to add, edit and delete posts.'),
       (2, 'This post belongs to the user "user". The admin can edit it too, other users only see it.');
