<?php

namespace App\Support;

final class TurkishMoneyWords
{
    public static function fromDecimal(string $amount): string
    {
        [$lira, $kurus] = explode('.', $amount);

        return self::integer((int) $lira).' Türk lirası'.((int) $kurus > 0 ? ' '.self::integer((int) $kurus).' kuruş' : '');
    }

    private static function integer(int $number): string
    {
        if ($number === 0) {
            return 'sıfır';
        }

        $ones = ['', 'bir', 'iki', 'üç', 'dört', 'beş', 'altı', 'yedi', 'sekiz', 'dokuz'];
        $tens = ['', 'on', 'yirmi', 'otuz', 'kırk', 'elli', 'altmış', 'yetmiş', 'seksen', 'doksan'];
        $groups = [];
        foreach (['', 'bin', 'milyon', 'milyar'] as $scale) {
            $group = $number % 1000;
            $number = intdiv($number, 1000);
            if ($group === 0) {
                continue;
            }

            $hundreds = intdiv($group, 100);
            $words = $hundreds > 0 ? [$hundreds === 1 ? 'yüz' : $ones[$hundreds].' yüz'] : [];
            $words[] = $tens[intdiv($group % 100, 10)];
            $words[] = $group === 1 && $scale === 'bin' ? '' : $ones[$group % 10];
            $words[] = $scale;
            $groups[] = implode(' ', array_filter($words));
        }

        return implode(' ', array_reverse($groups));
    }
}
