@extends('layouts.app')

@section('title', 'New project')

@section('content')
    <p><a href="{{ route('admin.projects.index') }}">← Projects</a></p>
    <h1>New project</h1>
    <p class="muted">The project key is derived from the repository URL and never changes after the project is created.</p>

    <form method="POST" action="{{ route('admin.projects.store') }}">
        @csrf
        @include('admin.partials.field', ['name' => 'repo_url', 'label' => 'Repository URL, for example git@gitlab.cas.ai:team/backend.git', 'value' => old('repo_url'), 'required' => true])
        @include('admin.partials.field', ['name' => 'name', 'label' => 'Name', 'value' => old('name'), 'required' => true])
        @include('admin.partials.field', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'value' => old('description')])
        <p>
            <input type="hidden" name="is_private" value="0">
            <label><input type="checkbox" name="is_private" value="1" @checked(old('is_private'))> Private</label>
            @include('admin.partials.privacy-hint')
        </p>
        @include('admin.partials.error', ['field' => 'is_private'])
        <button type="submit">Create</button>
    </form>
@endsection
