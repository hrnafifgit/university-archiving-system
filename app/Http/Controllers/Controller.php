<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Employee;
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

    protected function authorizeSystemOwner(): AppUser
    {
        $user = $this->currentUser();
        if (! $user || ! $user->isSystemOwner()) {
            abort(403, 'هذه العملية محصورة بمسؤول النظام الحساس المعتمد.');
        }

        return $user;
    }

    /**
     * التحقق من وجود الكادر ووقوعه ضمن النطاق التنظيمي والقطاعي للمستخدم الحالي.
     */
    protected function findVisibleEmployeeOrFail(
        string $id,
        string $forbiddenMessage = 'عذراً، لا تملك صلاحية الاطلاع على ملف هذا الكادر خارج نطاق وحدتك التنظيمية.'
    ): Employee {
        if (! Employee::where('employee_id', $id)->exists()) {
            abort(404, 'ملف الكادر غير موجود.');
        }

        $employee = Employee::visibleTo($this->currentUser())->where('employee_id', $id)->first();
        if (! $employee) {
            abort(403, $forbiddenMessage);
        }

        return $employee;
    }
}
