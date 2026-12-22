<?php

declare(strict_types=1);

use Noerd\Agents\Data\ReviewDocument;
use Noerd\Agents\Tests\TestCase;

uses(TestCase::class);

it('derives the kind of a document from its file extension', function (string $extension, string $kind): void {
    expect(ReviewDocument::fromExtension('https://example.test/file', 'file', $extension)->kind)->toBe($kind);
})->with([
    'pdf' => ['pdf', ReviewDocument::KIND_PDF],
    'upper-case pdf' => ['PDF', ReviewDocument::KIND_PDF],
    'dotted pdf' => ['.pdf', ReviewDocument::KIND_PDF],
    'jpg' => ['jpg', ReviewDocument::KIND_IMAGE],
    'png' => ['png', ReviewDocument::KIND_IMAGE],
    'webp' => ['webp', ReviewDocument::KIND_IMAGE],
    'docx' => ['docx', ReviewDocument::KIND_FILE],
    'none' => ['', ReviewDocument::KIND_FILE],
]);
