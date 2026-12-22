<?php

declare(strict_types=1);

use Noerd\Agents\Tests\TestCase;

uses(TestCase::class);

it('keeps its module boundary', function (): void {
    assertModuleBoundary(dirname(__DIR__, 2));
});
