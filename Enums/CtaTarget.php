<?php

declare(strict_types=1);

namespace Studeo\Content\Enums;

enum CtaTarget: string
{
    case Self = '_self';
    case Blank = '_blank';

    public function label(): string
    {
        return match ($this) {
            self::Self => 'Same window',
            self::Blank => 'New window',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Self->value => self::Self->label(),
            self::Blank->value => self::Blank->label(),
        ];
    }
}
