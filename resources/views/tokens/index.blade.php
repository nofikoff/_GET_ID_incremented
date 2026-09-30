@extends('layouts.app')

@section('title', 'Tokens')

@section('content')
    <h1>Access tokens</h1>

    @if (session('plainTextToken'))
        <div class="notice">
            <p><strong>New token.</strong> Copy it now — it will not be shown again.</p>
            <pre>{{ session('plainTextToken') }}</pre>
            <p>Connect Claude Code:</p>
            @include('partials.mcp-connect-command', ['token' => session('plainTextToken')])
        </div>
    @endif

    <form method="POST" action="{{ route('tokens.store') }}">
        @csrf
        <p>
            <label>Token name, for example the machine it will live on:
                <input type="text" name="name" value="{{ old('name') }}" maxlength="255" required>
            </label>
            <button type="submit">Create</button>
        </p>
        @error('name')
            <p class="error">{{ $message }}</p>
        @enderror
    </form>

    @if ($tokens->isEmpty())
        <p class="muted">No tokens yet.</p>
    @else
        <table>
            <thead>
            <tr><th>Name</th><th>Created</th><th>Last used</th><th></th></tr>
            </thead>
            <tbody>
            @foreach ($tokens as $token)
                <tr>
                    <td>{{ $token->name }}</td>
                    <td>{{ $token->created_at?->format('Y-m-d H:i') }}</td>
                    <td>{{ $token->last_used_at?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td>
                        <form method="POST" action="{{ route('tokens.destroy', $token->id) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit">Revoke</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
