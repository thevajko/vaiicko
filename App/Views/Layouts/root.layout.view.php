<?php

/** @var string $contentHTML */
/** @var \Framework\Auth\AppUser $user */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
/** @var \Framework\Http\Flash $flash */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title><?= App\Configuration::APP_NAME ?></title>
    <!-- CSRF token for fetch() requests, see csrfToken() in js/script.js -->
    <?= $csrf->meta() ?>
    <!-- Favicons -->
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $link->asset('favicons/apple-touch-icon.png') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= $link->asset('favicons/favicon-32x32.png') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= $link->asset('favicons/favicon-16x16.png') ?>">
    <link rel="manifest" href="<?= $link->asset('favicons/site.webmanifest') ?>">
    <link rel="shortcut icon" href="<?= $link->asset('favicons/favicon.ico') ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
            integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
            crossorigin="anonymous"></script>
    <link rel="stylesheet" href="<?= $link->asset('css/styl.css') ?>">
    <script src="<?= $link->asset('js/script.js') ?>"></script>
</head>
<body>
<nav class="navbar navbar-expand-sm bg-light">
    <div class="container-fluid">
        <a class="navbar-brand" href="<?= $link->url('home.index') ?>">
            <img src="<?= $link->asset('images/vaiicko_logo.png') ?>" title="<?= App\Configuration::APP_NAME ?>" alt="Framework Logo">
        </a>
        <ul class="navbar-nav me-auto">
            <li class="nav-item">
                <a class="nav-link" href="<?= $link->url('post.index') ?>">Posts</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="<?= $link->url('home.contact') ?>">Contact</a>
            </li>
        </ul>
        <?php if ($user->isLoggedIn()) { ?>
            <span class="navbar-text">Logged in user: <b><?= e($user->getName()) ?></b></span>
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <!-- Logout changes the state, so it is a POST form with the CSRF token, not a link -->
                    <form method="post" action="<?= $link->url('auth.logout') ?>">
                        <?= $csrf->field() ?>
                        <button type="submit" class="btn btn-link nav-link">Log out</button>
                    </form>
                </li>
            </ul>
        <?php } else { ?>
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link" href="<?= App\Configuration::LOGIN_URL ?>">Log in</a>
                </li>
            </ul>
        <?php } ?>
    </div>
</nav>
<div class="container-fluid mt-3">
    <!-- One-time messages from the previous action, e.g. $this->flash('success', 'Saved.') before a redirect -->
    <?php foreach ($flash->pull() as [$type, $message]) : ?>
        <div class="alert alert-<?= e($type) ?>" role="alert"><?= e($message) ?></div>
    <?php endforeach ?>
    <div class="web-content">
        <?= $contentHTML ?>
    </div>
</div>
</body>
</html>
