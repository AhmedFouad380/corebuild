<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Sections of a bill of quantities ("أبواب المقايسة"), in execution order.
 */
enum WorkSection: string implements HasLabel
{
    case Demolition = 'demolition';
    case Earthworks = 'earthworks';
    case Concrete = 'concrete';
    case Masonry = 'masonry';
    case Insulation = 'insulation';
    case Plumbing = 'plumbing';
    case Electrical = 'electrical';
    case Hvac = 'hvac';
    case FireFighting = 'fire_fighting';
    case Plastering = 'plastering';
    case Gypsum = 'gypsum';
    case Flooring = 'flooring';
    case WallCladding = 'wall_cladding';
    case Painting = 'painting';
    case Carpentry = 'carpentry';
    case Aluminum = 'aluminum';
    case Metalwork = 'metalwork';
    case Fixtures = 'fixtures';
    case Site = 'site';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Demolition => 'أعمال الهدم والإزالة',
            self::Earthworks => 'أعمال الحفر والردم',
            self::Concrete => 'أعمال الخرسانة',
            self::Masonry => 'أعمال المباني',
            self::Insulation => 'أعمال العزل',
            self::Plumbing => 'أعمال السباكة والصحي',
            self::Electrical => 'أعمال الكهرباء',
            self::Hvac => 'أعمال التكييف والتهوية',
            self::FireFighting => 'أعمال الإطفاء والإنذار',
            self::Plastering => 'أعمال المحارة',
            self::Gypsum => 'أعمال الجبس والأسقف المعلقة',
            self::Flooring => 'أعمال الأرضيات',
            self::WallCladding => 'أعمال تكسيات الحوائط',
            self::Painting => 'أعمال الدهانات',
            self::Carpentry => 'أعمال النجارة',
            self::Aluminum => 'أعمال الألوميتال والزجاج',
            self::Metalwork => 'أعمال الحدادة والكريتال',
            self::Fixtures => 'تركيبات الأجهزة والتشطيبات النهائية',
            self::Site => 'أعمال متنوعة والموقع',
        };
    }

    public function order(): int
    {
        return array_search($this, self::cases(), true);
    }
}
