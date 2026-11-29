<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a stored file is. `Update` packages for the self-update and `Import`
 * exports of other apps (App\Services\Import) only live here briefly and
 * are never served to the browser.
 */
enum FileKind: string
{
    case Image = 'image';
    case Attachment = 'attachment';
    case Pdf = 'pdf';
    case Update = 'update';
    case Import = 'import';

    /** Id prefix – the same scheme the old app and offline devices use. */
    public function idPrefix(): string
    {
        return match ($this) {
            self::Image => 'bi_',
            self::Attachment => 'da_',
            self::Pdf => 'pdf_',
            self::Update => 'up_',
            self::Import => 'im_',
        };
    }

    /**
     * Kinds shown in the media library.
     *
     * @return list<self>
     */
    public static function media(): array
    {
        return [self::Image, self::Attachment];
    }

    /** Packages that pass through the server – never delivered, never in a backup. */
    public function isPackage(): bool
    {
        return $this === self::Update || $this === self::Import;
    }
}
