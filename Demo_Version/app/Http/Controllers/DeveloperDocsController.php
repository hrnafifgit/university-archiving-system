<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\OpenApiController;

/**
 * مستعرض توثيق API v1 التفاعلي المحلي داخل النظام (Stage 8).
 */
class DeveloperDocsController extends Controller
{
    public function __invoke()
    {
        $spec = OpenApiController::buildSpec();

        return view('developer.api_docs', [
            'spec' => $spec,
        ]);
    }
}
