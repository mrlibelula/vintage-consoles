<x-container class="mt-6 sm:mt-10">
    <div class="max-w-5xl mx-auto">
        <div class="mb-8">
            <div class="flex items-center gap-x-3">
                <x-pixelarticon
                    name="sliders"
                    :size="32"
                    class="text-cod-gray-900 dark:text-cod-gray-100"
                />
                <h1 class="text-3xl text-cod-gray-900 dark:text-cod-gray-100">Admin Panel</h1>
            </div>
            <p class="mt-2 text-xl text-cod-gray-600 dark:text-cod-gray-400">
                Catalog tools, system controls, and analytics audits in one place.
            </p>
        </div>

        <div class="space-y-8">
            @foreach ($groups as $group)
                <section>
                    <h2 class="mb-3 text-xl text-cod-gray-500 dark:text-cod-gray-400">{{ $group['title'] }}</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach ($group['items'] as $item)
                            <a
                                href="{{ route($item['route']) }}"
                                wire:navigate
                                @click="$dispatch('loader-top-on')"
                                class="group flex flex-col gap-y-2 rounded-lg bg-cod-gray-50 dark:bg-cod-gray-800 shadow px-4 py-4 border border-transparent hover:border-rose-500/40 hover:bg-cod-gray-100 dark:hover:bg-cod-gray-700/60 transition"
                            >
                                <div class="flex items-center gap-x-3">
                                    <span class="inline-flex items-center justify-center rounded-md bg-cod-gray-200/70 dark:bg-cod-gray-900 text-cod-gray-800 dark:text-cod-gray-200 group-hover:text-rose-700 dark:group-hover:text-rose-300 p-2 transition">
                                        <x-pixelarticon :name="$item['icon']" :size="24" />
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-2xl text-cod-gray-900 dark:text-cod-gray-100">{{ $item['title'] }}</div>
                                        <div class="text-base text-cod-gray-500 dark:text-cod-gray-400 tabular-nums">{{ $item['stat'] }}</div>
                                    </div>
                                </div>
                                <p class="text-xl leading-snug text-cod-gray-600 dark:text-cod-gray-400">
                                    {{ $item['description'] }}
                                </p>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    </div>
</x-container>
