<?php

namespace Tests\Framework\Fixtures;

use Framework\Core\BaseController;
use Framework\Http\AllowedMethods;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

/**
 * A controller with the correctly imported attribute #[AllowedMethods].
 */
class WithImportController extends BaseController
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
