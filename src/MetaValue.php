<?php

declare(strict_types=1);

namespace brightdesk\seometa;

use JsonSerializable;

/** What an editor typed into an SEO Meta field. Empty parts fall back to the field's sources. */
final class MetaValue implements JsonSerializable
{
    public function __construct(
        public string $title = '',
        public string $description = '',
        public bool $noindex = false,
    ) {
    }

    public static function from(array $data): self
    {
        $clean = static fn($v): string => trim(preg_replace('/\s+/u', ' ', Meta::withoutTags((string)$v)) ?? '');
        return new self(
            mb_substr($clean($data['title'] ?? ''), 0, 200),
            mb_substr($clean($data['description'] ?? ''), 0, 400),
            filter_var($data['noindex'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    public function isEmpty(): bool
    {
        return $this->title === '' && $this->description === '' && !$this->noindex;
    }

    public function jsonSerialize(): array
    {
        return ['title' => $this->title, 'description' => $this->description, 'noindex' => $this->noindex];
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
