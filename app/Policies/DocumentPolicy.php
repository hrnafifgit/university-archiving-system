<?php

namespace App\Policies;

use App\Models\AppUser;
use App\Models\Document;
use App\Services\Authorization\UnifiedAuthorizationService;

class DocumentPolicy
{
    public function __construct(private readonly UnifiedAuthorizationService $authorization) {}

    public function view(AppUser $user, Document $document): bool
    {
        if (
            $user->canViewOwnProfile()
            && $user->ownsEmployeeRecord((string) $document->employee_id)
            && ($document->is_active || $user->isSuperAdmin())
        ) {
            return true;
        }

        return $this->authorization->allows($user, 'archive.view', $document);
    }

    public function download(AppUser $user, Document $document): bool
    {
        return $this->view($user, $document);
    }

    public function update(AppUser $user, Document $document): bool
    {
        return $this->authorization->allows($user, 'archive.update', $document);
    }

    public function createVersion(AppUser $user, Document $document): bool
    {
        return $this->authorization->allows($user, 'archive.create', $document);
    }

    public function delete(AppUser $user, Document $document): bool
    {
        return $this->authorization->allows($user, 'archive.delete', $document);
    }
}
