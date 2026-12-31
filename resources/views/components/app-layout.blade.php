@props(['title' => config('app.name'), 'breadcrumbs' => null])
<x-layouts.app :title="$title" :breadcrumbs="$breadcrumbs">
    {{ $slot }}
</x-layouts.app>
