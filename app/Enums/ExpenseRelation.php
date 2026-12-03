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
            self::Aidat => 'Daire Sakini Gideri',
            self::MalikPayi => 'Kat Maliki Gideri',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Aidat => 'Temizlik, elektrik, su, ısınma vb. kullanım ve işletme giderleri. Dairelerin tüketimlerine göre paylaştırılan giderler de bu kapsamdadır.',
            self::MalikPayi => 'Demirbaş, yenileme vb. kat maliklerinin karşılayacağı giderler.',
            self::Unassigned => '',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
