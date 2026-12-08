@extends('layouts.app')
@section('title', 'Groups')
@section('content')
@php $input = 'tw-border tw-border-gray-300 tw-rounded-lg tw-px-3 tw-py-2 tw-text-sm'; @endphp
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-3xl">
    <div class="tw-flex tw-items-center tw-justify-between tw-mb-3">
        <h1 class="tw-text-lg tw-font-semibold tw-text-gray-800">Group</h1>
        <a href="{{ route('notificationcenter.groups.index') }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-ghost">← Back to Telegram Groups</a>
    </div>

    <form action="{{ route('notificationcenter.directions.store') }}" method="POST"
          class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-p-4 tw-mb-4 tw-flex tw-gap-2 tw-items-end">
        @csrf
        <div class="tw-flex-1">
            <label class="tw-block tw-text-xs tw-text-gray-600">ឈ្មោះ Group ថ្មី</label>
            <input type="text" name="name" value="{{ old('name') }}" maxlength="100" required class="{{ $input }} tw-w-full" placeholder="e.g. មេ / Boss">
            @error('name')<p class="tw-text-xs tw-text-red-500 tw-mt-1">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="tw-dw-btn tw-dw-btn-primary">+ Add</button>
    </form>

    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border">
        <table class="tw-w-full tw-text-sm">
            <thead class="tw-bg-gray-50 tw-border-b">
                <tr>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Name</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Code</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Used by</th>
                    <th class="tw-px-4 tw-py-3 tw-text-right tw-font-medium tw-text-gray-600">Actions</th>
                </tr>
            </thead>
            <tbody class="tw-divide-y">
                @foreach($directions as $code => $row)
                    <tr>
                        <td class="tw-px-4 tw-py-2">
                            <form id="dir-update-{{ $code }}" action="{{ route('notificationcenter.directions.update', $code) }}" method="POST" class="tw-flex tw-gap-2">
                                @csrf @method('PUT')
                                <input type="text" name="name" value="{{ $row['name'] }}" maxlength="100" required class="{{ $input }} tw-w-full">
                            </form>
                        </td>
                        <td class="tw-px-4 tw-py-2">
                            <code class="tw-text-xs tw-bg-gray-100 tw-px-1 tw-py-0.5 tw-rounded">{{ $code }}</code>
                            @if($row['system'])<span class="tw-text-xs tw-text-gray-400"> built-in</span>@endif
                        </td>
                        <td class="tw-px-4 tw-py-2">{{ $usage[$code] ?? 0 }}</td>
                        <td class="tw-px-4 tw-py-2 tw-text-right tw-space-x-1 tw-whitespace-nowrap">
                            <button type="submit" form="dir-update-{{ $code }}" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info">Update</button>
                            @if(! $row['system'])
                                <form action="{{ route('notificationcenter.directions.destroy', $code) }}" method="POST" class="tw-inline"
                                      onsubmit="return confirm('Delete this group?{{ ($usage[$code] ?? 0) ? ' ' . ($usage[$code]) . ' Telegram group(s) will be moved to Both / All.' : '' }}')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error">Delete</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="tw-text-xs tw-text-gray-400 tw-mt-2">
        From Channel / To Channel are used by Stock Transfer routing: they can be renamed but not deleted.
    </p>
</div>
@endsection
