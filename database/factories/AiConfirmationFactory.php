<?php

declare(strict_types=1);

namespace Noerd\Agents\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Noerd\Agents\Enums\AiConfirmationStatus;
use Noerd\Agents\Models\AiConfirmation;
use Noerd\Models\NoerdTenant;
use Noerd\Traits\CreatesInItsTenant;

class AiConfirmationFactory extends Factory
{
    use CreatesInItsTenant;

    protected $model = AiConfirmation::class;

    public function definition(): array
    {
        return [
            'tenant_id' => NoerdTenant::factory(),
            'type' => 'zz_proposal',
            'scope' => 'zz',
            'status' => AiConfirmationStatus::Pending,
            'payload' => [],
            'summary' => 'Proposal',
            'auto_applied' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function ofType(string $type, array $payload = [], ?string $scope = null, ?string $summary = null): static
    {
        return $this->state(fn(array $attributes): array => [
            'type' => $type,
            'scope' => $scope ?? $attributes['scope'],
            'payload' => $payload,
            'summary' => $summary ?? $attributes['summary'],
        ]);
    }

    public function about(Model $subject): static
    {
        return $this->state(fn(array $attributes): array => [
            'tenant_id' => $subject->tenant_id ?? $attributes['tenant_id'],
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
        ]);
    }

    public function dependingOn(AiConfirmation $prerequisite): static
    {
        return $this->state(fn(array $attributes): array => [
            'depends_on_id' => $prerequisite->getKey(),
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn(array $attributes): array => [
            'status' => AiConfirmationStatus::Approved,
            'decided_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn(array $attributes): array => [
            'status' => AiConfirmationStatus::Rejected,
            'decided_at' => now(),
        ]);
    }
}
