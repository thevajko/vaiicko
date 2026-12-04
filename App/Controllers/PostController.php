<?php

namespace App\Controllers;

use App\Configuration;
use App\Models\Post;
use Framework\Core\BaseController;
use Framework\Http\AllowedMethods;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Responses\Response;
use Framework\Http\UploadedFile;

/**
 * Class PostController
 *
 * Example of a complete CRUD (create, read, update, delete) for posts. It shows the recommended way of working with
 * the framework; use it as a template for your own controllers:
 *
 * - authorize(): the list is public, the other actions only for logged-in users,
 * - the owner check: a post can be edited and deleted only by its author or by an admin,
 * - actions that change data accept only POST (#[AllowedMethods('POST')]), forms contain the CSRF token,
 * - validation: on errors the form is shown again with the entered values,
 * - POST -> redirect -> GET with a flash message after a successful change,
 * - file upload with UploadedFile::validate() and storeSafely(),
 * - setFromRequest() sets only the properties allowed by Post::$fillable, the owner is set from the logged-in user.
 *
 * @package App\Controllers
 */
class PostController extends BaseController
{
    /**
     * Maximum size of an uploaded image (2 MB).
     */
    private const MAX_IMAGE_SIZE = 2 * 1024 * 1024;

    /**
     * Everybody can see the list of posts, the other actions require the login (the owner is checked in the actions).
     */
    public function authorize(Request $request, string $action): bool
    {
        return $action === 'index' || $this->user->isLoggedIn();
    }

    /**
     * The list of posts, the newest first.
     */
    public function index(Request $request): Response
    {
        return $this->html(['posts' => Post::getAll(orderBy: '`createdAt` DESC, `id` DESC')]);
    }

    /**
     * The form for a new post.
     */
    public function add(Request $request): Response
    {
        return $this->html(['post' => new Post(), 'errors' => []], 'form');
    }

    /**
     * The form for editing an existing post.
     */
    public function edit(Request $request): Response
    {
        $post = $this->getPostOr404((int)$request->get('id'));
        $this->requireOwner($post);
        return $this->html(['post' => $post, 'errors' => []], 'form');
    }

    /**
     * Saves a new or an edited post (the form of add and edit).
     */
    #[AllowedMethods('POST')]
    public function save(Request $request): Response
    {
        // A new post, or an existing one (hidden field id)? The owner of an existing post is checked.
        $id = (int)$request->post('id');
        if ($id > 0) {
            $post = $this->getPostOr404($id);
            $this->requireOwner($post);
        } else {
            $post = new Post();
            $post->setUserId($this->user->getId()); // the owner is the logged-in user, never a value from the form
        }

        $post->setFromRequest($request); // only the properties from Post::$fillable (text)
        $post->setText(trim((string)$post->getText()));

        $errors = $this->validate($post);
        $image = $request->file('image');
        $hasImage = $image instanceof UploadedFile && $image->getError() !== UPLOAD_ERR_NO_FILE;
        if ($hasImage && ($error = $image->validate(maxSize: self::MAX_IMAGE_SIZE)) !== null) {
            $errors[] = 'The image cannot be uploaded: ' . $error;
        }

        if ($hasImage && $errors === []) {
            try {
                $oldImage = $post->getImage();
                // A random file name with the extension by the real file type (never the name from the user)
                $post->setImage($image->storeSafely(Configuration::UPLOAD_DIR, maxSize: self::MAX_IMAGE_SIZE));
                $this->deleteImage($oldImage);
            } catch (\RuntimeException $e) {
                // Typically the web server cannot write to public/uploads (in Docker: chmod 777 public/uploads)
                $errors[] = 'The image cannot be saved: ' . $e->getMessage();
            }
        }

        if ($errors !== []) {
            // Show the form again with the entered values and the errors (no redirect, the values would be lost)
            return $this->html(['post' => $post, 'errors' => $errors], 'form');
        }

        $post->save();
        $this->flash('success', $id > 0 ? 'The post was saved.' : 'The post was added.');
        return $this->redirect($this->url('post.index'));
    }

    /**
     * Deletes a post (a form with the POST method, never a link).
     */
    #[AllowedMethods('POST')]
    public function delete(Request $request): Response
    {
        $post = $this->getPostOr404((int)$request->post('id'));
        $this->requireOwner($post);

        $post->delete();
        $this->deleteImage($post->getImage());
        $this->flash('success', 'The post was deleted.');
        // Back to the page with the delete button (only a page of this application), otherwise to the list
        return $this->redirectBack($this->url('post.index'));
    }

    /**
     * Loads the post, or ends with the error 404 if it does not exist.
     */
    private function getPostOr404(int $id): Post
    {
        $post = Post::getOne($id);
        if ($post === null) {
            throw new HttpException(404, 'The post does not exist.');
        }
        return $post;
    }

    /**
     * Only the author of the post or an admin can change it. Without this check, any logged-in user could edit
     * or delete any post just by changing the id in the request.
     */
    private function requireOwner(Post $post): void
    {
        if ($post->getUserId() !== $this->user->getId() && !$this->user->isAdmin()) {
            throw new HttpException(403, 'Only the author can change this post.');
        }
    }

    /**
     * Validates the post, returns a list of error messages (empty if the post is valid).
     *
     * @return string[]
     */
    private function validate(Post $post): array
    {
        $errors = [];
        $length = mb_strlen((string)$post->getText());
        if ($length === 0) {
            $errors[] = 'The text of the post must not be empty.';
        } elseif ($length > 1000) {
            $errors[] = "The text of the post can have at most 1000 characters ($length given).";
        }
        return $errors;
    }

    /**
     * Deletes the image file of a post (if there is one).
     */
    private function deleteImage(?string $image): void
    {
        if ($image !== null && is_file(Configuration::UPLOAD_DIR . $image)) {
            unlink(Configuration::UPLOAD_DIR . $image);
        }
    }
}
