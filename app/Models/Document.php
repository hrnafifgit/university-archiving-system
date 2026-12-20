<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Document extends Model
{
    use HasFactory, HasUuids, UsesActiveOnlyScope;

    protected $table = 'documents';

    protected $primaryKey = 'document_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'document_type_id',
        'qualification_id',
        'decision_id',
        'contract_id',
        'document_title',
        'document_date',
        'is_confidential',
        'is_active',
    ];

    protected $casts = [
        'document_date' => 'date',
        'is_confidential' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id', 'document_type_id');
    }

    public function qualification(): BelongsTo
    {
        return $this->belongsTo(EmployeeQualification::class, 'qualification_id', 'qualification_id');
    }

    public function decision(): BelongsTo
    {
        return $this->belongsTo(EmployeeDecision::class, 'decision_id', 'decision_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ContractorContract::class, 'contract_id', 'contract_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class, 'document_id', 'document_id')->orderBy('version_number', 'desc');
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class, 'document_id', 'document_id')
            ->orderByDesc('version_number');
    }

    public function scopeVisibleTo(Builder $query, ?AppUser $user): Builder
    {
        if (! $user || ! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query->respectingConfidentiality($user);
        }

        $query->where('documents.is_active', true);

        if ($user->hasGlobalUnrestrictedAccess()) {
            return $query
                ->whereHas('employee', fn (Builder $employeeQuery) => $employeeQuery->where('employees.is_active', true))
                ->respectingConfidentiality($user);
        }

        return $query
            ->whereHas('employee', fn (Builder $employeeQuery) => $employeeQuery->visibleTo($user))
            ->respectingConfidentiality($user);
    }

    /**
     * حجب الوثائق السرية عن غير المخوّلين (متاح فقط لمدير النظام أو صاحب الوثيقة نفسه).
     */
    public function scopeRespectingConfidentiality(Builder $query, ?AppUser $user): Builder
    {
        if ($user && $user->canViewConfidentialDocuments()) {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($user): void {
            $sub->where('documents.is_confidential', false);
            if ($user?->employee_id) {
                $sub->orWhere('documents.employee_id', $user->employee_id);
            }
        });
    }

    /**
     * Build the standardized payload consumed by the document viewer modal.
     */
    public function toViewerPayload(
        ?DocumentVersion $version = null,
        ?string $typeName = null,
        ?string $autoLinkNumber = null
    ): ?array {
        $ver = $version ?? $this->currentVersion;
        if (! $ver) {
            return null;
        }

        return [
            'title' => $this->document_title,
            'typeName' => $typeName ?? $this->documentType?->type_name_ar ?? 'وثيقة',
            'autoLinkNumber' => $autoLinkNumber,
            'versionId' => $ver->document_version_id,
            'versionNumber' => (int) $ver->version_number,
            'mimeType' => $ver->mime_type,
            'fileName' => $ver->original_file_name,
            'fileSizeBytes' => $ver->file_size_bytes,
            'sha256' => $ver->checksum_sha256,
            'previewUrl' => route('archive.preview', $ver->document_version_id, false),
            'downloadUrl' => route('archive.download', $ver->document_version_id, false),
            'versionsUrl' => route('archive.viewer_meta', $this->document_id, false),
        ];
    }
}
