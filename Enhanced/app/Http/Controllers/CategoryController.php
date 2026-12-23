<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Rules\SafeText;
use App\Security\AuditLog;
use Illuminate\Http\Request;

class CategoryController extends Controller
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
        //
        return view('recipes.addCategory');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate(['categoryName' => ['required', new SafeText(2, 40)]]);
        $name = trim(preg_replace('/\s+/u', ' ', $request->input('categoryName')));

        // lower() so "Dessert" and "dessert" are the same category
        if (Category::whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            return redirect()->route('create-category')->with('danger', 'A category with the same name already exists.');
        }
        $category = Category::create(['name' => $name]);
        AuditLog::record('category.created', ['category' => $category->id]);
        return redirect()->route('showForm')->with('notice', 'Category added.');
    }
    
    

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
