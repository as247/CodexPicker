<x-layouts::app :title="__('AI model providers')">
    @php
        $providers = [
            ['slug' => 'alibaba', 'name' => 'Alibaba', 'mark' => '阿', 'description' => 'Explore the Qwen family and Alibaba Cloud models.', 'accent' => 'bg-orange-50 text-orange-800 dark:bg-orange-400/15 dark:text-orange-300'],
            ['slug' => 'deepseek', 'name' => 'DeepSeek', 'mark' => '深', 'description' => 'Find models built for code and reasoning.', 'accent' => 'bg-sky-50 text-sky-800 dark:bg-sky-400/15 dark:text-sky-300'],
            ['slug' => 'openrouter', 'name' => 'OpenRouter', 'mark' => 'OR', 'description' => 'Compare models from a broad network of providers.', 'accent' => 'bg-violet-50 text-violet-800 dark:bg-violet-400/15 dark:text-violet-300'],
            ['slug' => 'xiaomi', 'name' => 'Xiaomi', 'mark' => 'mi', 'description' => 'Browse Xiaomi models, pricing, and capabilities.', 'accent' => 'bg-rose-50 text-rose-800 dark:bg-rose-400/15 dark:text-rose-300'],
            ['slug' => 'zai', 'name' => 'Z.ai', 'mark' => 'Z', 'description' => 'Discover GLM models from Z.ai.', 'accent' => 'bg-emerald-50 text-emerald-800 dark:bg-emerald-400/15 dark:text-emerald-300'],
        ];
    @endphp

    <div class="space-y-10 sm:space-y-12">
        <section aria-labelledby="home-title" class="home-hero relative isolate overflow-hidden rounded-3xl border border-cyan-950/10 bg-white px-5 py-12 text-center sm:px-10 sm:py-16 lg:py-[4.5rem] dark:border-white/10 dark:bg-[#12171e]">
            <div class="mx-auto max-w-3xl">
                <h1 id="home-title" class="text-4xl leading-[1.05] font-semibold tracking-[-0.045em] text-slate-950 sm:text-6xl lg:text-7xl dark:text-white">
                    Find the right model.
                    <span class="mt-1 block text-cyan-800 dark:text-cyan-300">Make it yours.</span>
                </h1>

                <p class="mx-auto mt-5 max-w-lg text-balance text-base leading-relaxed text-slate-600 sm:mt-6 sm:text-lg dark:text-slate-300">
                    Compare AI models across providers and build your Codex configuration.
                </p>

                <div class="mx-auto mt-7 flex max-w-xs flex-col justify-center gap-3 sm:mt-8 sm:max-w-none sm:flex-row">
                    <a href="{{ route('providers') }}" wire:navigate class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-cyan-800 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-cyan-900 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-cyan-700 dark:bg-cyan-300 dark:text-slate-950 dark:hover:bg-cyan-200 dark:focus-visible:outline-cyan-300">
                        <flux:icon name="squares-2x2" variant="micro" class="size-4" />
                        Explore providers
                    </a>
                    <a href="#featured-providers" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition-colors hover:border-cyan-700/35 hover:text-cyan-800 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-cyan-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:hover:border-cyan-300/60 dark:hover:text-cyan-200 dark:focus-visible:outline-cyan-300">
                        Featured providers <flux:icon name="arrow-down" variant="micro" class="size-4" />
                    </a>
                </div>
            </div>
        </section>

        <section id="featured-providers" aria-labelledby="featured-providers-title" class="scroll-mt-6">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-x-5 gap-y-2 sm:mb-5">
                <h2 id="featured-providers-title" class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-white">Featured providers</h2>
                <a href="{{ route('providers') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 rounded-sm text-sm font-semibold text-cyan-800 hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-cyan-700 dark:text-cyan-300 dark:focus-visible:outline-cyan-300">
                    View all providers <flux:icon name="arrow-right" variant="micro" class="size-4" />
                </a>
            </div>

            <ul class="grid gap-3 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-5">
                @foreach ($providers as $provider)
                    <li>
                        <a href="{{ route('provider', ['slug' => $provider['slug']]) }}" wire:navigate class="group grid h-full grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/5 transition-colors hover:border-cyan-700/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cyan-700 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-y-3 sm:p-5 dark:border-white/10 dark:bg-[#171c23] dark:hover:border-cyan-300/55 dark:focus-visible:outline-cyan-300">
                            <span aria-hidden="true" class="flex size-10 items-center justify-center rounded-xl text-sm font-semibold {{ $provider['accent'] }}">
                                {{ $provider['mark'] }}
                            </span>
                            <div class="sm:col-span-2 sm:row-start-2">
                                <h3 class="text-base font-semibold text-slate-950 dark:text-white">{{ $provider['name'] }}</h3>
                                <p class="mt-1 text-sm leading-5 text-slate-600 dark:text-slate-300">{{ $provider['description'] }}</p>
                            </div>
                            <flux:icon name="arrow-up-right" variant="micro" class="size-4 self-center text-slate-500 transition-colors group-hover:text-cyan-800 sm:col-start-2 sm:row-start-1 dark:text-slate-400 dark:group-hover:text-cyan-300" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-layouts::app>
