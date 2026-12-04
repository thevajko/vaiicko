<?php

namespace App\Controllers;

use Framework\Core\BaseController;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

/**
 * Class DashboardController
 *
 * The page of a logged-in user (dashboard), the user comes here after logging in.
 *
 * The controller does not override authorize(): the default one in BaseController allows the actions only to logged-in
 * users. It is accessible to EVERY logged-in user, so it is not an administration. Logging in is not a permission:
 * a part of the application only for admins must check the role in authorize(), e.g.
 * return $this->user->isLoggedIn() && $this->user->isAdmin();
 *
 * @package App\Controllers
 */
class DashboardController extends BaseController
{
    /**
     * Displays the dashboard of the logged-in user.
     *
     * @return Response Returns a response object containing the rendered HTML.
     */
    public function index(Request $request): Response
    {
        return $this->html();
    }
}
