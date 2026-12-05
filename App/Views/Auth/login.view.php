<?php

/** @var string|null $message */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
/** @var \Framework\Support\View $view */

$view->setLayout('auth');
$view->setTitle('Prihlásenie');
?>

<div class="container">
    <div class="row">
        <div class="col-sm-9 col-md-7 col-lg-5 mx-auto">
            <div class="card card-signin my-5">
                <div class="card-body">
                    <h5 class="card-title text-center">Prihlásenie</h5>
                    <?php if ($message !== null) : ?>
                        <div class="text-center text-danger mb-3"><?= e($message) ?></div>
                    <?php endif ?>
                    <form class="form-signin" method="post" action="<?= $link->url('auth.login') ?>">
                        <?= $csrf->field() ?>
                        <div class="form-label-group mb-3">
                            <label for="username" class="form-label">Prihlasovacie meno</label>
                            <input name="username" type="text" id="username" class="form-control" required autofocus>
                        </div>
                        <div class="form-label-group mb-3">
                            <label for="password" class="form-label">Heslo</label>
                            <input name="password" type="password" id="password" class="form-control" required>
                        </div>
                        <div class="text-center">
                            <button class="btn btn-primary" type="submit">Prihlásiť sa</button>
                        </div>
                    </form>
                    <div class="text-center mt-3">
                        <a href="<?= $link->url('home.index') ?>">Späť na úvodnú stránku</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
