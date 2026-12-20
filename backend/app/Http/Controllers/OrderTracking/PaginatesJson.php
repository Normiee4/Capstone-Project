<?php

namespace App\Http\Controllers\OrderTracking;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

trait PaginatesJson
{
    /**
     * Same response layout as the deal list.
     */
    private function paginated(LengthAwarePaginator $page, callable $shape): JsonResponse
    {
        $page->appends(request()->except('page'));

        return response()->json([
            'data' => array_map($shape, $page->items()),
            'links' => [
                'first' => $page->url(1),
                'last' => $page->url($page->lastPage()),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $page->currentPage(),
                'from' => $page->firstItem(),
                'last_page' => $page->lastPage(),
                'path' => $page->path(),
                'per_page' => $page->perPage(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
            ],
        ]);
    }
}
