<?php

declare(strict_types=1);

namespace Studeo\Content\Exceptions;

use Studeo\Images\Rejection;

final class ContentMediaException extends ContentException
{
    public static function uploadsDisabled(): self
    {
        return new self('Content media uploads are disabled.');
    }

    public static function rejected(Rejection $reason): self
    {
        $message = match ($reason) {
            Rejection::NotAnImage => 'The uploaded file is not a valid image.',
            Rejection::DecodeFailed => 'The uploaded image could not be decoded.',
            Rejection::TypeNotAllowed => 'This image format is not allowed.',
            Rejection::TooManyBytes => 'The uploaded image exceeds the maximum allowed file size.',
            Rejection::TooManyPixels => 'The uploaded image exceeds the maximum allowed dimensions.',
        };

        return new self($message);
    }

    public static function storageFailed(string $reason): self
    {
        return new self("Content media upload failed: {$reason}");
    }

    public static function invalidSource(string $reason): self
    {
        return new self("Invalid content media source: {$reason}");
    }
}
