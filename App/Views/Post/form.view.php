<?php

/** @var \App\Models\Post $post */
/** @var string[] $errors */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
?>

<h1><?= $post->getId() === null ? 'New post' : 'Edit the post' ?></h1>

<?php if ($errors !== []) : ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $error) : ?>
                <li><?= e($error) ?></li>
            <?php endforeach ?>
        </ul>
    </div>
<?php endif ?>

<!-- enctype="multipart/form-data" is required for the file upload -->
<form method="post" action="<?= $link->url('post.save') ?>" enctype="multipart/form-data">
    <?= $csrf->field() ?>
    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">

    <div class="mb-3">
        <label for="text" class="form-label">Text</label>
        <!-- The entered value is shown again after a validation error (escaped by e()) -->
        <textarea id="text" name="text" class="form-control" rows="5" maxlength="1000"
                  required><?= e($post->getText()) ?></textarea>
    </div>

    <div class="mb-3">
        <label for="image" class="form-label">Image (JPG, PNG, GIF or WEBP, at most 2 MB)</label>
        <input type="file" id="image" name="image" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp">
        <?php if ($post->getImage() !== null) : ?>
            <div class="form-text">The post has an image, a new one replaces it.</div>
        <?php endif ?>
    </div>

    <button type="submit" class="btn btn-primary">Save</button>
    <a class="btn btn-link" href="<?= $link->url('post.index') ?>">Back</a>
</form>
