<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class JobController extends Controller
{
    /**
     * @OA\Get(
     *     path="/jobs",
     *     tags={"Jobs"},
     *     summary="List all open jobs",
     *     @OA\Parameter(name="location", in="query", @OA\Schema(type="string")),
     *     @OA\Parameter(name="type", in="query", @OA\Schema(type="string", enum={"full-time","part-time","remote","contract"})),
     *     @OA\Parameter(name="category_id", in="query", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="Paginated job listings")
     * )
     */
    public function index(Request $request)
    {
        $filters = array_filter($request->validate([
            'category_id' => 'nullable|integer',
            'location'    => 'nullable|string|max:255',
            'type'        => 'nullable|in:full-time,part-time,remote,contract',
            'search'      => 'nullable|string|max:255',
            'page'        => 'nullable|integer|min:1',
        ]));

        // The host is part of the key because the pagination links contain it.
        $cacheKey = $this->cacheKey('list:' . md5(json_encode([
            $request->getSchemeAndHttpHost(), $filters,
        ])));

        // Cache arrays, not objects: config/cache.php blocks unserializing classes.
        $jobs = Cache::remember($cacheKey, 300, function () use ($filters) {
            $query = Job::with(['employer:id,name', 'category:id,name'])->open();

            if (isset($filters['category_id'])) {
                $query->where('category_id', $filters['category_id']);
            }
            if (isset($filters['location'])) {
                $query->where('location', 'like', '%' . $filters['location'] . '%');
            }
            if (isset($filters['type'])) {
                $query->where('type', $filters['type']);
            }
            if (isset($filters['search'])) {
                $query->where('title', 'like', '%' . $filters['search'] . '%');
            }

            return $query->latest()
                         ->paginate(10)
                         ->appends(Arr::except($filters, 'page'))
                         ->toArray();
        });

        return response()->json($jobs);
    }

    /**
     * @OA\Get(
     *     path="/jobs",
     *     tags={"Jobs"},
     *     summary="List all open jobs",
     *     @OA\Parameter(name="location", in="query", @OA\Schema(type="string")),
     *     @OA\Parameter(name="type", in="query", @OA\Schema(type="string", enum={"full-time","part-time","remote","contract"})),
     *     @OA\Parameter(name="category_id", in="query", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="Paginated job listings")
     * )
     */
    public function show($id)
    {
        $job = Cache::remember($this->cacheKey("show:{$id}"), 300, function () use ($id) {
            return Job::with(['employer:id,name', 'category:id,name'])
                      ->findOrFail($id)
                      ->toArray();
        });

        return response()->json($job);
    }

    /**
     * @OA\Post(
     *     path="/jobs",
     *     tags={"Jobs"},
     *     summary="Create a job (Employer only)",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"category_id","title","description","location","type"},
     *             @OA\Property(property="category_id", type="integer", example=1),
     *             @OA\Property(property="title", type="string", example="Senior PHP Developer"),
     *             @OA\Property(property="description", type="string", example="We need a PHP developer"),
     *             @OA\Property(property="location", type="string", example="Bangalore"),
     *             @OA\Property(property="type", type="string", example="full-time"),
     *             @OA\Property(property="salary_min", type="number", example=800000),
     *             @OA\Property(property="salary_max", type="number", example=1200000)
     *         )
     *     ),
     *     @OA\Response(response=201, description="Job created"),
     *     @OA\Response(response=403, description="Unauthorized")
     * )
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'category_id'  => 'required|integer|exists:categories,id',
            'title'        => 'required|string|max:255',
            'description'  => 'required|string',
            'location'     => 'required|string|max:255',
            'type'         => 'required|in:full-time,part-time,remote,contract',
            'salary_min'   => 'nullable|numeric|min:0|max:99999999.99',
            'salary_max'   => 'nullable|numeric|min:0|max:99999999.99',
            'expires_at'   => 'nullable|date|after:today',
        ]);

        $job = $request->user()->jobs()->create($data);

        $this->clearJobCache();

        return response()->json([
            'message' => 'Job created successfully',
            'job'     => $job->load(['employer:id,name', 'category:id,name']),
        ], 201);
    }

    /**
     * @OA\Put(
     *     path="/jobs/{id}",
     *     tags={"Jobs"},
     *     summary="Update a job (Employer only)",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Job updated"),
     *     @OA\Response(response=403, description="Unauthorized")
     * )
     */
    public function update(Request $request, $id)
    {
        $job = Job::findOrFail($id);

        if ($job->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $data = $request->validate([
            'category_id' => 'sometimes|required|integer|exists:categories,id',
            'title'       => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
            'location'    => 'sometimes|required|string|max:255',
            'type'        => 'sometimes|required|in:full-time,part-time,remote,contract',
            'status'      => 'sometimes|required|in:open,closed',
            'salary_min'  => 'nullable|numeric|min:0|max:99999999.99',
            'salary_max'  => 'nullable|numeric|min:0|max:99999999.99',
            'expires_at'  => 'nullable|date',
        ]);

        $job->update($data);

        $this->clearJobCache();

        return response()->json([
            'message' => 'Job updated successfully',
            'job'     => $job->load(['employer:id,name', 'category:id,name']),
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/jobs/{id}",
     *     tags={"Jobs"},
     *     summary="Delete a job (own job, or any job as admin)",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Job deleted"),
     *     @OA\Response(response=403, description="Unauthorized")
     * )
     */
    public function destroy(Request $request, $id)
    {
        $job = Job::findOrFail($id);

        if ($job->user_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $job->delete();

        $this->clearJobCache();

        return response()->json(['message' => 'Job deleted successfully']);
    }

    // Employer - My jobs
    public function myJobs(Request $request)
    {
        $jobs = $request->user()
                        ->jobs()
                        ->with('category:id,name')
                        ->latest()
                        ->paginate(10);

        return response()->json($jobs);
    }

    private function cacheKey(string $suffix): string
    {
        return 'jobs:' . Cache::get('jobs:version', 'initial') . ':' . $suffix;
    }

    /**
     * Changing the version makes every cached job response unreachable; old
     * entries expire by themselves. Never use Cache::flush() here: the rate
     * limiter keeps its counters in the same store.
     */
    private function clearJobCache(): void
    {
        Cache::forever('jobs:version', (string) Str::uuid());
        Cache::forget('categories'); // includes jobs_count
    }
}
