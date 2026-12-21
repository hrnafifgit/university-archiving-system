<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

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
            abort(403, 'هذه العملية محصورة بمدير النظام الأعلى المعتمد.');
        }

        return $user;
    }

    protected function authorizePolicy(
        ?AppUser $user,
        string $ability,
        mixed $arguments,
        string $message = 'غير مصرح لك بتنفيذ هذه العملية.'
    ): void {
        abort_unless($user && Gate::forUser($user)->allows($ability, $arguments), 403, $message);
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

    /**
     * قراءة بايتات الوثيقة المرفوعة والتحقق من نوع MIME الفعلي قبل إرسالها إلى خدمة OCR.
     *
     * @return array{ok: true, bytes: string, mime: string}|array{ok: false, response: JsonResponse}
     */
    protected function extractOcrDocumentBytes(?UploadedFile $file): array
    {
        if (! $file || ! $file->isValid()) {
            return ['ok' => false, 'response' => response()->json(['ok' => false, 'error' => 'تعذر قراءة الملف المرفوع.'], 422)];
        }

        $rawBytes = @file_get_contents($file->getRealPath());
        if ($rawBytes === false || $rawBytes === '') {
            return ['ok' => false, 'response' => response()->json(['ok' => false, 'error' => 'الملف المرفوع فارغ أو غير صالح.'], 422)];
        }

        $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($rawBytes) ?: '';
        $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/bmp', 'image/tiff'];
        if (! in_array($detectedMime, $allowedMimes, true)) {
            return ['ok' => false, 'response' => response()->json([
                'ok' => false,
                'error' => 'صيغة الملف غير مدعومة؛ يرجى رفع صورة صالحة أو ملف PDF.',
            ], 422)];
        }

        return ['ok' => true, 'bytes' => $rawBytes, 'mime' => $detectedMime];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function respondLiveSuccess(Request $request, string $message, array $payload = [], ?string $redirectUrl = null): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            $body = array_merge(['ok' => true, 'message' => $message], $payload);
            if ($redirectUrl !== null) {
                $body['redirect_url'] = $redirectUrl;
            }

            return response()->json($body);
        }

        return ($redirectUrl !== null ? redirect()->to($redirectUrl) : back())->with('success', $message);
    }

    /**
     * @param  array<string, string|list<string>>|null  $errors
     * @param  list<string>  $exceptInput
     */
    protected function respondLiveError(
        Request $request,
        string $message,
        ?array $errors = null,
        int $status = 422,
        ?string $redirectUrl = null,
        array $exceptInput = ['password']
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson()) {
            return response()->json(array_filter([
                'ok' => false,
                'message' => $message,
                'errors' => $errors,
            ], static fn ($v) => $v !== null), $status);
        }

        $redirect = ($redirectUrl ? redirect()->to($redirectUrl) : back())->withInput($request->except($exceptInput));

        return $errors !== null
            ? $redirect->withErrors($errors)
            : $redirect->with('error', $message);
    }
}
