<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Pendaftaran mandiri publik dinonaktifkan.
     */
    public function create(): View
    {
        abort(404);
    }

    /**
     * Pendaftaran mandiri publik dinonaktifkan.
     */
    public function store(Request $request): RedirectResponse
    {
        abort(404);
    }
}
