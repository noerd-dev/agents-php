<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Fixtures;

use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Enums\Lab;

#[Provider(Lab::Anthropic)]
#[Model('zz-pinned-model')]
class ZzPinnedProviderAgent {}
