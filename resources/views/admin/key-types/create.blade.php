@extends('layouts.app')

@section('title', 'New key type')

@section('content')
    <p><a href="{{ route('admin.key-types.index') }}">← Key types</a></p>
    <h1>New key type</h1>
    <p class="muted">The code never changes after the type is created.</p>

    <form method="POST" action="{{ route('admin.key-types.store') }}">
        @csrf
        @include('admin.partials.field', ['name' => 'code', 'label' => 'Code, for example RFC', 'value' => old('code'), 'required' => true])
        @include('admin.partials.field', ['name' => 'name', 'label' => 'Name', 'value' => old('name'), 'required' => true])
        @include('admin.partials.field', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'value' => old('description')])
        <button type="submit">Create</button>
    </form>
@endsection
