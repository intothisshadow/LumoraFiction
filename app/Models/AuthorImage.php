<?php

/**
 * One picture in an author's library.
 *
 * @package LumoraFiction
 * @subpackage Models
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Models;

use DateTimeImmutable;

final readonly class AuthorImage
{
    public function __construct(
        public int $id,
        public int $ownerId,
        public string $fileName,
        public string $label,
        public string $defaultAlt,
        public int $width,
        public int $height,
        public int $thumbWidth,
        public int $thumbHeight,
        public int $sizeBytes,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
