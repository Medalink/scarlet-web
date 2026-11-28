<?php

namespace App\Http\Controllers\Web;

use App\Actions\Admin\ListAddonErrors;
use App\Http\Controllers\Controller;
use App\View\Pages\Admin\ErrorsPage;
use Illuminate\Contracts\View\View;

/** GET /admin/errors, the errors Scarlet's own code hit. AdminOnly lets only an admin account reach it. */
class AdminErrorsController extends Controller
{
    public function __invoke(ListAddonErrors $errors): View
    {
        return view('admin.errors', ['d' => ErrorsPage::data($errors->handle())]);
    }
}
