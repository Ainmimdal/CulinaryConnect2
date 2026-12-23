@extends('layouts.app')

@section('content')
<div class="container">
    <h4>Two-factor login</h4>
    @if (session('recovery_codes'))
        <div class="alert alert-warning">
            Write these recovery codes down now. They are shown only once, and each one works one time.
            <pre class="mb-0">{{ implode("\n", session('recovery_codes')) }}</pre>
        </div>
    @endif

    @if ($secret === null)
        <p>Two-factor login is <strong>on</strong>. After your password you need a code from your phone.</p>
        <form method="POST" action="{{ route('two-factor.disable') }}">
            @csrf
            @method('DELETE')
            <label for="current_password">Current password</label>
            <input type="password" id="current_password" name="current_password" class="form-control mb-2" autocomplete="current-password" required>
            <button type="submit" class="btn btn-danger">Turn off</button>
        </form>
    @else
        <p>Two-factor login is <strong>off</strong>. To turn it on:</p>
        <ol>
            <li>Open an authenticator app (Google Authenticator, Microsoft Authenticator, Authy).</li>
            <li>Choose "enter a setup key", type any account name, and use this key (time based):
                <br><code class="fs-5">{{ implode(' ', str_split($secret, 4)) }}</code></li>
            <li>Type the 6 digit code that the app shows, and your password.</li>
        </ol>
        <form method="POST" action="{{ route('two-factor.enable') }}">
            @csrf
            <label for="code">Code</label>
            <input type="text" id="code" name="code" class="form-control mb-2" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required>
            <label for="current_password">Current password</label>
            <input type="password" id="current_password" name="current_password" class="form-control mb-2" autocomplete="current-password" required>
            <button type="submit" class="btn btn-primary">Turn on</button>
        </form>
    @endif
</div>
@endsection
