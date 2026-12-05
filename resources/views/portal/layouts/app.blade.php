<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <title>@yield('title', 'Komšije')</title>
        <script>
            try {
                if (localStorage.getItem('komsije-theme') === 'dark') {
                    document.documentElement.dataset.theme = 'dark';
                }
            } catch (error) {}
        </script>
        @include('partials.pwa-head')
        <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-[var(--komsije-background)] font-sans text-slate-900 antialiased overscroll-y-none">
        <a href="#main-content" class="komsije-skip-link">{{ __('Skip to main content') }}</a>
        @php
            $user = auth()->user();
            $currentRoute = request()->route()?->getName();
            $canCreateTicket = $currentBuilding !== null && $user?->can('create', [App\Models\Ticket::class, $currentBuilding]);
            $showQuickReportCta = $canCreateTicket && ! in_array($currentRoute, ['portal.tickets.create', 'portal.tickets.edit'], true);
            $navItems = [
                ['label' => __('Početna'), 'route' => route('portal.dashboard'), 'icon' => 'home', 'active' => $currentRoute === 'portal.dashboard'],
                ['label' => __('Kvarovi'), 'route' => route('portal.tickets.index'), 'icon' => 'tickets', 'active' => str_starts_with((string) $currentRoute, 'portal.tickets.')],
                ['label' => __('Obaveštenja'), 'route' => route('portal.announcements.index'), 'icon' => 'announcements', 'active' => str_starts_with((string) $currentRoute, 'portal.announcements.')],
                ['label' => __('Profil'), 'route' => route('portal.profile.show'), 'icon' => 'profile', 'active' => str_starts_with((string) $currentRoute, 'portal.profile.')],
            ];
        @endphp

        <div class="relative isolate flex min-h-screen flex-col overflow-x-hidden pb-[calc(env(safe-area-inset-bottom,0px)+7.5rem)] md:pb-0">
            <div class="pointer-events-none absolute inset-x-0 top-0 h-64 bg-[radial-gradient(circle_at_top,rgba(37,99,235,0.16),transparent_58%)]"></div>
            <div class="relative mx-auto flex w-full max-w-7xl flex-1 flex-col px-4 py-4 sm:px-6 lg:px-8">
                <header class="komsije-surface relative z-40 mb-6 rounded-[2rem] px-4 py-4 sm:px-6 sm:py-5">
                    <div class="flex flex-col gap-4">
                        <div class="flex items-start justify-between gap-3">
                            <a href="{{ route('portal.dashboard') }}" class="flex min-w-0 items-center gap-3">
                                <img src="{{ asset('icons/logo-icon-v3.svg') }}" alt="" class="h-10 w-10 shrink-0 rounded-2xl" width="40" height="40">
                                <span class="min-w-0">
                                    <span class="block truncate text-xl font-semibold text-[var(--komsije-dark)]">Komšije</span>
                                    <span class="block text-sm text-slate-500">{{ __('Sve u vezi zgrade, na jednom mestu.') }}</span>
                                </span>
                            </a>

                            <div class="flex items-center gap-2 sm:gap-3">
                                <div class="relative" data-notification-center>
                                    <button
                                        type="button"
                                        data-notification-toggle
                                        class="komsije-pill relative inline-flex h-11 w-11 items-center justify-center rounded-2xl text-slate-600 transition hover:border-blue-200 hover:text-[var(--komsije-primary)]"
                                        aria-haspopup="dialog"
                                        aria-expanded="false"
                                        aria-label="{{ __('Notifikacije') }}"
                                    >
                                        <x-portal.app-icon name="bell" class="h-5 w-5" />
                                        @if (($unreadAnnouncementsCount ?? 0) > 0)
                                            <span class="absolute -right-1 -top-1 inline-flex min-h-5 min-w-5 items-center justify-center rounded-full bg-[var(--komsije-primary)] px-1.5 text-[11px] font-semibold text-white">{{ min($unreadAnnouncementsCount, 9) }}</span>
                                        @endif
                                    </button>

                                    <div
                                        data-notification-panel
                                        data-notifications-url="{{ route('portal.notifications.index') }}"
                                        data-notifications-read-all-url="{{ route('portal.notifications.read-all') }}"
                                        class="absolute right-0 top-full z-40 mt-2 hidden w-80 max-w-[calc(100vw-2rem)] origin-top-right overflow-hidden rounded-2xl border border-[var(--komsije-border)] bg-white opacity-0 shadow-2xl shadow-slate-900/10 ring-1 ring-slate-900/5 transition duration-150 ease-out scale-95"
                                        role="dialog"
                                        aria-label="{{ __('Notifikacije') }}"
                                    >
                                        <div class="flex items-center justify-between gap-2 border-b border-[var(--komsije-border)] px-4 py-3">
                                            <span class="text-sm font-semibold text-[var(--komsije-dark)]">{{ __('Notifikacije') }}</span>
                                            <button
                                                type="button"
                                                data-notification-read-all
                                                class="hidden shrink-0 rounded-lg px-2 py-1 text-xs font-medium text-[var(--komsije-primary)] transition hover:bg-blue-50"
                                            >{{ __('Označi sve kao pročitano') }}</button>
                                        </div>

                                        <div data-notification-scroll class="max-h-96 overflow-y-auto">
                                            <ul data-notification-list class="divide-y divide-[var(--komsije-border)]"></ul>
                                            <p data-notification-empty class="hidden px-4 py-10 text-center text-sm text-slate-500">{{ __('Trenutno nemate novih notifikacija.') }}</p>
                                            <p data-notification-loading class="hidden px-4 py-10 text-center text-sm text-slate-400">{{ __('Učitavanje...') }}</p>
                                        </div>

                                        <div class="border-t border-[var(--komsije-border)] p-2">
                                            <button
                                                type="button"
                                                data-notification-more
                                                class="hidden w-full rounded-xl px-4 py-2 text-sm font-medium text-[var(--komsije-primary)] transition hover:bg-blue-50 disabled:opacity-50"
                                            >{{ __('Prikaži još') }}</button>
                                        </div>
                                    </div>
                                </div>

                                @if ($user?->isSuperAdmin() || $user?->isBuildingAdmin())
                                    <a href="/admin" class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-[var(--komsije-dark)] text-white transition hover:bg-slate-800 sm:hidden" aria-label="{{ __('Admin') }}" title="{{ __('Admin') }}">
                                        <x-portal.app-icon name="admin" class="h-4 w-4" />
                                    </a>

                                    <a href="/admin" class="hidden rounded-2xl bg-[var(--komsije-dark)] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-slate-800 sm:inline-flex">{{ __('Admin') }}</a>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <nav class="hidden items-center gap-2 md:flex">
                                @foreach ($navItems as $item)
                                    <a href="{{ $item['route'] }}" class="inline-flex items-center gap-2 rounded-2xl px-4 py-2.5 text-sm font-medium transition {{ $item['active'] ? 'bg-[var(--komsije-primary)] text-white shadow-lg shadow-blue-600/20' : 'text-slate-600 hover:bg-blue-50 hover:text-[var(--komsije-primary)]' }}">
                                        <x-portal.app-icon :name="$item['icon']" class="h-4 w-4" />
                                        <span>{{ $item['label'] }}</span>
                                    </a>
                                @endforeach
                            </nav>

                            <div class="flex flex-col gap-3 sm:min-w-0 sm:flex-row sm:flex-nowrap sm:items-center sm:justify-end">
                                @if ($accessibleBuildings->isNotEmpty())
                                    <form
                                        method="POST"
                                        action="{{ route('portal.buildings.switch', $currentBuilding ?? $accessibleBuildings->first()) }}"
                                        class="komsije-pill relative flex items-center gap-3 rounded-2xl px-4 py-3 sm:min-w-0 sm:max-w-44 md:max-w-52 xl:max-w-none"
                                        data-building-switcher
                                        data-switch-url-base="{{ url('/portal/buildings') }}"
                                    >
                                        @csrf
                                        <input type="hidden" name="building" value="{{ $currentBuilding?->getKey() }}" data-building-switcher-input>
                                        <div class="flex min-w-0 flex-1 flex-col">
                                            <span class="text-xs font-medium uppercase tracking-[0.22em] text-slate-400">{{ __('Aktivna zgrada') }}</span>
                                            <button
                                                type="button"
                                                class="flex w-full min-w-0 items-center justify-between gap-2 truncate bg-transparent pt-1 text-left text-sm font-medium text-slate-700 outline-none"
                                                data-building-switcher-trigger
                                                aria-haspopup="listbox"
                                                aria-expanded="false"
                                            >
                                                <span class="truncate" data-building-switcher-label>{{ $currentBuilding?->name ?? __('Izaberi zgradu') }}</span>
                                                <x-portal.app-icon name="chevron-down" class="h-4 w-4 shrink-0 text-slate-400" />
                                            </button>
                                        </div>

                                        <div class="absolute left-0 top-full z-30 mt-2 hidden w-72 max-w-[calc(100vw-2rem)] rounded-2xl border border-[var(--komsije-border)] bg-white p-2 shadow-xl" data-building-switcher-panel role="listbox">
                                            <input
                                                type="text"
                                                class="w-full rounded-xl border border-[var(--komsije-border)] bg-slate-50 px-3 py-2 text-sm text-slate-700 outline-none focus:border-blue-300"
                                                placeholder="{{ __('Pretraži zgrade...') }}"
                                                data-building-switcher-search
                                                autocomplete="off"
                                            >
                                            <ul class="mt-2 max-h-64 overflow-y-auto" data-building-switcher-list>
                                                @foreach ($accessibleBuildings as $buildingOption)
                                                    <li
                                                        data-building-switcher-option
                                                        data-value="{{ $buildingOption->getKey() }}"
                                                        data-search="{{ \Illuminate\Support\Str::lower($buildingOption->name) }}"
                                                        class="cursor-pointer truncate rounded-xl px-3 py-2 text-sm font-medium text-slate-700 hover:bg-blue-50 hover:text-[var(--komsije-primary)] {{ $currentBuilding?->is($buildingOption) ? 'bg-blue-50 text-[var(--komsije-primary)]' : '' }}"
                                                        role="option"
                                                        @selected($currentBuilding?->is($buildingOption))
                                                    >
                                                        {{ $buildingOption->name }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                            <p class="hidden px-3 py-2 text-sm text-slate-400" data-building-switcher-empty>{{ __('Nema rezultata.') }}</p>
                                        </div>
                                    </form>
                                @endif

                                <a id="profil" href="{{ route('portal.profile.show') }}" class="komsije-pill flex items-center gap-3 rounded-2xl px-4 py-3 transition hover:border-blue-200 hover:text-[var(--komsije-primary)] sm:min-w-0 sm:max-w-44 md:max-w-52 xl:max-w-none">
                                    @if ($user?->profileImageUrl())
                                        <img src="{{ $user->profileImageUrl() }}" alt="{{ $user->name }}" class="h-10 w-10 rounded-2xl object-cover">
                                    @else
                                        <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-slate-100 text-sm font-semibold text-slate-700">{{ \Illuminate\Support\Str::of($user?->name ?? 'K')->trim()->substr(0, 1)->upper() }}</span>
                                    @endif
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-slate-900">{{ $user?->name }}</p>
                                        <p class="truncate text-xs text-slate-500">{{ $currentBuilding?->name ?? __('Nema aktivne zgrade') }}</p>
                                    </div>
                                </a>

                                <div class="flex items-center justify-end gap-2 self-end sm:gap-3 sm:self-auto">
                                    @include('partials.language-switcher', ['compact' => true, 'mobileLabelHidden' => true])

                                    <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                                        @csrf
                                        <button type="submit" class="whitespace-nowrap rounded-2xl border border-[var(--komsije-border)] bg-white px-3 py-2.5 text-xs font-medium text-slate-700 transition hover:border-blue-200 hover:text-[var(--komsije-primary)] sm:px-4 sm:py-3 sm:text-sm">{{ __('Odjava') }}</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </header>

                @if (session('status'))
                    <div class="mb-6 rounded-[1.5rem] border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-900 shadow-sm">
                        {{ session('status') }}
                    </div>
                @endif

                <main id="main-content" class="flex-1">@yield('content')</main>
            </div>

            <x-site-footer />

            @include('partials.install-prompt')

            <nav
                class="fixed inset-x-3 z-30 md:hidden"
                style="bottom: calc(env(safe-area-inset-bottom, 0px) + 0.75rem);"
                aria-label="{{ __('Glavna navigacija') }}"
            >
                @if ($showQuickReportCta)
                    <a
                        href="{{ route('portal.tickets.create') }}"
                        class="absolute left-1/2 -top-7 z-10 flex -translate-x-1/2 flex-col items-center gap-1 text-[11px] font-semibold text-[var(--komsije-primary)] transition active:scale-95"
                        aria-label="{{ __('Prijavi kvar') }}"
                    >
                        <span class="inline-flex h-14 w-14 items-center justify-center rounded-[1.35rem] bg-[var(--komsije-primary)] text-white shadow-[0_20px_36px_-12px_rgba(37,99,235,0.9)] ring-4 ring-[var(--komsije-background)] transition active:shadow-[0_10px_24px_-12px_rgba(37,99,235,0.9)]">
                            <x-portal.app-icon name="plus" class="h-6 w-6" />
                        </span>
                    </a>
                @endif

                <div class="komsije-surface grid {{ $showQuickReportCta ? 'grid-cols-5 pt-3' : 'grid-cols-4' }} rounded-[1.75rem] px-2 py-2 backdrop-blur supports-[backdrop-filter]:bg-white/85">
                    @foreach ($navItems as $index => $item)
                        @if ($showQuickReportCta && $index === 2)
                            <span aria-hidden="true" class="pointer-events-none"></span>
                        @endif

                        <a
                            href="{{ $item['route'] }}"
                            @if ($item['active']) aria-current="page" @endif
                            class="relative flex min-h-[3.25rem] flex-col items-center justify-center gap-1 rounded-2xl px-1 py-2 text-[11px] font-medium transition active:scale-95 {{ $item['active'] ? 'bg-blue-50 text-[var(--komsije-primary)]' : 'text-slate-500 hover:text-[var(--komsije-primary)]' }}"
                        >
                            <x-portal.app-icon :name="$item['icon']" class="h-5 w-5 shrink-0" />
                            <span class="max-w-full truncate">{{ $item['label'] }}</span>
                            @if ($item['icon'] === 'announcements' && ($unreadAnnouncementsCount ?? 0) > 0)
                                <span class="absolute right-2 top-1 inline-flex min-h-[1.125rem] min-w-[1.125rem] items-center justify-center rounded-full bg-[var(--komsije-primary)] px-1 text-[10px] font-semibold leading-none text-white ring-2 ring-white">
                                    {{ min($unreadAnnouncementsCount, 9) }}{{ $unreadAnnouncementsCount > 9 ? '+' : '' }}
                                </span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </nav>
        </div>

        <div
            data-lightbox
            class="fixed inset-0 z-[60] hidden items-center justify-center bg-black/90 p-4"
            role="dialog"
            aria-modal="true"
            aria-label="{{ __('Image preview') }}"
        >
            <button
                type="button"
                data-lightbox-close
                class="absolute right-4 top-4 z-10 inline-flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-white backdrop-blur transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                style="top: calc(env(safe-area-inset-top, 0px) + 1rem);"
                aria-label="{{ __('Close') }}"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>

            <button
                type="button"
                data-lightbox-prev
                class="absolute left-3 top-1/2 z-10 hidden -translate-y-1/2 items-center justify-center rounded-full bg-white/10 p-3 text-white backdrop-blur transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                aria-label="{{ __('Previous image') }}"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6"><polyline points="15 18 9 12 15 6"/></svg>
            </button>

            <button
                type="button"
                data-lightbox-next
                class="absolute right-3 top-1/2 z-10 hidden -translate-y-1/2 items-center justify-center rounded-full bg-white/10 p-3 text-white backdrop-blur transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                aria-label="{{ __('Next image') }}"
            >
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6"><polyline points="9 18 15 12 9 6"/></svg>
            </button>

            <figure class="flex max-h-full max-w-full flex-col items-center justify-center gap-3">
                <img data-lightbox-image src="" alt="" class="max-h-[85vh] max-w-full select-none object-contain">
                <figcaption data-lightbox-caption class="max-w-full truncate text-center text-sm text-white/80"></figcaption>
            </figure>
        </div>

        <div
            data-pdf-preview
            class="fixed inset-0 z-[60] hidden flex-col bg-slate-950/95 backdrop-blur"
            role="dialog"
            aria-modal="true"
            aria-label="{{ __('Pregled dokumenta') }}"
        >
            <div
                class="flex items-center justify-between gap-3 border-b border-white/10 px-4 py-3 text-white"
                style="padding-top: calc(env(safe-area-inset-top, 0px) + 0.75rem);"
            >
                <p data-pdf-preview-title class="min-w-0 flex-1 truncate text-sm font-medium"></p>
                <a
                    data-pdf-preview-download
                    data-portal-download
                    href="#"
                    download
                    class="hidden rounded-full bg-white/10 px-3 py-2 text-xs font-semibold uppercase tracking-[0.16em] text-white transition hover:bg-white/20 sm:inline-flex"
                >
                    {{ __('Preuzmi') }}
                </a>
                <button
                    type="button"
                    data-pdf-preview-close
                    class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                    aria-label="{{ __('Close') }}"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="relative flex-1 bg-slate-900">
                <iframe
                    data-pdf-preview-frame
                    src="about:blank"
                    title="{{ __('Pregled dokumenta') }}"
                    class="absolute inset-0 h-full w-full border-0 bg-white"
                ></iframe>
            </div>
        </div>
    </body>
</html>