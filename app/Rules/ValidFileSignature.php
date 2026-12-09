<?php

namespace App\Rules;

use App\Services\FileSignatureValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class ValidFileSignature implements ValidationRule
{
    /**
     * @param  list<string>  $allowedExtensions
     */
    public function __construct(
        private readonly array $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png']
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $result = FileSignatureValidator::validate($value, null, $this->allowedExtensions);
        if (! $result['valid']) {
            $fail($result['reason'] ?? 'محتوى الملف المرفوع لا يطابق بصمته الثنائية الرسمية.');
        }
    }
}
