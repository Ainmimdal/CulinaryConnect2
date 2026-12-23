@extends('layouts.app')

@section('content')
<div class="container">
    <h4>Security log</h4>
    @if ($broken)
        <div class="alert alert-danger">The log was changed at or before row {{ $broken }}.</div>
    @else
        <div class="alert alert-success">Nobody changed the log.</div>
    @endif
    <table class="table table-sm">
        <thead><tr><th>No</th><th>Time (UTC)</th><th>Event</th><th>User</th><th>IP</th><th>Details</th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
            <tr>
                <td>{{ $row->id }}</td>
                <td class="text-nowrap">{{ $row->created_at }}</td>
                <td>{{ $row->event }}</td>
                <td>{{ $row->user_id }}</td>
                <td>{{ $row->ip }}</td>
                <td class="text-break">{{ $row->details }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    {{ $rows->links('pagination::simple-bootstrap-5') }}
</div>
@endsection
