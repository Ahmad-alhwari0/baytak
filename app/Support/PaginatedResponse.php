<?php
namespace App\Support;
use Illuminate\Pagination\LengthAwarePaginator;
class PaginatedResponse
{
    public static function data(LengthAwarePaginator $page, $items=null): array
    {
        return ['items'=>$items ?? $page->items(),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'per_page'=>$page->perPage(),'total'=>$page->total()]];
    }
}
