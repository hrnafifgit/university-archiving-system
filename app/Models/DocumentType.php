<?php

namespace App\Models;

use App\Models\Concerns\InvalidatesReferenceCache;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DocumentType extends Model
{
    use HasUuids, InvalidatesReferenceCache;

    protected $table = 'document_types';

    protected $primaryKey = 'document_type_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['type_name_ar', 'applies_to', 'is_required_by_default'];

    protected $casts = [
        'is_required_by_default' => 'boolean',
    ];
}
