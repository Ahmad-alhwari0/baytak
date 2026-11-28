<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyResource;
use App\Services\Search\AiSearchService;
use App\Services\Search\SearchService;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __construct(private SearchService $search, private AiSearchService $ai) {}

    public function search(Request $request)
    {
        $data = $request->validate([
            'filters' => ['required', 'array'],
            'minimum_match_score' => ['sometimes', 'integer', 'between:75,100'],
            ...$this->paginationRules(),
        ]);
        $filters = $this->search->filters($data['filters']);
        $results = $this->results($request, $filters, $data['minimum_match_score'] ?? 75, $data['per_page'] ?? 15);

        return ApiResponse::success(['filters' => $filters] + $results);
    }

    public function ai(Request $request)
    {
        $data = $request->validate([
            'query' => ['required', 'string', 'max:1000'],
            ...$this->paginationRules(),
        ]);
        $history = $this->ai->parse($request->user(), $data['query']);
        if ($history->status !== 'completed') {
            return ApiResponse::error('AI search could not extract supported filters. Please refine the query or use manual search.', 422);
        }
        $results = $this->results($request, $history->parsed_filters, 75, $data['per_page'] ?? 15);
        $history->results_count = $results['pagination']['total'];
        $history->save();

        return ApiResponse::success(['history_id' => $history->id, 'filters' => $history->parsed_filters] + $results);
    }

    public function index(Request $request)
    {
        $data = $request->validate($this->paginationRules());
        $page = $request->user()->savedSearches()->latest('id')->paginate($data['per_page'] ?? 15);

        return ApiResponse::success(PaginatedResponse::data($page));
    }

    public function store(Request $request)
    {
        $data = $this->validateSearch($request, true);

        return ApiResponse::success($this->search->save($request->user(), $data), status: 201);
    }

    public function update(Request $request, int $search)
    {
        return ApiResponse::success($this->search->save($request->user(), $this->validateSearch($request, false), $search));
    }

    public function destroy(Request $request, int $search)
    {
        $request->user()->savedSearches()->findOrFail($search)->delete();

        return ApiResponse::success();
    }

    public function matches(Request $request, int $search)
    {
        $data = $request->validate($this->paginationRules());
        $saved = $request->user()->savedSearches()->findOrFail($search);

        return ApiResponse::success($this->results($request, $saved->filters, $saved->minimum_match_score, $data['per_page'] ?? 15));
    }

    public function history(Request $request)
    {
        $data = $request->validate($this->paginationRules());
        $page = $request->user()->aiSearchHistories()->latest('id')->paginate($data['per_page'] ?? 15);

        return ApiResponse::success(PaginatedResponse::data($page));
    }

    public function clearHistory(Request $request)
    {
        $request->user()->aiSearchHistories()->delete();

        return ApiResponse::success();
    }

    private function paginationRules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    private function validateSearch(Request $request, bool $create): array
    {
        $data = $request->validate([
            'name' => [$create ? 'required' : 'sometimes', 'string', 'max:100'],
            'filters' => [$create ? 'required_without:history_id' : 'sometimes', 'array'],
            'history_id' => ['sometimes', 'integer', 'min:1', 'prohibits:filters'],
            'minimum_match_score' => ['sometimes', 'integer', 'between:75,100'],
            'alerts_enabled' => ['sometimes', 'boolean'],
            'price_drop_alert_enabled' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // For PATCH, keep existing filters if neither filters nor history is supplied.
        if (isset($data['history_id'])) {
            $history = $request->user()->aiSearchHistories()->where('status', 'completed')->findOrFail($data['history_id']);
            $data['filters'] = $this->search->filters($history->parsed_filters);
            $data['search_type'] = 'ai';
            $data['original_query'] = $history->original_query;
        } elseif (isset($data['filters'])) {
            $data['filters'] = $this->search->filters($data['filters']);
            $data['search_type'] = 'manual';
            $data['original_query'] = null;
        }

        return $data;
    }

    private function results(Request $request, array $filters, int $threshold, int $perPage): array
    {
        $page = $this->search->results($filters, $threshold, $perPage);
        $items = $page->getCollection()->map(fn ($property) => [
            'match_score' => (int) $property->match_score,
            'property' => PropertyResource::make($property)->resolve($request),
        ])->values()->all();

        return PaginatedResponse::data($page, $items);
    }
}
