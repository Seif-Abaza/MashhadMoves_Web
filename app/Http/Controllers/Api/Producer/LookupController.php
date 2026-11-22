<?php

namespace App\Http\Controllers\Api\Producer;

use App\Http\Controllers\Controller;
use App\Models\Cast;
use App\Models\Category;
use App\Models\Channel;
use App\Models\Common;
use App\Models\Language;
use App\Models\Type;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Read-only reference data for the studio's video create form.
 *
 * The queries and ordering mirror Producer\VideoController::create(); only
 * the documented fields are exposed and every response is an envelope of
 * status + data. Results are cached briefly because reference data changes
 * rarely and the studio polls these endpoints on every create screen load.
 */
class LookupController extends Controller
{
    /** Lookup cache lifetime in seconds (maximum allowed by the API). */
    private const CACHE_TTL = 60;

    private const CAST_LIMIT_MAX = 5000;

    public $common;

    public function __construct()
    {
        $this->common = new Common;
    }

    public function types(): JsonResponse
    {
        $data = Cache::remember('producer-lookup:types', self::CACHE_TTL, function () {
            return Type::where('status', 1)
                ->orderBy('sort_order', 'asc')
                ->get()
                ->map(fn (Type $type) => [
                    'id' => (int) $type->id,
                    'name' => $type->name,
                    'type' => (int) $type->type,
                ])
                ->all();
        });

        return $this->ok($data);
    }

    public function channels(): JsonResponse
    {
        $data = Cache::remember('producer-lookup:channels', self::CACHE_TTL, function () {
            return Channel::where('status', 1)
                ->latest()
                ->get()
                ->map(fn (Channel $channel) => [
                    'id' => (int) $channel->id,
                    'name' => $channel->name,
                ])
                ->all();
        });

        return $this->ok($data);
    }

    public function categories(): JsonResponse
    {
        $data = Cache::remember('producer-lookup:categories', self::CACHE_TTL, function () {
            return Category::where('status', 1)
                ->orderBy('sort_order', 'asc')
                ->get()
                ->map(fn (Category $category) => [
                    'id' => (int) $category->id,
                    'name' => $category->name,
                    'image' => $this->common->getImage('category', $category->image, 'normal', (int) $category->storage_type),
                ])
                ->all();
        });

        return $this->ok($data);
    }

    public function languages(): JsonResponse
    {
        $data = Cache::remember('producer-lookup:languages', self::CACHE_TTL, function () {
            return Language::where('status', 1)
                ->orderBy('sort_order', 'asc')
                ->get()
                ->map(fn (Language $language) => [
                    'id' => (int) $language->id,
                    'name' => $language->name,
                    'image' => $this->common->getImage('language', $language->image, 'normal', (int) $language->storage_type),
                ])
                ->all();
        });

        return $this->ok($data);
    }

    public function casts(Request $request): JsonResponse
    {
        $search = $request->query('search');
        $search = is_string($search) ? $search : '';
        $perPage = $request->query('per_page');

        // An absent per_page means "all active casts", still under the cap.
        $limit = $perPage === null
            ? self::CAST_LIMIT_MAX
            : min(max((int) $perPage, 1), self::CAST_LIMIT_MAX);

        $cacheKey = 'producer-lookup:casts:' . md5($search . '|' . $limit);

        $data = Cache::remember($cacheKey, self::CACHE_TTL, function () use ($search, $limit) {
            $query = Cast::where('status', 1);

            if ($search !== '') {
                $query->where('name', 'LIKE', '%' . $search . '%');
            }

            // Primary-key order is the table's DB order; it keeps capped
            // results (and their cached copies) stable.
            return $query->orderBy('id', 'asc')
                ->take($limit)
                ->get()
                ->map(fn (Cast $cast) => [
                    'id' => (int) $cast->id,
                    'name' => $cast->name,
                    'type' => $cast->type,
                    'image' => $this->common->getImage('cast', $cast->image, 'profile', (int) $cast->storage_type),
                ])
                ->all();
        });

        return $this->ok($data);
    }

    private function ok(array $data): JsonResponse
    {
        return response()->json([
            'status' => 200,
            'data' => $data,
        ]);
    }
}
