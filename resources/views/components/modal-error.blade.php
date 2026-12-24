@props(['message' => null])

@if ($message)
    <div role="alert" {{ $attributes->class('bg-red-50 border border-red-200 text-red-700 text-sm rounded-md p-3') }}>
        {{ $message }}
    </div>
@endif
