<?php

/** @var \App\Models\Post[] $posts */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Auth\AppUser $user */
/** @var \Framework\Http\Csrf $csrf */
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1>Posts</h1>
    <?php if ($user->isLoggedIn()) : ?>
        <a class="btn btn-primary" href="<?= $link->url('post.add') ?>">Add a post</a>
    <?php endif ?>
</div>

<?php if ($posts === []) : ?>
    <p>There are no posts yet.</p>
<?php endif ?>

<?php foreach ($posts as $post) : ?>
    <div class="card mb-3">
        <div class="card-body">
            <p class="card-subtitle text-muted mb-2">
                <?= e($post->getAuthor()?->getLogin()) ?>, <?= e($post->getCreatedAt()) ?>
            </p>
            <!-- Every value from the database is escaped by e(), nl2br() turns new lines into <br> after escaping -->
            <p class="card-text"><?= nl2br(e($post->getText())) ?></p>
            <?php if ($post->getImage() !== null) : ?>
                <img class="img-fluid mb-2 post-image" alt="Image of the post"
                     src="<?= e($link->asset('uploads/' . $post->getImage())) ?>">
            <?php endif ?>

            <?php if ($user->isLoggedIn() && ($post->getUserId() === $user->getId() || $user->isAdmin())) : ?>
                <div class="d-flex gap-2">
                    <a class="btn btn-sm btn-outline-primary" href="<?= $link->url('post.edit', ['id' => $post->getId()]) ?>">Edit</a>
                    <!-- Deleting changes data: a POST form with the CSRF token, never a link -->
                    <form method="post" action="<?= $link->url('post.delete') ?>" data-confirm="Delete this post?">
                        <?= $csrf->field() ?>
                        <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                </div>
            <?php endif ?>
        </div>
    </div>
<?php endforeach ?>
