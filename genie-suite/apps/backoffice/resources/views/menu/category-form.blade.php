@extends('layouts.app')

@php($isEdit = $category->exists)

@section('title', ($isEdit ? 'Edit category' : 'New category').' — Genie Portal')
@section('heading', $isEdit ? 'Edit category' : 'New category')

@section('content')
    <div class="pw">
        <a href="{{ route('portal.menus.show', $menu->id) }}" class="mb-6 inline-flex items-center gap-1 text-sm font-medium text-slate-500 transition hover:text-slate-900">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.832 10l3.938 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02z" clip-rule="evenodd"/></svg>
            Back to {{ $menu->name }}
        </a>

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ $isEdit ? route('portal.menus.categories.update', [$menu->id, $category->id]) : route('portal.menus.categories.store', $menu->id) }}"
              enctype="multipart/form-data" class="pw-cols rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            @csrf
            @if ($isEdit) @method('PUT') @endif

            <div>
                <label for="name" class="block text-sm font-medium text-slate-700">Category name</label>
                <input id="name" name="name" value="{{ old('name', $category->name) }}" required
                       class="mt-2 block w-full rounded-xl border border-slate-200 px-4 py-2.5 shadow-sm focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30"
                       placeholder="Mains">
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <div>
                    <label for="image_active" class="block text-sm font-medium text-slate-700">Active image</label>
                    @if ($category->image_active)<img src="{{ \Illuminate\Support\Facades\Storage::url($category->image_active) }}" class="mt-2 h-16 w-16 rounded-lg object-cover">@endif
                    <input id="image_active" name="image_active" type="file" accept="image/*"
                           class="mt-2 block w-full text-sm text-slate-600 file:mr-3 file:rounded-full file:border-0 file:bg-genie-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-genie-700 hover:file:bg-genie-100">
                </div>
                <div>
                    <label for="image_inactive" class="block text-sm font-medium text-slate-700">Inactive image</label>
                    @if ($category->image_inactive)<img src="{{ \Illuminate\Support\Facades\Storage::url($category->image_inactive) }}" class="mt-2 h-16 w-16 rounded-lg object-cover">@endif
                    <input id="image_inactive" name="image_inactive" type="file" accept="image/*"
                           class="mt-2 block w-full text-sm text-slate-600 file:mr-3 file:rounded-full file:border-0 file:bg-genie-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-genie-700 hover:file:bg-genie-100">
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="status" value="1" @checked(old('status', $category->status ?? true)) class="h-4 w-4 rounded border-slate-300 text-genie-600 focus:ring-genie-500">
                Active
            </label>

            <div class="pw-span flex items-center justify-between">
                @if ($isEdit)
                    <button form="delete-category" class="text-sm font-medium text-red-600 hover:text-red-700">Delete category</button>
                @else<span></span>@endif
                <button type="submit" class="inline-flex items-center justify-center rounded-full bg-genie-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm shadow-genie-600/30 transition hover:bg-genie-700">
                    {{ $isEdit ? 'Save category' : 'Create category' }}
                </button>
            </div>
        </form>

        @if ($isEdit)
            <form id="delete-category" method="POST" action="{{ route('portal.menus.categories.destroy', [$menu->id, $category->id]) }}" class="hidden" onsubmit="return confirm('Delete this category and its items?');">
                @csrf @method('DELETE')
            </form>
        @endif
    </div>
@endsection
