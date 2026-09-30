@extends('layouts.app')

@section('title', $keyType->code)

@section('content')
    <p><a href="{{ route('admin.key-types.index') }}">← Key types</a></p>
    <h1><code>{{ $keyType->code }}</code></h1>
    <p>{{ $keyType->is_active ? 'Active.' : 'Retired.' }}</p>

    <form method="POST" action="{{ route('admin.key-types.update', $keyType) }}">
        @csrf
        @method('PATCH')
        @include('admin.partials.field', ['name' => 'name', 'label' => 'Name', 'value' => old('name', $keyType->name), 'required' => true])
        @include('admin.partials.field', ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'value' => old('description', $keyType->description)])
        <button type="submit">Save</button>
    </form>

    <div>
        @if ($keyType->is_active)
            <form class="inline" method="POST" action="{{ route('admin.key-types.update', $keyType) }}"
                  onsubmit="return confirm(@js('Retire this type? Numbers of this type will stop being issued in every project.'))">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_active" value="0">
                <button type="submit">Retire</button>
            </form>
        @else
            <form class="inline" method="POST" action="{{ route('admin.key-types.update', $keyType) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_active" value="1">
                <button type="submit">Reactivate</button>
            </form>
        @endif
    </div>
    @include('admin.partials.error', ['field' => 'is_active'])
@endsection
