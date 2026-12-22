<?php

declare(strict_types=1);

namespace Noerd\Agents\Data;

use Illuminate\Database\Eloquent\Model;

/**
 * How an open proposal is reviewed; the target's YAML is rendered, never its page, so a detail never learns that an AI exists.
 */
final readonly class ReviewForm
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $relationTitles
     * @param  array<int, string>  $highlight
     * @param  array<string, string>  $info
     * @param  array<int, ReviewDocument>  $documents
     */
    public function __construct(
        public string $yaml,
        public string $modelClass,
        public array $values = [],
        public array $relationTitles = [],
        public array $highlight = [],
        public array $info = [],
        public int|string|null $modelId = null,
        public array $documents = [],
        public bool $dialog = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function highlightKeys(): array
    {
        $keys = $this->highlight !== [] ? $this->highlight : array_keys($this->values);

        return array_map(strval(...), array_values($keys));
    }
}
