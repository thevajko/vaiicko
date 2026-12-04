<?php

namespace App\Models;

use Framework\Core\Model;

/**
 * Class Post
 *
 * A post of the example application (table `posts`). See App\Controllers\PostController.
 *
 * @package App\Models
 */
class Post extends Model
{
    /**
     * Properties that can be set from a form by setFromRequest() (protection against mass assignment). The owner
     * (userId) and the image are never taken from the form: the controller sets them itself.
     */
    protected static ?array $fillable = ['text'];

    protected ?int $id = null;
    protected ?int $userId = null;
    protected ?string $text = null;
    protected ?string $image = null;
    protected ?string $createdAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function setUserId(int $userId): void
    {
        $this->userId = $userId;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function setText(string $text): void
    {
        $this->text = $text;
    }

    /**
     * Returns the file name of the image in public/uploads, or null if the post has no image.
     */
    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): void
    {
        $this->image = $image;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    /**
     * Returns the author of the post. The authors of all posts loaded by one getAll() are loaded by a single query.
     */
    public function getAuthor(): ?User
    {
        return $this->getOneRelated(User::class);
    }
}
