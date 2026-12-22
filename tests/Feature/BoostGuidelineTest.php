<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Noerd\Agents\Tests\TestCase;

uses(TestCase::class);

it('renders the shipped Boost guideline as plain markdown', function (): void {
    $rendered = Blade::render(File::get(dirname(__DIR__, 2) . '/resources/boost/guidelines/core.blade.php'));

    expect($rendered)
        ->toContain('## Noerd Agents Module')
        ->not->toContain('@verbatim')
        ->not->toContain('@endverbatim');
});
