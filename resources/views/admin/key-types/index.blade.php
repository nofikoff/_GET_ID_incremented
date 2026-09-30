@extends('layouts.app')

@section('title', 'Key types')

@section('content')
    <h1>Key types</h1>
    <p><a class="button" href="{{ route('admin.key-types.create') }}">New type</a></p>

    @if ($keyTypes->isEmpty())
        <p class="muted">No types yet.</p>
    @else
        <table>
            <thead>
            <tr><th>Code</th><th>Name</th><th>Status</th></tr>
            </thead>
            <tbody>
            @foreach ($keyTypes as $keyType)
                <tr>
                    <td><a href="{{ route('admin.key-types.edit', $keyType) }}"><code>{{ $keyType->code }}</code></a></td>
                    <td>{{ $keyType->name }}</td>
                    <td>{{ $keyType->is_active ? 'active' : 'retired' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
