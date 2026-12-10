<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Recipe;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index() //done
    {
        $allRecipes = Recipe::all();
        $allCategories = Category::all();
        return view('home', compact('allRecipes', 'allCategories'));
    }

    public function search(Request $request) //done
    {
        if ($request->filled('level')) {
            $request->merge(['level' => ucfirst(strtolower((string) $request->level))]);
        }
        // Whitelist/validate every search input before it reaches the query builder.
        $request->validate([
            'category'     => 'nullable|integer|min:1',
            'cuisine_type' => 'nullable|string|max:100',
            'ingredients'  => 'nullable|string|max:255',
            'cooking_time' => 'nullable|integer|in:30,60,90',
            'level'        => 'nullable|in:Easy,Medium,Hard',
        ]);

        // Values are always bound as parameters; '%' is added around the bound value.
        $like = fn (string $v) => '%' . $v . '%';

        $query = Recipe::query();
        if ($request->filled('category') && $request->category != '') {
            $query->join('recipe_category', 'recipes.id', '=', 'recipe_category.recipe_id')
            ->join('categories', 'recipe_category.category_id', '=', 'categories.id')
            ->select('recipes.*', 'categories.name as category_name')
            ->where('recipe_category.category_id', (int) $request->category);

        }

        if ($request->filled('cuisine_type') && $request->cuisine_type != '') {
            $query->where('cuisine_type', 'like', $like($request->cuisine_type));
        }

        if ($request->filled('ingredients') && $request->ingredients != '') {
            $query->where('ingredients', 'like', $like($request->ingredients));
        }

        if ($request->filled('cooking_time') && $request->cooking_time != '') {
            if ((int) $request->cooking_time === 30) {
                $query->where('cooking_time', '<', 30);
            }
            elseif ((int) $request->cooking_time === 60) {
                $query->where('cooking_time', '>', 60);
            }
            // Otherwise, filter recipes with cooking_time between 30 and 60
            else {
                $query->whereBetween('cooking_time', [30, 60]);
            }
        }
        if ($request->filled('level') && $request->level != '') {
            $query->where('difficulty', $request->level);
        }

        $filteredRecipes = $query->get();
        $allRecipes = $filteredRecipes;
        $allCategories = Category::all();
        //dd($filteredRecipes->toArray());

        return view('home', compact('allRecipes', 'allCategories'));
    }
    public function favorite()//done
    {
        $user = auth()->user();

        // Fetch all favorite recipes for the user
        $favoriteRecipes = $user->favorites;
        $allRecipes = $favoriteRecipes;

        $allCategories = Category::all();

        return view('home', compact('allRecipes', 'allCategories'));
    }

}
