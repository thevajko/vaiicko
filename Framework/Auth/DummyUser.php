<?php

namespace Framework\Auth;

use Framework\Core\IIdentity;

/**
 * Class DummyUser
 *
 * A simple implementation of IIdentity for testing purposes.
 *
 * @package Framework\Auth
 */
class DummyUser implements IIdentity
{
    private string $id;
    private string $name;

    /**
     * DummyUser constructor.
     *
     * @param string $id The identifier of the user (the login).
     * @param string $name The name of the user.
     */
    public function __construct(string $id, string $name)
    {
        $this->id = $id;
        $this->name = $name;
    }

    /**
     * Retrieves the identifier of the user (the login).
     *
     * @return string The identifier of the user.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Retrieves the name of the user.
     *
     * @return string The name of the user.
     */
    public function getName(): string
    {
        return $this->name;
    }
}