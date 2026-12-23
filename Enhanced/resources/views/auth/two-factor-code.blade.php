@extends('layouts.app')

@section('content')
<div class="container">
    <h4>Enter your code</h4>
    <p>Open the authenticator app on your phone and type the 6 digit code. You can also use one of your recovery codes.</p>
    <form method="POST" action="{{ route('two-factor.code') }}">
        @csrf
        <input type="text" name="code" class="form-control mb-2" maxlength="20" autocomplete="one-time-code" aria-label="Code" required autofocus>
        <button type="submit" class="btn btn-primary">Continue</button>
    </form>
</div>
@endsection
