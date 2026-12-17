<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index()
    {
        // Cache arrays, not objects: config/cache.php blocks unserializing classes.
        $categories = Cache::remember('categories', 3600, function () {
            return Category::withCount('jobs')->get()->toArray();
        });

        return response()->json($categories);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:categories',
        ]);

        // Different names can share a slug ("C" and "C++"), and slugs are unique.
        $slug = Str::slug($data['name']);

        if ($slug === '' || Category::where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'name' => ['This name is invalid or too similar to an existing category.'],
            ]);
        }

        $category = Category::create(['name' => $data['name'], 'slug' => $slug]);

        Cache::forget('categories');

        return response()->json([
            'message'  => 'Category created',
            'category' => $category,
        ], 201);
    }

    public function destroy(string $id)
    {
        $category = Category::findOrFail($id);

        if ($category->jobs()->exists()) {
            return response()->json([
                'message' => 'This category still has jobs and cannot be deleted.',
            ], 409);
        }

        $category->delete();

        Cache::forget('categories');

        return response()->json(['message' => 'Category deleted']);
    }
}
