@extends('layouts.app')

@section('content')
<div class="container">
    <h4>Users and roles</h4>
    <table class="table">
        <thead><tr><th>Name</th><th>Email</th><th>Two-factor</th><th>Role</th></tr></thead>
        <tbody>
            @foreach ($users as $user)
            <tr>
                <td>{{ $user->name }}</td>
                <td>{{ $user->email }}</td>
                <td>{{ $user->hasTwoFactor() ? 'on' : 'off' }}</td>
                <td>
                    @if ($user->id === auth()->id())
                        {{ $user->role }} (you)
                    @else
                    <form method="POST" action="{{ route('admin.users.update', ['id' => $user->id]) }}" class="d-flex gap-2 align-items-center">
                        @csrf
                        @method('PUT')
                        @actionToken('user.update', $user->id)
                        <select name="role" class="form-select form-select-sm" aria-label="Role of {{ $user->name }}">
                            @foreach ($roles as $role)
                            <option value="{{ $role }}" {{ $user->role === $role ? 'selected' : '' }}>{{ $role }}</option>
                            @endforeach
                        </select>
                        <label class="text-nowrap"><input type="checkbox" name="suspended" value="1" {{ $user->suspended_at ? 'checked' : '' }}> suspended</label>
                        <input type="password" name="current_password" class="form-control form-control-sm" placeholder="Your password" aria-label="Your password" autocomplete="current-password" required>
                        <button type="submit" class="btn btn-sm btn-primary">Save</button>
                    </form>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    {{ $users->links('pagination::simple-bootstrap-5') }}
</div>
@endsection
