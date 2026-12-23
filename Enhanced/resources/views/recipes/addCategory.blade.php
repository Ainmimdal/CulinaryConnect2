@extends('layouts.app')
@section('styles')
{{-- --}}
@endsection
@section('content')
<div class="container">
    <form action="{{route('add-category')}}" method="post">
        @csrf
        @if(session('warning'))
            <div class="alert alert-danger">
                {{ session('warning') }}
            </div>
        @endif
        @if(session('danger'))
        <div class="alert alert-danger">
            {{ session('danger') }}
        </div>
        @endif
        <div class="form-group">
            <label for="name">CategoryName</label>
            <input type="text" class="form-control" id="name" name="categoryName" data-check="text" data-min="2" data-max="40" required>
        </div>
        <button type="submit" class="btn btn-primary mt-3">Submit</button>
    </form>
</div>

@endsection
