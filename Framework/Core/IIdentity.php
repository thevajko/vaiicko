<?php

namespace Framework\Core;

/**
 * Interface IIdentity
 *
 * Represents the logged-in user. Only the identifier (getId()) is stored in the session, the identity is loaded again
 * in every request (see SessionAuthenticator::loadIdentity()), so changes (e.g. of the role) apply immediately.
 * Other methods can be added as needed to extend the identity functionality, e.g. a User model implementing this
 * interface.
 *
 * @package Framework\Core
 */
interface IIdentity
{
    /**
     * Returns the unique identifier of the user (e.g. the primary key of the User model), stored in the session.
     *
     * @return mixed The identifier (int or string).
     */
    public function getId(): mixed;

    /**
     * Returns the name of the user shown in the application.
     *
     * @return string The name of the user.
     */
    public function getName(): string;
}

