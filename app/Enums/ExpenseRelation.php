<?php

namespace App\Enums;

enum ExpenseRelation: string
{
    case Unassigned = 'unassigned';
    case Aidat = 'aidat';
    case MalikPayi = 'malik_payi';

    public function label(): string
    {
        return match ($this) {
            self::Unassigned => 'Henüz Belirlenmedi',
            self::Aidat => 'Aidat ve Kullanım Gideri',
            self::MalikPayi => 'Kat Maliki Gideri',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Aidat => 'Daire sakinlerinin karşılayacağı temizlik, elektrik, su ve ısınma gibi kullanım ve işletme giderleri.',
            self::MalikPayi => 'Demirbaş ve bina yatırımları gibi kat maliklerinin karşılayacağı giderler.',
            self::Unassigned => '',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
