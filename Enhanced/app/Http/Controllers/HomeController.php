<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchRequest;
use App\Models\Category;
use App\Models\Recipe;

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

    public function search(SearchRequest $request)
    {
        // Only values that passed SearchRequest are used, and always as bound parameters.
        $filter = $request->validated();

        $query = Recipe::query();
        if (isset($filter['category'])) {
            $query->whereHas('categories', fn ($q) => $q->where('categories.id', (int) $filter['category']));
        }
        if (isset($filter['cuisine_type'])) {
            $query->where('cuisine_type', $filter['cuisine_type']);
        }
        if (isset($filter['ingredients'])) {
            $query->where('ingredients', 'like', '%' . $filter['ingredients'] . '%');
        }
        match ($filter['cooking_time'] ?? null) {
            '30' => $query->where('cooking_time', '<', 30),
            '30_to_60' => $query->whereBetween('cooking_time', [30, 60]),
            '60' => $query->where('cooking_time', '>', 60),
            default => null,
        };
        if (isset($filter['level'])) {
            $query->where('difficulty', $filter['level']);
        }

        $allRecipes = $query->get();
        $allCategories = Category::all();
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
