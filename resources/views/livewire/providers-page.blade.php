<div class="space-y-6">
        <flux:heading size="xl">AI Providers</flux:heading>

        <flux:input
            wire:model.live.debounce.300ms="search"
            type="search"
            placeholder="Search by provider name..."
        />

        <flux:table :paginate="$providers">
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortField === 'name'" :direction="$sortDirection" wire:click="sortBy('name')">Provider</flux:table.column>
                <flux:table.column sortable :sorted="$sortField === 'models_count'" :direction="$sortDirection" wire:click="sortBy('models_count')">Models</flux:table.column>
                <flux:table.column>Api</flux:table.column>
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
    </div>
