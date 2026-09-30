@extends('layouts.app')

@section('title', $project->key)

@section('content')
    @php
        // Old input belongs to the types form only when it came from it: a refused rename carries none, and must not uncheck every type.
        $typesSent = is_array(old('types'));
        // FR-006: a project with no project_key_type rows yet has no real state to show, so every active type starts checked.
        $noPairsYet = $pairs->isEmpty();
    @endphp

    <p><a href="{{ route('admin.projects.index') }}">← Projects</a></p>
    <h1><code>{{ $project->key }}</code></h1>

    <table>
        <tbody>
        <tr><th>Repository URL</th><td><code>{{ $project->repo_url }}</code></td></tr>
        <tr>
            <th>Status</th>
            <td>
                {{ $project->is_active ? 'active' : 'retired' }}
                @if ($project->is_private) <span class="badge">private</span> @endif
            </td>
        </tr>
        <tr><th>Created</th><td>{{ $project->created_at?->format('Y-m-d H:i') }}</td></tr>
        </tbody>
    </table>

    <h2>Details</h2>
    <form method="POST" action="{{ route('admin.projects.update', $project) }}">
        @csrf
        @method('PATCH')
        @include('admin.partials.field', ['name' => 'name', 'label' => 'Name', 'value' => old('name', $project->name), 'required' => true])
        @include('admin.partials.field', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'value' => old('description', $project->description)])
        <button type="submit">Save</button>
    </form>

    <div>
        @if ($project->is_active)
            <form class="inline" method="POST" action="{{ route('admin.projects.update', $project) }}"
                  onsubmit="return confirm(@js('Retire this project? Numbers will stop being issued for all of its types.'))">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_active" value="0">
                <button type="submit">Retire</button>
            </form>
        @else
            <form class="inline" method="POST" action="{{ route('admin.projects.update', $project) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_active" value="1">
                <button type="submit">Reactivate</button>
            </form>
        @endif
    </div>
    @include('admin.partials.error', ['field' => 'is_active'])

    @can('setPrivacy', $project)
        <div>
            <form class="inline" method="POST" action="{{ route('admin.projects.update', $project) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_private" value="{{ $project->is_private ? 0 : 1 }}">
                <button type="submit">{{ $project->is_private ? 'Make public' : 'Make private' }}</button>
            </form>
            @include('admin.partials.privacy-hint')
        </div>
    @endcan
    @include('admin.partials.error', ['field' => 'is_private'])

    <h2>Key types</h2>
    @if ($keyTypes->isEmpty() && $retiredPairs->isEmpty())
        <p class="muted">No active types: create them in the <a href="{{ route('admin.key-types.index') }}">key type registry</a>.</p>
    @else
        <p class="muted">Checked types issue numbers in the project; unchecked ones are disabled and keep their counter. An empty new existing number keeps the current one.</p>

        <form id="project-key-types" method="POST" action="{{ route('admin.projects.key-types.update', $project) }}">
            @csrf
            @method('PUT')
            <table>
                <thead>
                <tr><th>Type</th><th>Name</th><th>Existing number</th><th>New existing number</th><th>Last issued</th><th>Next</th></tr>
                </thead>
                <tbody>
                @foreach ($keyTypes as $keyType)
                    @php($pair = $pairs->get($keyType->id))
                    <tr>
                        <td>
                            <label>
                                <input type="checkbox" name="types[{{ $keyType->code }}][enabled]" value="1" @checked($typesSent ? old("types.{$keyType->code}.enabled") : ($noPairsYet || $pair?->is_enabled)) @if ($pair?->is_enabled) data-enabled-code="{{ $keyType->code }}" @endif>
                                <code>{{ $keyType->code }}</code>
                            </label>
                            @include('admin.partials.error', ['field' => "types.{$keyType->code}.enabled"])
                        </td>
                        <td>{{ $keyType->name }}</td>
                        <td>{{ $pair?->seed_sequence ?? 0 }}</td>
                        <td>
                            <input type="number" name="types[{{ $keyType->code }}][seed_sequence]" value="{{ $typesSent ? old("types.{$keyType->code}.seed_sequence") : '' }}" min="0" placeholder="keep">
                            @include('admin.partials.error', ['field' => "types.{$keyType->code}.seed_sequence"])
                        </td>
                        <td>{{ $pair?->last_sequence ?? 0 }}</td>
                        <td>{{ $pair?->nextSequence() ?? 1 }}</td>
                    </tr>
                @endforeach
                @foreach ($retiredPairs as $pair)
                    <tr class="muted">
                        <td><code data-enabled-code="{{ $pair->keyType->code }}">{{ $pair->keyType->code }}</code></td>
                        <td>{{ $pair->keyType->name }} — retired, will be disabled on save</td>
                        <td>{{ $pair->seed_sequence }}</td>
                        <td></td>
                        <td>{{ $pair->last_sequence }}</td>
                        <td>{{ $pair->nextSequence() }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @include('admin.partials.error', ['field' => 'types'])
            <button type="submit">Save the type set</button>
        </form>
        @include('admin.partials.confirm-dropped-types', ['form' => 'project-key-types'])
    @endif

    <h2>Issued numbers</h2>
    <section id="issued">
        @forelse ($pairs as $pair)
            @php($identifiers = $issued[$pair->id])
            <h3>
                <code>{{ $pair->keyType->code }}</code> {{ $pair->keyType->name }}
                @if (! $pair->keyType->is_active)
                    <span class="muted">— type retired</span>
                @elseif (! $pair->is_enabled)
                    <span class="muted">— disabled in the project</span>
                @endif
            </h3>
            @include('admin.partials.error', ['field' => "identifiers.{$pair->key_type_id}"])
            @if ($identifiers->isEmpty())
                <p class="muted">No numbers issued.</p>
            @else
                <table>
                    <thead>
                    <tr><th>Type</th><th>Number</th><th>Request key</th><th>Author</th><th>Issued</th><th></th></tr>
                    </thead>
                    <tbody>
                    @foreach ($identifiers as $identifier)
                        <tr>
                            <td><code>{{ $pair->keyType->code }}</code></td>
                            <td>{{ $identifier->sequence_number }}</td>
                            {{-- The theme as the developer passed it to next_id; the document name is the consumer's (spec 004, FR-007). --}}
                            <td>{{ $identifier->name }}</td>
                            <td>{{ $identifier->creator?->email ?? '—' }}</td>
                            <td>{{ $identifier->created_at?->format('Y-m-d H:i') }}</td>
                            <td>
                                {{-- Newest first, so only the first row of the first page is the pair's tail (spec 003, FR-001). --}}
                                @if ($loop->first && $identifiers->onFirstPage())
                                    <form class="inline" method="POST" action="{{ route('admin.projects.identifiers.destroy', [$project, $identifier]) }}"
                                          onsubmit="return confirm(@js("Delete {$pair->keyType->code} {$identifier->sequence_number}? The number may be issued again to another name."))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" title="Delete the last number">×</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                {{ $identifiers->links() }}
            @endif
        @empty
            <p class="muted">No types have been enabled in this project yet.</p>
        @endforelse
    </section>
@endsection
