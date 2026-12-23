<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecipeRequest;
use App\Models\Category;
use App\Models\Recipe;
use App\Models\User;
use App\Notifications\NewRecipeNotification;
use App\Security\AuditLog;
use App\Security\PictureStore;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;


class RecipeController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = Category::all();
    
        // Check if there are no categories available
        if ($categories->isEmpty()) {
            return auth()->user()->may('category.create')
                ? redirect()->route('create-category')->with('warning', 'Please create a category first.')
                : redirect()->route('index')->with('notice', 'There are no categories yet. Please ask a moderator to add one.');
        }
    
        // Render the view with the add recipe form
        return view('recipes.addRecipeForm', compact('categories'));
    }
    

    /**
     * Store a newly created resource in storage.
     */

    public function store(RecipeRequest $request)
    {
        $data = $request->safe()->except(['image', 'categories']);
        $recipe = new Recipe($data);
        $recipe->user_id = auth()->id(); // always the logged in user, never a value from the form
        $recipe->image_path = PictureStore::save($request->file('image'), 'recipes');
        $recipe->save();
        $recipe->categories()->attach($request->validated('categories'));

        Notification::send(User::all(), new NewRecipeNotification($recipe));
        return redirect()->route('index')->with('notice', 'Recipe created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $recipe = Recipe::findOrFail($id);
        if(!$recipe){
            return redirect()->back();
        }
        return view('recipes.show', compact('recipe'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $recipe = Recipe::findOrFail($id);
        // Only the owner may open the edit form (RecipePolicy::update).
        Gate::authorize('update', $recipe);
        $categories = Category::all();
        return view('recipes.edit', compact('recipe' ,'categories'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(RecipeRequest $request, $id)
    {
        $recipe = Recipe::findOrFail($id);
        // Only the owner may update the recipe (RecipePolicy::update).
        Gate::authorize('update', $recipe);

        $recipe->fill($request->safe()->except(['image', 'categories']));
        $oldPicture = null;
        if ($request->hasFile('image')) {
            $oldPicture = $recipe->image_path;
            $recipe->image_path = PictureStore::save($request->file('image'), 'recipes');
        }
        $recipe->save();
        $recipe->categories()->sync($request->validated('categories'));
        PictureStore::delete('recipes', $oldPicture);

        return redirect()->back()->with('success', 'Recipe updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Recipe $recipe)
    {
        // Only the owner may delete the recipe (RecipePolicy::delete).
        Gate::authorize('delete', $recipe);

        // Delete the associated records in the pivot table (recipe_category)
        $recipe->categories()->detach();

        // Delete the recipe
        $recipe->delete();
        PictureStore::delete('recipes', $recipe->image_path);
        AuditLog::record('recipe.deleted', ['recipe' => $recipe->id]);


        // Redirect back with a success message
        return redirect()->route('myProfile')->with('success', 'Recipe deleted successfully.');
    }
}
