<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyResource;
use App\Models\AiSearchHistory;
use App\Models\SavedSearch;
use App\Services\Search\AiSearchService;
use App\Services\Search\SearchService;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\Request;
class SearchController extends Controller
{
    public function __construct(private SearchService $search,private AiSearchService $ai) {}
    public function search(Request $request)
    {
        $data=$request->validate(['filters'=>['required','array'],'minimum_match_score'=>['sometimes','integer','between:75,100'],'per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        $filters=$this->search->filters($data['filters']);
        return ApiResponse::success(['filters'=>$filters]+$this->results($request,$filters,$data['minimum_match_score']??75,$data['per_page']??15));
    }
    public function ai(Request $request)
    {
        $data=$request->validate(['query'=>['required','string','max:1000'],'per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        $history=$this->ai->parse($request->user(),$data['query']);
        if ($history->status!=='completed') return ApiResponse::error('AI search could not extract supported filters. Please refine the query or use manual search.',422);
        $results=$this->results($request,$history->parsed_filters,75,$data['per_page']??15);
        $history->results_count=$results['pagination']['total']; $history->save();
        return ApiResponse::success(['history_id'=>$history->id,'filters'=>$history->parsed_filters]+$results);
    }
    public function index(Request $request)
    {
        $d=$request->validate(['per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        return ApiResponse::success(PaginatedResponse::data(SavedSearch::where('user_id',$request->user()->id)->latest('id')->paginate($d['per_page']??15)));
    }
    public function store(Request $request)
    {
        $data=$this->validateSearch($request,true);
        return ApiResponse::success($this->search->save($request->user(),$data),status:201);
    }
    public function update(Request $request,int $search)
    {
        return ApiResponse::success($this->search->save($request->user(),$this->validateSearch($request,false),$search));
    }
    public function destroy(Request $request,int $search)
    {
        SavedSearch::where('user_id',$request->user()->id)->findOrFail($search)->delete(); return ApiResponse::success();
    }
    public function matches(Request $request,int $search)
    {
        $d=$request->validate(['per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        $s=SavedSearch::where('user_id',$request->user()->id)->findOrFail($search);
        return ApiResponse::success($this->results($request,$s->filters,$s->minimum_match_score,$d['per_page']??15));
    }
    public function history(Request $request)
    {
        $d=$request->validate(['per_page'=>['sometimes','integer','between:1,50'],'page'=>['sometimes','integer','min:1']]);
        return ApiResponse::success(PaginatedResponse::data(AiSearchHistory::where('user_id',$request->user()->id)->latest('id')->paginate($d['per_page']??15)));
    }
    public function clearHistory(Request $request)
    {
        AiSearchHistory::where('user_id',$request->user()->id)->delete(); return ApiResponse::success();
    }
    private function validateSearch(Request $r,bool $create): array
    {
        $data=$r->validate(['name'=>[$create?'required':'sometimes','string','max:100'],'filters'=>[$create?'required_without:history_id':'sometimes','array'],'history_id'=>['sometimes','integer','min:1','prohibits:filters'],'minimum_match_score'=>['sometimes','integer','between:75,100'],'alerts_enabled'=>['sometimes','boolean'],'price_drop_alert_enabled'=>['sometimes','boolean'],'is_active'=>['sometimes','boolean']]);
        // For PATCH, keep existing filters when neither filters nor history is supplied.
        if (isset($data['history_id'])) {
            $h=AiSearchHistory::where('user_id',$r->user()->id)->where('status','completed')->findOrFail($data['history_id']);
            $data['filters']=$this->search->filters($h->parsed_filters); $data['search_type']='ai'; $data['original_query']=$h->original_query;
        } elseif (isset($data['filters'])) { $data['filters']=$this->search->filters($data['filters']); $data['search_type']='manual'; $data['original_query']=null; }
        return $data;
    }
    private function results(Request $request,array $filters,int $threshold,int $perPage): array
    {
        $page=$this->search->results($filters,$threshold,$perPage);
        $items=$page->getCollection()->map(fn ($p)=>['match_score'=>(int)$p->match_score,'property'=>PropertyResource::make($p)->resolve($request)])->values()->all();
        return PaginatedResponse::data($page,$items);
    }
}
