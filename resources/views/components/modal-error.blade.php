@props(['message' => null])

@if ($message)
    <div role="alert" {{ $attributes->class('rounded-xl bg-danger-50 text-danger-700 text-sm ring-1 ring-inset ring-danger-200 p-3') }}>
        {{ $message }}
    </div>
@endif
