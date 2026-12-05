<?php

declare(strict_types=1);

namespace Studeo\Content\Enums;

enum TextFormat: string
{
    case Plain = 'plain';
    case Markdown = 'markdown';
    case Html = 'html';

    public function label(): string
    {
        return match ($this) {
            self::Plain => 'Plain',
            self::Markdown => 'Markdown',
            self::Html => 'HTML',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Plain->value => self::Plain->label(),
            self::Markdown->value => self::Markdown->label(),
            self::Html->value => self::Html->label(),
        ];
    }
}
