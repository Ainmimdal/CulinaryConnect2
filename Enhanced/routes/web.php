<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PictureController;
use App\Http\Controllers\RatingController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
| permission:x    = the role of the user must have permission x (config/security.php)
| action:x,param  = needs a one-time token made for action x on the record in route parameter "param"
*/

// Only numeric IDs ever reach a controller; anything else is a 404 before any query runs.
Route::pattern('id', '[0-9]{1,18}');
Route::pattern('recipe', '[0-9]{1,18}');

Route::get('/', [HomeController::class, 'index'])->name('index');
Route::post('/search', [HomeController::class, 'search'])->name('search');
Route::get('/favorites', [HomeController::class, 'favorite'])->middleware('auth')->name('favorites');

// Uploaded pictures are outside public/ and only come out here.
Route::get('/picture/{folder}/{name}', [PictureController::class, 'show'])
    ->whereIn('folder', ['recipes', 'profiles'])->where('name', '[A-Za-z0-9_.-]+')->name('picture');

Route::prefix('/profile')->middleware('auth')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('myProfile');
    Route::get('/edit/{id}', [UserController::class, 'edit'])->name('edit_profile');
    Route::post('/update/{id}', [UserController::class, 'update'])->name('updateprofile');
    Route::post('/updateprofilePrivacy/{id}', [UserController::class, 'updateprofilePrivacy'])
        ->middleware('action:password.change,id')->name('updateprofilePrivacy');
});
Route::get('/profile/{id}', [UserController::class, 'show'])->name('ownerProfile'); // for other users

Route::get('/recipe/{id}', [RecipeController::class, 'show'])->name('showRecipe');
Route::prefix('/recipe')->middleware('auth')->group(function () {
    Route::get('/', [RecipeController::class, 'create'])->name('showForm');
    Route::post('/', [RecipeController::class, 'store'])->name('addrecipe');
    Route::delete('/{recipe}', [RecipeController::class, 'destroy'])
        ->middleware('action:recipe.delete,recipe')->name('destroyRecipe');
    Route::get('/form/{id}', [RecipeController::class, 'edit'])->name('showEditingFormForRecipe');
    Route::put('/{id}', [RecipeController::class, 'update'])->name('updatingRecipe');
});

Route::prefix('/category')->middleware(['auth', 'permission:category.create'])->group(function () {
    Route::get('/', [CategoryController::class, 'create'])->name('create-category');
    Route::post('/', [CategoryController::class, 'store'])->name('add-category');
});

Route::post('/favorite', [FavoriteController::class, 'store'])->middleware('auth')->name('favorite');

Route::get('/rated', [RatingController::class, 'index'])->name('rated');
Route::prefix('/rated')->middleware('auth')->group(function () {
    Route::get('/{id}', [RatingController::class, 'show'])->name('showRating');
    Route::post('/', [RatingController::class, 'store'])->name('storeRating');
});

Route::get('/review/{id}', [ReviewController::class, 'show'])->name('recipeReview');
Route::prefix('/review')->middleware('auth')->group(function () {
    Route::post('/', [ReviewController::class, 'store'])->name('createReview');
    Route::delete('/{id}', [ReviewController::class, 'destroy'])
        ->middleware('action:review.delete,id')->name('destroyReview');
});

Auth::routes(['confirm' => false, 'verify' => false]);

// Second step of the login, and the page to turn it on or off
Route::middleware('guest')->group(function () {
    Route::get('/login/code', [TwoFactorController::class, 'showCode'])->name('two-factor.code');
    Route::post('/login/code', [TwoFactorController::class, 'checkCode']);
});
Route::prefix('/two-factor')->middleware('auth')->group(function () {
    Route::get('/', [TwoFactorController::class, 'settings'])->name('two-factor.settings');
    Route::post('/', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
    Route::delete('/', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'permission:dashboard.view'])->name('dashboard');

Route::prefix('/admin')->middleware('auth')->group(function () {
    Route::get('/users', [AdminController::class, 'users'])->middleware('permission:users.manage')->name('admin.users');
    Route::put('/users/{id}', [AdminController::class, 'updateUser'])
        ->middleware(['permission:users.manage', 'action:user.update,id'])->name('admin.users.update');
    Route::get('/log', [AdminController::class, 'log'])->middleware('permission:audit.view')->name('admin.log');
});
