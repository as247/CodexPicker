@props(['options', 'value'])

<div
    class="relative min-w-0"
    x-data="{
        open: false,
        search: '',
        toggle() {
            this.open = !this.open

            if (this.open) {
                this.search = ''
                this.$nextTick(() => this.$refs.search.focus())
            }
        },
        close() {
            this.open = false
            this.$refs.trigger.focus()
        },
        matches(name) {
            return name.toLocaleLowerCase().includes(this.search.trim().toLocaleLowerCase())
        },
        visibleOptions() {
            return Array.from(this.$refs.options.querySelectorAll('[data-provider-name]'))
                .filter(option => this.matches(option.dataset.providerName))
        },
    }"
    x-on:click.outside="open = false"
    x-on:focusout="if (!$el.contains($event.relatedTarget)) open = false"
    x-on:keydown.escape="if (open) { $event.stopPropagation(); close() }"
>
    <flux:button
        x-ref="trigger"
        x-on:click="toggle()"
        x-bind:aria-expanded="open"
        aria-controls="provider-filter-options"
        icon:trailing="chevron-down"
        class="w-full justify-between! font-normal! dark:border-white/10! dark:bg-white/10! dark:text-zinc-300! dark:hover:bg-white/20!"
    >
        <span class="truncate"><span class="sr-only">Filter by provider: </span>{{ $options->get($value, 'All providers') }}</span>
    </flux:button>

    <div
        id="provider-filter-options"
        x-show="open"
        x-cloak
        class="absolute inset-x-0 top-full z-20 mt-1 space-y-1 rounded-lg border border-zinc-200 bg-white p-1.5 shadow-lg dark:border-zinc-600 dark:bg-zinc-700"
    >
        <flux:input
            x-ref="search"
            x-model="search"
            x-on:keydown.down.prevent="visibleOptions()[0]?.focus()"
            x-on:keydown.enter="if (!$event.isComposing) { $event.preventDefault(); visibleOptions()[0]?.click() }"
            aria-label="Search providers"
            placeholder="Search providers..."
            size="sm"
        />

        <div x-ref="options" class="max-h-40 overflow-y-auto" role="group" aria-label="Providers">
            @foreach (['' => 'All providers'] + $options->all() as $slug => $name)
                <button
                    type="button"
                    data-provider-name="{{ $name }}"
                    data-provider-slug="{{ $slug }}"
                    x-show="matches($el.dataset.providerName)"
                    x-on:click="close(); $wire.$set('providerFilter', $el.dataset.providerSlug)"
                    aria-pressed="{{ (string) $slug === $value ? 'true' : 'false' }}"
                    class="block w-full rounded-md px-2 py-1.5 text-start text-sm break-words hover:bg-zinc-100 focus-visible:bg-zinc-100 aria-pressed:font-semibold dark:hover:bg-white/10 dark:focus-visible:bg-white/10"
                >
                    {{ $name }}
                </button>
            @endforeach
        </div>

        <p x-show="visibleOptions().length === 0" role="status" class="px-2 py-1.5 text-sm text-zinc-500 dark:text-zinc-300">
            No providers found.
        </p>
    </div>
</div>
