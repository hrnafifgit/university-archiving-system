<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    /**
     * استرجاع المستخدم النشط المخزّن على الطلب مع علاقاته المحمّلة مسبقاً.
     */
    protected function currentUser(): ?AppUser
    {
        $authUser = Auth::user();
        if ($authUser instanceof AppUser) {
            return $authUser;
        }

        return AppUser::current();
    }
}
