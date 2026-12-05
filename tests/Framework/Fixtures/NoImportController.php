<?php

namespace Tests\Framework\Fixtures;

use Framework\Core\BaseController;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

/**
 * A controller with the attribute #[AllowedMethods] WITHOUT "use Framework\Http\AllowedMethods;" (a typical mistake):
 * the attribute means the class Tests\Framework\Fixtures\AllowedMethods, which does not exist.
 */
class NoImportController extends BaseController
{
    public function index(Request $request): Response
    {
        return $this->json([]);
    }

    #[AllowedMethods('POST')]
    public function delete(Request $request): Response
    {
        return $this->json([]);
    }
}
