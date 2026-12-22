<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\SubCategory;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    private const SORTABLE = ['category_name'];

    // Server-side pagination + search + sorting
    public function index(Request $request)
    {
        $search  = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $sortBy  = (string) $request->query('sort_by', '');
        $sortDir = $request->query('sort_dir') === 'desc' ? 'desc' : 'asc';

        $query = Category::with('subcategories');

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';

            $query->where(function ($q) use ($like) {
                $q->where('category_name', 'like', $like)
                    ->orWhereHas('subcategories', fn ($sq) => $sq->where('sub_cat_name', 'like', $like));
            });
        }

        // only whitelisted columns can be sorted
        if (in_array($sortBy, self::SORTABLE, true)) {
            $query->orderBy($sortBy, $sortDir);
        }
        $query->orderByDesc('id');

        return $query->paginate($perPage);
    }

    // Create Category (admin, power user)
    public function store_category(Request $request)
    {
        $request->validate(['category_name' => 'required|string|max:255']);

        $name = trim($request->category_name);

        if ($this->categoryTaken($name)) {
            return $this->invalid('category_name', ["\"$name\" already exists. Please enter a unique name."]);
        }

        return response()->json(Category::create(['category_name' => $name]), 201);
    }

    // Update Category (admin)
    public function update_category(Request $request, $id)
    {
        $category = Category::findOrFail($id);

        $request->validate(['category_name' => 'required|string|max:255']);

        $name = trim($request->category_name);

        if ($this->categoryTaken($name, $category->id)) {
            return $this->invalid('category_name', ["\"$name\" already exists. Please enter a unique name."]);
        }

        $category->update(['category_name' => $name]);

        return response()->json($category);
    }

    // Create one or many Subcategories (admin, power user)
    public function store_subcategory(Request $request)
    {
        $request->validate([
            'category_id'    => 'required|exists:category,id',
            'sub_cat_name'   => 'required|array|min:1',
            'sub_cat_name.*' => 'required|string|max:255',
        ]);

        $categoryId = $request->category_id;
        $names = array_map('trim', $request->sub_cat_name);

        // one error slot per row, so the page can mark the right input
        $rowErrors = array_fill(0, count($names), null);
        $seen = [];

        foreach ($names as $index => $name) {
            $key = mb_strtolower($name);

            if (isset($seen[$key])) {
                $rowErrors[$index] = "Duplicate name entered: \"$name\".";
            } elseif ($this->subCategoryTaken($name, $categoryId)) {
                $rowErrors[$index] = "\"$name\" already exists in this category.";
            }

            $seen[$key] = true;
        }

        if (array_filter($rowErrors)) {
            return $this->invalid('sub_cat_name', $rowErrors);
        }

        $created = array_map(fn ($name) => SubCategory::create([
            'sub_cat_name' => $name,
            'category_id'  => $categoryId,
        ]), $names);

        return response()->json([
            'message' => 'Subcategories created successfully.',
            'data'    => $created,
        ], 201);
    }

    // Update Subcategory (admin)
    public function update_subcategory(Request $request, $id)
    {
        $sub = SubCategory::findOrFail($id);

        $request->validate(['sub_cat_name' => 'required|string|max:255']);

        $name = trim($request->sub_cat_name);

        if ($this->subCategoryTaken($name, $sub->category_id, $sub->id)) {
            return $this->invalid('sub_cat_name', ["\"$name\" already exists in this category."]);
        }

        $sub->sub_cat_name = $name;
        $sub->save();

        return response()->json($sub);
    }

    // Delete Category
    public function destroy_category($id)
    {
        Category::findOrFail($id)->delete();

        return response()->json(['message' => 'Category deleted']);
    }

    // Delete Subcategory
    public function destroy_subcategory($id)
    {
        SubCategory::findOrFail($id)->delete();

        return response()->json(['message' => 'Subcategory deleted']);
    }

    /* ---------- helpers ---------- */

    private function categoryTaken(string $name, $ignoreId = null): bool
    {
        return Category::whereRaw('LOWER(category_name) = ?', [mb_strtolower($name)])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    private function subCategoryTaken(string $name, $categoryId, $ignoreId = null): bool
    {
        return SubCategory::where('category_id', $categoryId)
            ->whereRaw('LOWER(sub_cat_name) = ?', [mb_strtolower($name)])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    private function invalid(string $field, array $messages)
    {
        return response()->json([
            'message' => 'Validation failed.',
            'errors'  => [$field => $messages],
        ], 422);
    }
}