<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Document extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'documents';
    protected $primaryKey = 'document_id';
    public $incrementing = false;
    protected $keyType = 'string';

    const CREATED_AT = 'created_at';
    const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'employee_id',
        'document_type_id',
        'qualification_id',
        'decision_id',
        'contract_id',
        'document_title',
        'auto_link_number',
        'document_date',
        'is_confidential',
    ];

    protected $casts = [
        'document_date' => 'date',
        'is_confidential' => 'boolean',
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
        return $this->hasOne(DocumentVersion::class, 'document_id', 'document_id')->where('is_current', true);
    }

    public function scopeVisibleTo(\Illuminate\Database\Eloquent\Builder $query, ?AppUser $user): \Illuminate\Database\Eloquent\Builder
    {
        if (!$user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasGlobalUnrestrictedAccess()) {
            return $query;
        }

        return $query->whereHas('employee', fn ($q) => $q->visibleTo($user));
    }
}
