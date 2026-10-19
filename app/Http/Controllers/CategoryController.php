<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\SubCategory;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    // Server-side pagination + search
    public function index(Request $request)
    {
        $search  = $request->query('search');
        $perPage = (int) $request->query('per_page', 10);

        $query = Category::with('subcategories');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('category_name', 'like', "%{$search}%")
                ->orWhereHas('subcategories', function ($sq) use ($search) {
                    $sq->where('sub_cat_name', 'like', "%{$search}%");
                });
            });
        }

        return $query->paginate($perPage);
    }

    // Create Category
    public function store_category(Request $request)
    {
        $request->validate([
            'category_name' => 'required|string|max:255',
        ]);

        $category_name = trim($request->category_name);

        $exists = Category::whereRaw('LOWER(category_name) = ?', [strtolower($category_name)])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => [
                    'category_name' => ["\"$category_name\" already exists. Please enter a unique name."]
                ]
            ], 422);
        }

        $category = Category::create([
            'category_name' => $category_name
        ]);

        return response()->json($category, 201);
    }

    // Update Category
    public function update_category(Request $request, $id)
    {
        $category = Category::findOrFail($id);

        $request->validate([
            'category_name' => 'required|string|max:255',
        ]);

        $category_name = trim($request->category_name);

        $exists = Category::where('id', '!=', $id)
            ->whereRaw('LOWER(category_name) = ?', [strtolower($category_name)])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => [
                    'category_name' => ["\"$category_name\" already exists. Please enter a unique name."]
                ]
            ], 422);
        }

        $category->update([
            'category_name' => $category_name
        ]);

        return response()->json($category, 200);
    }

    // Create Subcategory (accepts one or many names for the same category)
    public function store_subcategory(Request $request)
    {
        $request->validate([
            'category_id'    => 'required|exists:category,id',
            'sub_cat_name'   => 'required|array|min:1',
            'sub_cat_name.*' => 'required|string|max:255',
        ]);

        $categoryId = $request->category_id;
        $names = array_map('trim', $request->sub_cat_name);

        // One error slot per submitted row, aligned by index so the
        // frontend can map each message back to the row that caused it.
        $rowErrors = array_fill(0, count($names), null);
        $seen = [];

        foreach ($names as $index => $name) {
            $key = strtolower($name);

            // Duplicate within the same submission
            if (isset($seen[$key])) {
                $rowErrors[$index] = "Duplicate name entered: \"$name\".";
                continue;
            }
            $seen[$key] = true;

            // Duplicate against existing subcategories in this category
            $exists = SubCategory::where('category_id', $categoryId)
                ->whereRaw('LOWER(sub_cat_name) = ?', [$key])
                ->exists();

            if ($exists) {
                $rowErrors[$index] = "\"$name\" already exists in this category.";
            }
        }

        if (array_filter($rowErrors, fn ($msg) => $msg !== null)) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => [
                    'sub_cat_name' => $rowErrors
                ]
            ], 422);
        }

        $created = [];
        foreach ($names as $name) {
            $created[] = SubCategory::create([
                'sub_cat_name' => $name,
                'category_id' => $categoryId,
            ]);
        }

        return response()->json([
            'message' => 'Subcategories created successfully.',
            'data' => $created
        ], 201);
    }

    // Update Subcategory
    public function update_subcategory(Request $request, $id)
    {
        $sub = SubCategory::findOrFail($id);

        $request->validate([
            'sub_cat_name' => 'required|string|max:255',
        ]);

        $sub_cat_name = trim($request->sub_cat_name);

        $exists = SubCategory::where('category_id', $sub->category_id)
            ->where('id', '!=', $id)
            ->whereRaw('LOWER(sub_cat_name) = ?', [strtolower($sub_cat_name)])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => [
                    'sub_cat_name' => ["\"$sub_cat_name\" already exists in this category."]
                ]
            ], 422);
        }

        $sub->sub_cat_name = $sub_cat_name;
        $sub->save();

        return response()->json($sub, 200);
    }

    // Delete Category
    public function destroy_category($id)
    {
        $category = Category::findOrFail($id);
        $category->delete();

        return response()->json(['message' => 'Category deleted'], 200);
    }

    // Delete Subcategory
    public function destroy_subcategory($id)
    {
        $sub = SubCategory::findOrFail($id);
        $sub->delete();

        return response()->json(['message' => 'Subcategory deleted'], 200);
    }
}