<div class="space-y-6">
        <flux:heading size="xl">AI Providers</flux:heading>

        <flux:input
            wire:model.live.debounce.300ms="search"
            type="search"
            placeholder="Search by provider name..."
        />

        @if ($providers->total() === 0)
            <div role="status" class="space-y-3 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center dark:border-white/15 dark:bg-[#171c23]">
                <flux:heading size="md">{{ __('No providers found') }}</flux:heading>
                <flux:subheading>
                    @if ($search !== '')
                        {{ __('No providers match ":search". Try a different search term.', ['search' => $search]) }}
                    @else
                        {{ __('No providers are available yet.') }}
                    @endif
                </flux:subheading>
                @if ($search !== '')
                    <flux:button wire:click="clearFilters" size="sm">{{ __('Clear search') }}</flux:button>
                @endif
            </div>
        @else
        <flux:table :paginate="$providers">
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortField === 'name'" :direction="$sortDirection" wire:click="sortBy('name')">Provider</flux:table.column>
                <flux:table.column sortable :sorted="$sortField === 'models_count'" :direction="$sortDirection" wire:click="sortBy('models_count')">Models</flux:table.column>
                <flux:table.column>API</flux:table.column>
                <flux:table.column>Docs</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($providers as $provider)
                    <flux:table.row :key="$provider->id">
                        <flux:table.cell><flux:link :href="route('provider',['slug'=>$provider->slug])">{{ $provider->name }}</flux:link></flux:table.cell>
                        <flux:table.cell>{{ $provider->models_count }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($provider->api)
                                <div class="flex items-center">
                                    <flux:input variant="filled" size="sm" value="{{$provider->api}}" readonly copyable />
                                </div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($provider->doc)
                                <flux:link href="{{ $provider->doc }}" target="_blank">Docs</flux:link>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
        @endif
    </div>
