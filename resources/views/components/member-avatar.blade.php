@props(['user', 'size' => 'md'])
@php
    $sizes = ['sm' => 'size-8 text-xs', 'md' => 'size-11 text-base', 'lg' => 'size-16 text-2xl', 'xl' => 'size-24 text-4xl'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-emerald-100 font-semibold text-emerald-800 ring-2 ring-white dark:bg-emerald-900 dark:text-emerald-100 dark:ring-gray-800 '.($sizes[$size] ?? $sizes['md'])]) }}>
    @if ($user->profile?->profile_picture_path && auth()->user()?->hasVerifiedEmail())
        <img src="{{ route('members.avatar', $user) }}" alt="{{ $user->name }}" class="size-full object-cover" loading="lazy">
    @else
        <span aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($user->name, 0, 1)) }}</span>
        <span class="sr-only">{{ $user->name }}</span>
    @endif
</span>
