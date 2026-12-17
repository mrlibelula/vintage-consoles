<a
    href="{{ route('admin.index') }}"
    wire:navigate
    {{ $attributes->class('inline-flex items-center gap-x-1.5 mb-4 text-xl text-cod-gray-600 dark:text-cod-gray-400 hover:text-rose-700 dark:hover:text-rose-300 transition') }}
>
    <x-pixelarticon name="login" :size="18" class="rotate-180" />
    {{ __('Admin Panel') }}
</a>
