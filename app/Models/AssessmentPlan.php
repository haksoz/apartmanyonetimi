<?php

namespace App\Models;

use App\Enums\DueType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentPlan extends Model
{
    public const GENERATION_ON_SCHEDULE = 'on_schedule';

    public const GENERATION_CREATE_ALL_NOW = 'create_all_now';

    public static function debtTypes(): array
    {
        return [DueType::Aidat, DueType::MalikPayi];
    }

    protected $fillable = [
        'apartment_id',
        'name',
        'description',
        'total_amount',
        'distribution_type',
        'due_type',
        'category_id',
        'installment_count',
        'generation_mode',
        'generate_day',
        'is_active',
        'skipped_periods',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'installment_count' => 'integer',
        'generate_day' => 'integer',
        'is_active' => 'boolean',
        'skipped_periods' => 'array',
        'due_type' => DueType::class,
    ];

    protected static function booted(): void
    {
        static::saving(function (AssessmentPlan $plan) {
            if ($plan->due_type && ! in_array($plan->due_type, self::debtTypes(), true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['due_type' => 'Taksitli Borç Planı yalnızca Aidat ve Kullanım Borcu veya Kat Maliki Borcu oluşturabilir.']);
            }
            if ($plan->exists && $plan->isDirty('due_type')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['due_type' => 'Kaydedilmiş planın borç türü değiştirilemez.']);
            }
            $plan->due_type ??= DueType::MalikPayi;
        });
    }

    public static function debtTypeLabel(DueType $type): string
    {
        return $type->label();
    }

    public function apartment(): BelongsTo
    {
        return $this->belongsTo(Apartment::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function installments(): HasMany
    {
        return $this->hasMany(AssessmentInstallment::class)->orderBy('sequence');
    }

    public function unitShares(): HasMany
    {
        return $this->hasMany(AssessmentUnitShare::class);
    }

    public function installmentLines(): HasMany
    {
        return $this->hasMany(AssessmentInstallmentLine::class);
    }

    public function createsOnSchedule(): bool
    {
        return $this->generation_mode === self::GENERATION_ON_SCHEDULE;
    }

    public function hasPendingInstallments(): bool
    {
        if ($this->relationLoaded('installments')) {
            return $this->installments->contains('status', AssessmentInstallment::STATUS_PENDING);
        }

        return $this->installments()->where('status', AssessmentInstallment::STATUS_PENDING)->exists();
    }

    public function canReviseDistribution(): bool
    {
        $this->loadMissing('installments.lines');

        return $this->installments->isNotEmpty() && $this->installments->every(fn (AssessmentInstallment $installment) =>
            $installment->status === AssessmentInstallment::STATUS_PENDING
            && $installment->generated_at === null && $installment->due_batch_id === null
            && $installment->lines->every(fn (AssessmentInstallmentLine $line) => $line->due_id === null));
    }

    public function scheduleSettings(): array
    {
        $first = $this->installments->first()?->due_date;
        $second = $this->installments->get(1)?->due_date;

        return [
            'total_amount' => (float) $this->total_amount,
            'distribution_type' => $this->distribution_type,
            'installment_count' => $this->installment_count,
            'start_period' => $first?->format('Y-m'),
            'due_day' => $first?->day,
            'due_interval_months' => $first && $second ? (int) $first->copy()->startOfMonth()->diffInMonths($second->copy()->startOfMonth()) : 1,
            'generation_mode' => $this->generation_mode,
        ];
    }

    public function installmentDescription(int $sequence): string
    {
        return $this->name.' '.$sequence.'/'.$this->installment_count;
    }
}
