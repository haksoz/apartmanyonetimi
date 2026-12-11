<?php

namespace Kapital\ContractManagement\Models;

use App\Models\LegalDocumentVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class ContractVersion extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new RuntimeException('Yayınlanmış sözleşme sürümü değiştirilemez.'));
        static::deleting(fn () => throw new RuntimeException('Yayınlanmış sözleşme sürümü silinemez.'));
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocumentVersion::class, 'legal_document_version_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
