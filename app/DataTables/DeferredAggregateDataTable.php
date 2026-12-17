<?php

namespace App\DataTables;

use Illuminate\Http\Request;
use Yajra\DataTables\EloquentDataTable;

/**
 * DataTable whose expensive per-row totals are loaded after paging, for the
 * visible rows only, instead of being joined for every row in the table.
 */
class DeferredAggregateDataTable extends EloquentDataTable
{
    /**
     * Above this page size one grouped join is cheaper than the per-page lookups.
     */
    public const MAX_PAGE_LENGTH = 500;

    /** @var callable|null */
    protected $aggregateLoader;

    /**
     * @param  callable  $loader  receives the collection of fetched rows
     * @return $this
     */
    public function loadAggregatesUsing(callable $loader)
    {
        $this->aggregateLoader = $loader;

        return $this;
    }

    public function results()
    {
        $rows = parent::results();

        if ($this->aggregateLoader && $rows->isNotEmpty()) {
            call_user_func($this->aggregateLoader, $rows);
        }

        return $rows;
    }

    /**
     * Totals can only be deferred when the page is bounded and the database does
     * not need them to sort the rows.
     *
     * @param  array  $aggregates  column names that are loaded after paging
     */
    public static function canDefer(Request $request, array $aggregates): bool
    {
        $length = (int) $request->input('length');
        if ($length < 1 || $length > self::MAX_PAGE_LENGTH) {
            return false;
        }

        foreach ((array) $request->input('order', []) as $order) {
            $column = $request->input('columns.'.($order['column'] ?? ''), []);
            if (array_intersect([$column['name'] ?? null, $column['data'] ?? null], $aggregates)) {
                return false;
            }
        }

        return true;
    }
}
