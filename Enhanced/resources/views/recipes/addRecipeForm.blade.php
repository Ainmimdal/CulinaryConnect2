@extends('layouts.app')
@section('styles')
<link rel="stylesheet" href="{{ asset('css/home.css') }}">
@endsection
@section('content')
<div class="container">
    <h1>Add a Recipe</h1>
    <form action="{{ route('addrecipe') }}" method="post" enctype="multipart/form-data">
        @csrf
        {{-- Input for the name (required) --}}
        <div class="form-group mb-2">
            <label for="name">Name</label>
            <input type="text" class="form-control" id="name" value="{{ old('name') }}" name="name" data-check="text" data-min="3" data-max="100" required>
        </div>
        {{-- Input for the image of the recipe (required) --}}
        <div class="form-group">
            <label for="image">Image</label>
            <input type="file" class="form-control-file" id="image" name="image" accept=".jpg,.jpeg,.png,.gif" data-check="image" required>
        </div>
        {{-- Input for the ingredients (required) --}}
        <div class="form-group mt-2 mb-3">
            <label for="ingredients">Ingredients</label>
            <textarea class="form-control" id="ingredients" name="ingredients" data-check="text" data-min="3" data-max="2000" rows="3" required>{{ old('ingredients') }}</textarea>
        </div>
        {{-- Input for selecting categories --}}
        <div class="form-group">
            <label for="categories">Categories @permitted('category.create') or <a href="{{ route('create-category') }}">add category</a> @endpermitted </label>
            <select class="form-control" id="categories" name="categories[]" multiple required>
                @foreach($categories as $category)
                <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
            <small class="form-text text-muted">Hold down the Ctrl (windows) / Command (Mac) button to select multiple
                options.</small>
        </div>
        {{-- Input for selecting the cooking time (required) --}}
        <div class="form-group mt-2 mb-2">
            <label for="cooking_time">Cooking Time</label>
            <input type="number" class="form-control" id="cooking_time" value="{{ old('cooking_time') }}" name="cooking_time" min="1" max="1440" data-check="number" required>
        </div>
        {{-- Input for selecting the cuisine type (required) --}}
        <div class="form-group mt-1 mb-2">
            <label for="cuisine_type">Cuisine Type</label>
            <select class="form-control" id="cuisine_type" name="cuisine_type" required>
                <option value="">Select Cuisine Type</option>
                @foreach (config('security.cuisines') as $cuisine)
            <option value="{{ $cuisine }}" {{ old('cuisine_type') === $cuisine ? 'selected' : '' }}>{{ $cuisine }}</option>
            @endforeach
            </select>
        </div>
        {{-- Input for the instructions (required) --}}
        <div class="form-group">
            <label for="instructions">Instructions</label>
            <textarea class="form-control" id="instructions" name="instructions" data-check="text" data-min="10" data-max="5000" rows="5" required>{{ old('instructions') }}</textarea>
        </div>
        {{-- Input for the difficulty level (required) --}}
        <div class="form-group mb-3 mt-1">
            <label for="difficulty">Difficulty Level</label>
            <select class="form-control" id="difficulty" name="difficulty" required>
                <option value="">Select Difficulty Level</option>
                <option value="easy">Easy</option>
                <option value="medium">Medium</option>
                <option value="hard">Hard</option>
            </select>
        </div>
        {{-- Submit button --}}
        <button type="submit" class="btn btn-primary">Submit</button>
    </form>
</div>

@endsection
