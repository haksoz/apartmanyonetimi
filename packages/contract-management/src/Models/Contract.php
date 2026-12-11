<?php

namespace Kapital\ContractManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contract extends Model
{
    protected $guarded = ['id', 'document_key', 'revision'];

    protected function casts(): array
    {
        return ['revision' => 'integer'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ContractVersion::class);
    }
}
