@extends('layouts.app')

@section('title', 'Log')

@section('content')
    <h1>Request log</h1>

    <form method="GET" action="{{ route('admin.logs.index') }}">
        <p>
            <label>User<br>
                <select name="user_id">
                    <option value="">— any —</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((string) old('user_id', request('user_id')) === (string) $user->id)>
                            {{ $user->email }}@if ($user->deactivated_at) (deactivated) @endif
                        </option>
                    @endforeach
                </select>
            </label>
            @include('admin.partials.error', ['field' => 'user_id'])
        </p>
        <p>
            <label>From<br><input type="date" name="from" value="{{ old('from', request('from')) }}"></label>
            <label>To<br><input type="date" name="to" value="{{ old('to', request('to')) }}"></label>
            @include('admin.partials.error', ['field' => 'to'])
        </p>
        <p>
            <label>Surface<br>
                <select name="surface">
                    <option value="">— any —</option>
                    <option value="rest" @selected(old('surface', request('surface')) === 'rest')>REST</option>
                    <option value="mcp" @selected(old('surface', request('surface')) === 'mcp')>MCP</option>
                </select>
            </label>
            @include('admin.partials.error', ['field' => 'surface'])
        </p>
        <button type="submit">Show</button>
    </form>

    <section id="logs">
        @if ($logs->isEmpty())
            <p class="muted">No entries.</p>
        @else
            <table>
                <thead>
                <tr><th>Date</th><th>User</th><th>Token</th><th>Method</th><th>Path</th><th>Status</th><th>Duration</th><th></th></tr>
                </thead>
                <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td>{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                        <td>{{ $log->user?->email ?? '—' }}</td>
                        <td>{{ $log->token_name ?? '—' }}</td>
                        <td>{{ $log->method }}</td>
                        <td><code>{{ $log->endpoint }}</code></td>
                        <td>{{ $log->status_code }}</td>
                        <td>{{ $log->duration_ms }} ms</td>
                        <td>
                            <details>
                                <summary>Parameters</summary>
                                <pre>{{ json_encode($log->payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                            </details>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            {{ $logs->links() }}
        @endif
    </section>
@endsection
