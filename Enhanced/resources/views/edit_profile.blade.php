@extends('layouts.app')
@section('styles')
{{-- --}}
@endsection
@section('content')
<div class="container">
    <form action="{{ route('updateprofile', ['id' => $user->id]) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @if(session('success'))
            <div class="alert alert-success">
                {{ session('success') }}
            </div>
        @endif
    
        <div class="form-group">
            <label for="name">Name</label>
            <input type="text" class="form-control" id="name" name="name" data-check="name" value="{{ old('name', $user->name) }}" required>
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email" data-check="email" value="{{ old('email', $user->email) }}" required>
        </div>
        <div class="form-group mt-3 mb-2">
            <label for="image">Profile picture</label>
            <input type="file" class="form-control" id="image" name="image" accept=".jpg,.jpeg,.png,.gif" data-check="image">
        </div>
        <div class="form-group">
            <label for="current_password">Current password (only needed if you change the email)</label>
            <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-primary mt-2">Save Profile</button>
    </form>
    <hr>
    <form action="{{ route('updateprofilePrivacy', ['id' => $user->id]) }}" method="POST">
        @csrf
        @actionToken('password.change', $user->id)
        @if(session('successPassword'))
            <div class="alert alert-success">
                {{ session('successPassword') }}
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">
                {{ session('error') }}
            </div>
        @endif
        <div class="form-group">
            <label for="old">Old Password</label>
            <input type="password" class="form-control" id="old" name="old" autocomplete="current-password" required>
        </div>
        <div class="form-group">
            <label for="new">New Password</label>
            <input type="password" class="form-control" id="new" name="new" data-check="password" autocomplete="new-password" required>
        </div>
        <div class="form-group">
            <label for="new_confirmation">New Password again</label>
            <input type="password" class="form-control" id="new_confirmation" name="new_confirmation" data-check="same" data-same="new" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-primary mt-2">Save Password</button>
    </form>
</div>

@endsection
