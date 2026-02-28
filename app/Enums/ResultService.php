<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ResultService: string implements HasLabel
{
    case Faker = 'faker';
    case Fastcom = 'fastcom';
    case Librespeed = 'librespeed';
    case Ookla = 'ookla';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Faker => __('enums.service.faker'),
            self::Fastcom => __('enums.service.fastcom'),
            self::Librespeed => __('enums.service.librespeed'),
            self::Ookla => __('enums.service.ookla'),
        };
    }
}
