<?php

declare(strict_types=1);

namespace Noerd\Agents\Tests\Concerns;

trait ReadsListPages
{
    /**
     * The ids a list page shows, in its order.
     *
     * @param  array<string, mixed>  $query
     * @return list<int>
     */
    protected function zzListedIds(string $route, array $query = []): array
    {
        $rows = $this->get(route($route, $query))->assertOk()->inertiaProps('list.rows');

        return array_map(intval(...), array_column($rows, 'id'));
    }
}
