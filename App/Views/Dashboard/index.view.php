<?php

/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Auth\AppUser $user */
/** @var \Framework\Support\View $view */

$view->setTitle('Nástenka');
?>

<div class="container-fluid">
    <div class="row">
        <div class="col">
            <div>
                Vitajte, <strong><?= e($user->getName()) ?></strong>!<br><br>
                Táto časť aplikácie je prístupná len po prihlásení.
            </div>
        </div>
    </div>
</div>
