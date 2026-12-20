<?php

namespace App\Models;

use App\Models\Concerns\UsesActiveOnlyScope;
use App\Services\DocumentStorageService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class DocumentVersion extends Model
{
    use HasFactory, HasUuids, UsesActiveOnlyScope;

    protected $table = 'document_versions';

    protected $primaryKey = 'document_version_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'document_id',
        'version_number',
        'storage_key',
        'original_file_name',
        'checksum_sha256',
        'uploaded_at',
    ];

    protected $casts = [
        'uploaded_at' => 'datetime',
    ];

    public function getVersionIdAttribute(): string
    {
        return (string) $this->document_version_id;
    }

    public function getMimeTypeAttribute(): string
    {
        $ext = strtolower(pathinfo((string) $this->original_file_name, PATHINFO_EXTENSION));

        return match ($ext) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'application/octet-stream',
        };
    }

    public function getIsCurrentAttribute(): bool
    {
        if (! $this->document_id) {
            return true;
        }

        $maxVersion = (int) static::where('document_id', $this->document_id)->max('version_number');

        return (int) $this->version_number >= $maxVersion;
    }

    public function getFileSizeBytesAttribute(): int
    {
        try {
            $disk = DocumentStorageService::diskName();
            if (Storage::disk($disk)->exists((string) $this->storage_key)) {
                return (int) Storage::disk($disk)->size((string) $this->storage_key);
            }
        } catch (\Throwable) {
            // fallback
        }

        return 0;
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id', 'document_id');
    }
}
