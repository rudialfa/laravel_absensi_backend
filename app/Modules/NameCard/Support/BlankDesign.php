<?php

namespace App\Modules\NameCard\Support;

class BlankDesign
{
    public static function make(bool $landscape): array
    {
        [$w, $h] = $landscape ? [85.6, 54] : [54, 85.6];

        return [
            'v' => 1, 'w' => $w, 'h' => $h,
            'theme' => ['primary' => '#0f5e4d', 'accent' => '#e0a526', 'text' => '#17231f'],
            'sides' => [
                'front' => ['bg' => '#ffffff', 'els' => [
                    ['t' => 'qr', 'x' => $w - 28, 'y' => $h - 28, 'w' => 25, 'h' => 25],
                ]],
                'back' => ['bg' => '#ffffff', 'els' => []],
            ],
        ];
    }
}