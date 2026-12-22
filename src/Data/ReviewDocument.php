<?php

declare(strict_types=1);

namespace Noerd\Agents\Data;

/**
 * A file the reviewer must see next to the form; only its URL travels, never the module that stores it.
 */
final readonly class ReviewDocument
{
    public const string KIND_PDF = 'pdf';

    public const string KIND_IMAGE = 'image';

    public const string KIND_FILE = 'file';

    private const array IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg', 'avif'];

    public function __construct(
        public string $url,
        public string $name,
        public string $kind = self::KIND_FILE,
        public ?string $thumbnailUrl = null,
    ) {}

    public static function fromExtension(string $url, string $name, string $extension, ?string $thumbnailUrl = null): self
    {
        $extension = mb_strtolower(mb_ltrim($extension, '.'));

        $kind = match (true) {
            $extension === 'pdf' => self::KIND_PDF,
            in_array($extension, self::IMAGE_EXTENSIONS, true) => self::KIND_IMAGE,
            default => self::KIND_FILE,
        };

        return new self($url, $name, $kind, $thumbnailUrl);
    }

    /**
     * @return array{url: string, name: string, kind: string, thumbnailUrl: string|null}
     */
    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'name' => $this->name,
            'kind' => $this->kind,
            'thumbnailUrl' => $this->thumbnailUrl,
        ];
    }
}
