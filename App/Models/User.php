<?php

namespace App\Models;

use Framework\Core\IIdentity;
use Framework\Core\Model;

/**
 * Class User
 *
 * A user of the application (table `users`). It implements IIdentity, so it can be the identity of the logged-in user
 * (see App\Auth\DbAuthenticator). In controllers and views, it is available as $this->user / $user, e.g.
 * $user->getId() or $user->getRole().
 *
 * The password hash is never sent to the client: properties named like "password" are left out of JSON by default.
 *
 * @package App\Models
 */
class User extends Model implements IIdentity
{
    protected ?int $id = null;
    protected ?string $login = null;
    protected ?string $password = null; // password hash from password_hash(), never the password itself
    protected ?string $role = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLogin(): ?string
    {
        return $this->login;
    }

    public function setLogin(string $login): void
    {
        $this->login = $login;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $passwordHash): void
    {
        $this->password = $passwordHash;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function setRole(string $role): void
    {
        $this->role = $role;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * The name shown in the application (required by IIdentity).
     */
    public function getName(): string
    {
        return (string)$this->login;
    }
}
