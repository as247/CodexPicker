<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <title>
        {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
    </title>

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">

    @fonts

    @vite(['resources/css/app.css'])
    @fluxAppearance
</head>
<body class="min-h-screen bg-slate-50 antialiased dark:bg-[#11151b]">
<flux:header container class="border-b border-slate-200 bg-white dark:border-white/10 dark:bg-[#171c23]">
    <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

    <flux:brand :href="route('home')" name="CodexPicker" class="max-sm:me-0!">
        <x-slot name="logo" class="size-6 rounded-full bg-cyan-800 text-white dark:bg-cyan-300 dark:text-slate-950">
            <flux:icon name="rocket-launch" variant="micro" />
        </x-slot>
    </flux:brand>

    <flux:navbar class="-mb-px max-lg:hidden">
        <flux:navbar.item :href="route('home')" :current="request()->routeIs('home')" wire:navigate>
            {{ __('Home') }}
        </flux:navbar.item>
        <flux:navbar.item :href="route('providers')" :current="request()->routeIs('providers')" wire:navigate>
            {{ __('Providers') }}
        </flux:navbar.item>
        <flux:navbar.item :href="route('models')" :current="request()->routeIs('models')" wire:navigate>
            {{ __('Models') }}
        </flux:navbar.item>
    </flux:navbar>

    <flux:spacer />

    <flux:dropdown x-data align="end">
        <flux:button variant="outline" size="sm" square class="rounded-lg!" :aria-label="__('Appearance')">
            <flux:icon.sun variant="mini" class="dark:hidden" />
            <flux:icon.moon variant="mini" class="hidden dark:block" />
        </flux:button>

        <flux:menu>
            <flux:menu.radio.group x-model="$flux.appearance">
                <flux:menu.radio value="light" icon:trailing="sun">{{ __('Light') }}</flux:menu.radio>
                <flux:menu.radio value="dark" icon:trailing="moon">{{ __('Dark') }}</flux:menu.radio>
                <flux:menu.radio value="system" icon:trailing="computer-desktop">{{ __('System') }}</flux:menu.radio>
            </flux:menu.radio.group>
        </flux:menu>
    </flux:dropdown>
</flux:header>

<flux:sidebar sticky collapsible="mobile" class="border-r border-slate-200 bg-white lg:hidden dark:border-white/10 dark:bg-[#171c23]">
    <flux:sidebar.header>
        <flux:brand :href="route('home')" name="CodexPicker">
            <x-slot name="logo" class="size-6 rounded-full bg-cyan-800 text-white dark:bg-cyan-300 dark:text-slate-950">
                <flux:icon name="rocket-launch" variant="micro" />
            </x-slot>
        </flux:brand>

        <flux:sidebar.collapse class="in-data-flux-sidebar-on-desktop:not-in-data-flux-sidebar-collapsed-desktop:-mr-2" />
    </flux:sidebar.header>

    <flux:sidebar.nav>
        <flux:sidebar.item icon="home" :href="route('home')" :current="request()->routeIs('home')" wire:navigate>
            {{ __('Home') }}
        </flux:sidebar.item>
        <flux:sidebar.item icon="squares-2x2" :href="route('providers')" :current="request()->routeIs('providers')" wire:navigate>
            {{ __('Providers') }}
        </flux:sidebar.item>
        <flux:sidebar.item icon="cube" :href="route('models')" :current="request()->routeIs('models')" wire:navigate>
            {{ __('Models') }}
        </flux:sidebar.item>
    </flux:sidebar.nav>

    <flux:sidebar.spacer />
</flux:sidebar>

<flux:main container role="main">
    {{ $slot }}
</flux:main>

<flux:footer container class="border-t border-slate-200 dark:border-white/10">
    <div class="flex flex-col items-center justify-between gap-4 sm:flex-row">
        <p class="text-sm text-slate-600 dark:text-slate-400">
            {{ __(':year :app. All rights reserved.', ['year' => now()->year, 'app' => config('app.name', 'Laravel')]) }}
        </p>

        <flux:navbar>
            <flux:navbar.item :href="route('terms')" :current="request()->routeIs('terms')">{{ __('Terms') }}</flux:navbar.item>
            <flux:navbar.item :href="route('privacy')" :current="request()->routeIs('privacy')">{{ __('Privacy') }}</flux:navbar.item>
        </flux:navbar>
    </div>
</flux:footer>

@persist('toast')
<flux:toast.group>
    <flux:toast />
</flux:toast.group>
@endpersist

@fluxScripts
</body>
</html>
