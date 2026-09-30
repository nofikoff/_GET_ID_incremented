@extends('layouts.app')

@section('title', 'Projects')

@section('content')
    <h1>Projects</h1>
    <p><a class="button" href="{{ route('admin.projects.create') }}">New project</a></p>

    @if ($projects->isEmpty())
        <p class="muted">No projects yet.</p>
    @else
        <table>
            <thead>
            <tr><th>Key</th><th>Name</th><th>Status</th><th>Types: next number</th></tr>
            </thead>
            <tbody>
            @foreach ($projects as $project)
                <tr>
                    <td>
                        <a href="{{ route('admin.projects.show', $project) }}"><code>{{ $project->key }}</code></a>
                        @if ($project->is_private) <span class="badge">private</span> @endif
                    </td>
                    <td>{{ $project->name }}</td>
                    <td>{{ $project->is_active ? 'active' : 'retired' }}</td>
                    <td>
                        @forelse ($project->keyTypes as $keyType)
                            <div @class(['muted' => ! $keyType->pivot->is_enabled || ! $keyType->is_active])>
                                <code>{{ $keyType->code }}</code>: {{ $keyType->pivot->nextSequence() }}
                                @unless ($keyType->pivot->is_enabled) (disabled) @endunless
                            </div>
                        @empty
                            <span class="muted">—</span>
                        @endforelse
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
