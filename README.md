# About

This framework was created to support the teaching of the subject Development of intranet and intranet applications 
(VAII) at the [Faculty of Management Science and Informatics](https://www.fri.uniza.sk/) of
[University of Žilina](https://www.uniza.sk/). Framework demonstrates how the MVC architecture works.

# Instructions and documentation 

The framework source code is fully commented. The documentation of version 4 is in the [`docs`](docs/README.md) directory
(in Slovak). If you have a project in version 3, read [UPGRADING.md](UPGRADING.md) (in Slovak) first. The
[wiki](https://github.com/thevajko/vaiicko/wiki/00-%C3%9Avodn%C3%A9-inform%C3%A1cie) describes version 3.

# Requirements

- __PHP 8.2__ or newer (tested on 8.3, 8.5 and 8.6) with the __PDO__ (`pdo_mysql`), __mbstring__ and __fileinfo__ extensions

# Getting started

1. Create the environment configuration: copy `.env.example` to `.env` in the project root (`cp .env.example .env`)
   and set `APP_DEBUG=true` in it for development (the template has `false`, so a deployed copy never shows error
   details).
2. Start the Docker services: `cd docker` and `docker compose up -d`.
3. Open [http://localhost/](http://localhost/).
4. Log in as `admin` / `admin` (created by the scripts in `docker/sql` when the database starts for the first time; delete
   the user or change its password before you deploy the application).

The chapter [Prvá aplikácia krok za krokom](docs/31-Prvá-aplikácia-krok-za-krokom.md) (in Slovak) builds a complete CRUD
application (login, owner check, validation, CSRF tokens, flash messages) step by step. A larger example (with image
upload) is in the separate repository [crud-example](https://github.com/thevajko/crud-example).

# Database schema changes (migrations)

The scripts in `docker/sql` create the initial database when the database container starts for the first time. Later
changes of the schema are SQL files in the directory `migrations/` (named with a date prefix, applied in the order of
their names, each only once). Apply the new ones in the project root by:

```
docker compose -f docker/docker-compose.yml exec web php tools/migrate.php
```

`--status` only lists them. See [Zmeny databázovej schémy](docs/32-Zmeny-databázovej-schémy.md).

# Environment configuration (passwords)

Passwords and other secrets are not stored in the source code. They are in the `.env` file in the project root, which
is ignored by git, so it is never committed. The committed file `.env.example` is only a template.

- The database container reads `.env` using `env_file` (see `docker/docker-compose.yml`), the application reads it
  itself (`Framework\Support\Env::load()` in `public/index.php`), so it works also without Docker.
- Variables already set in the environment (e.g. by the web server) take precedence over the file.
- In the application, read the values using `Env::get('KEY', 'default')`, `Env::getBool('KEY')`, or `Env::require('KEY')`
  for required ones.
- `APP_DEBUG=true` shows exception details on the error page (development only), on a public server set `APP_DEBUG=false`.
- The database connection uses `DB_HOST`, `MARIADB_DATABASE`, `MARIADB_USER` and `MARIADB_PASSWORD`.
- Never commit `.env`, and always use different passwords on a public server than the ones in `.env.example`.
- MariaDB creates the database and the user only when it is started for the first time. If you change them in `.env`
  later, recreate the database volume (`docker compose down -v`, this deletes all data).

# Configuration

- `App\Configuration` contains the settings of the application (constants, e.g. `APP_NAME`, `UPLOAD_DIR`) and the
  settings of the framework: the method `framework()` returns a `Framework\Core\Config` object, which is passed to
  the `App` constructor in `public/index.php`. The framework itself does not depend on any class of the application.
- All framework settings have default values (see `Framework\Core\Config`), so only the ones that differ have to be
  set, using named arguments, e.g. `new Config(authClass: DummyAuthenticator::class, showExceptionDetails: $debug)`.
- Passwords are not stored in the configuration, see [Environment configuration](#environment-configuration-passwords).

# CSRF protection

The framework protects the application against the Cross-Site Request Forgery (CSRF) attack. Every request that can
change data (POST, PUT, PATCH, DELETE) must contain a valid CSRF token, otherwise it ends with the error 403.

- Insert the token into every form: `<?= $csrf->field() ?>`
- `fetch()` requests send the token in the `X-CSRF-Token` header, the helper `csrfToken()` from `public/js/script.js`
  reads it from `<meta name="csrf-token">` in the layout:
  `fetch(url, {method: 'POST', headers: {'X-CSRF-Token': csrfToken()}, body: ...})`
- Actions that change data must accept only the POST method: mark them by the attribute `#[AllowedMethods('POST')]` and
  import it (`use Framework\Http\AllowedMethods;`, without it the framework reports an error). GET requests are not
  checked.
- The protection can be disabled by `csrfProtection: false` in `App\Configuration::framework()`, or for some
  actions by overriding `BaseController::requiresCsrfToken()`.

# Tests

The framework is covered by PHPUnit tests in the `tests` directory (configuration `phpunit.xml`). Run them in the project
root with PHPUnit 11 (e.g. the phar from [phpunit.de](https://phpunit.de)): `phpunit`. The database tests
(`tests/Framework/ModelDatabaseTest.php`) use the database from `.env` and only a temporary table; without a database they
are skipped. GitHub Actions (`.github/workflows/tests.yml`) run the tests with MariaDB on PHP 8.3, 8.5 and 8.6 on every push.

The tools are run in the web container, e.g. `docker compose -f docker/docker-compose.yml exec web php tools/routes.php`
(or `php tools/routes.php` with a local PHP).

`php tools/routes.php` lists all actions of the application (the URLs that anybody can call) with the allowed HTTP
methods, warns about actions that change data and accept GET, and reports `#[AllowedMethods]` attributes without the
`use` line as errors (exit code 1).

`php tools/check-views.php` finds values printed in the views without `e()` (protection against XSS). It is also run by
GitHub Actions. It is a helper lint, not a proof that the views are safe (it does not know the context of the output, see
the chapter about security in `docs`).

# Docker configuration

The Framework has a basic configuration for running and debugging web applications in the `<root>/docker` directory. 
All necessary services are set in `docker-compose.yml` file. After starting them, it creates the following services:

- web server (Apache) with the __PHP 8.5__
- MariaDB database server with a created _database_ named according `MARIADB_DATABASE` environment variable
- Adminer application for MariaDB administration

## Other notes:

- __WWW document root__ is set to the `public` in the project directory.
- The website is available at [http://localhost/](http://localhost/).
- The server includes an extension for PHP code debugging [__Xdebug 3__](https://xdebug.org/), uses the  
  port __9003__ and works in "auto-start" mode.
- PHP contains the __PDO__ extension.
- The database server is available locally on the port __3306__. The login details are in the `.env` file in the project root.
- Adminer is available at [http://localhost:8080/](http://localhost:8080/)

