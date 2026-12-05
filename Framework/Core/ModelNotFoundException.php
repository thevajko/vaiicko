<?php

namespace Framework\Core;

/**
 * Class ModelNotFoundException
 *
 * Thrown when a record that should exist is not in the database: Model::getOneOrFail() with an unknown ID, or
 * Model::delete() of a record that has been deleted meanwhile.
 *
 * The model does not know anything about HTTP, so it throws this exception, and the framework turns it into the error
 * 404 Not Found if the action does not catch it.
 *
 * @package Framework\Core
 */
class ModelNotFoundException extends \RuntimeException
{
}
