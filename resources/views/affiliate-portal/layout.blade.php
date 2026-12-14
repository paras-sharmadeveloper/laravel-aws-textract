{{--
    Affiliate portal shell (design: AffiliatePortal.dc.html). Sidebar items whose screen is not
    built yet show as "Soon" and turn into links as soon as their view exists.
--}}
@php
    $account = auth(\App\Providers\AffiliatePortalServiceProvider::GUARD)->user();
    $icons = [
        'deals' => '<rect x="3" y="4" width="5" height="16" rx="1.5"></rect><rect x="10" y="4" width="5" height="11" rx="1.5"></rect><rect x="17" y="4" width="4" height="7" rx="1.5"></rect>',
        'applications' => '<rect x="4" y="3" width="16" height="18" rx="2"></rect><path d="M8 8h8M8 12h8M8 16h5"></path>',
        'commissions' => '<circle cx="9" cy="9" r="6"></circle><path d="M15.5 9.5a6 6 0 1 1-6 6"></path>',
        'notifications' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"></path><path d="M10 20a2 2 0 0 0 4 0"></path>',
        'call' => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path>',
        'resources' => '<path d="M2 5h7a3 3 0 0 1 3 3v12a2 2 0 0 0-2-2H2z"></path><path d="M22 5h-7a3 3 0 0 0-3 3v12a2 2 0 0 1 2-2h8z"></path>',
        'support' => '<circle cx="12" cy="12" r="9"></circle><circle cx="12" cy="12" r="4"></circle><path d="M5.6 5.6l3.6 3.6M14.8 14.8l3.6 3.6M18.4 5.6l-3.6 3.6M9.2 14.8l-3.6 3.6"></path>',
        'profile' => '<circle cx="12" cy="8" r="4"></circle><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"></path>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><path d="M16 17l5-5-5-5"></path><path d="M21 12H9"></path>',
    ];
    // [label, route, view that renders it, icon, routes that mark it current]
    $sections = [
        'DEALS' => [
            ['My deals', 'portal.deals.index', 'affiliate-portal.deals.index', 'deals', 'portal.deals.*'],
            ['My applications', 'portal.applications.index', null, 'applications', 'portal.applications.*'],
            ['Commissions', 'portal.commissions', 'affiliate-portal.commissions', 'commissions', 'portal.commissions*'],
            ['Notifications', 'portal.notifications', 'affiliate-portal.notifications', 'notifications', 'portal.notifications*'],
        ],
        'HELP' => [
            ['Book a call', 'portal.calls.show', 'affiliate-portal.book-call', 'call', 'portal.calls.*'],
            ['Resources', 'portal.resources', 'affiliate-portal.resources', 'resources', 'portal.resources'],
            ['Support', 'portal.support', 'affiliate-portal.support', 'support', 'portal.support*'],
        ],
    ];
    $waiting = \App\Models\MerchantApplication\Application::where('affiliate_id', $account->affiliate_id)
        ->whereNotNull('signed_at')->where('status', '!=', 'complete')->count();
    // Submit a deal steps light up the gold button (design: ring around it), not "My deals"
    $submitting = request()->routeIs('portal.deals.create', 'portal.deals.documents', 'portal.deals.upload');
    $item = function ($label, $route, $view, $icon, $active) use ($icons, $waiting, $submitting) {
        $svg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$icon] . '</svg>';
        if ($view && !view()->exists($view)) {
            return '<span class="is-soon" aria-disabled="true" title="' . e($label) . ' (soon)">' . $svg . '<span>' . e($label) . '</span><span class="soon">SOON</span></span>';
        }
        $count = $icon === 'applications' && $waiting ? '<span class="count" aria-label="' . $waiting . ' waiting on documents">' . $waiting . '</span>' : '';
        $current = request()->routeIs($active) && !($submitting && $route === 'portal.deals.index') ? ' aria-current="page"' : '';

        return '<a href="' . e(route($route)) . '" title="' . e($label) . '"' . $current . '>' . $svg . '<span>' . e($label) . '</span>' . $count . '</a>';
    };
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="same-origin">
    <title>@yield('title') · DPS Affiliate Portal</title>
    <link href="{{ asset('logo.jpeg') }}" rel="icon">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,500&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    @include('partials.css', ['files' => array_merge(['global'], $styles ?? [], ['portal'])])
    {{-- Collapsed sidebar is remembered per browser; set before paint so it doesn't jump --}}
    <script>
        try { if (localStorage.getItem('dps-portal-sidebar') === 'collapsed') document.documentElement.classList.add('portal-collapsed'); } catch (e) {}
    </script>
</head>

<body>
    <div class="portal">
        <aside class="portal-side" aria-label="Affiliate portal">
            <div class="portal-brand-row">
                <a href="{{ route('portal.applications.index') }}" class="portal-brand"><b>DPS</b><span>AFFILIATE PORTAL</span></a>
                <button type="button" class="portal-collapse" id="portalCollapse" aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="3"></rect><path d="M9 4v16"></path><path d="M15.5 10l-2 2 2 2" class="chev"></path>
                    </svg>
                </button>
            </div>
            <div class="portal-hello">Hey {{ $account->firstName() }}!</div>
            @if (view()->exists('affiliate-portal.deals.create'))
                <a href="{{ route('portal.deals.create') }}" class="portal-cta" @if ($submitting) aria-current="page" @endif title="Submit a Referral">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v8M8 12h8"></path></svg><span>Submit a Referral</span>
                </a>
            @endif

            @foreach ($sections as $heading => $items)
                <div class="portal-nav-label">{{ $heading }}</div>
                <nav class="portal-nav" aria-label="{{ ucfirst(strtolower($heading)) }}">
                    @foreach ($items as [$label, $route, $view, $icon, $active])
                        {!! $item($label, $route, $view, $icon, $active) !!}
                    @endforeach
                </nav>
            @endforeach

            <div class="portal-nav portal-nav-bottom">
                {!! $item('Profile', 'portal.profile', 'affiliate-portal.profile', 'profile', 'portal.profile*') !!}
                <form method="POST" action="{{ route('portal.logout') }}">
                    @csrf
                    <button type="submit"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['logout'] !!}</svg><span>Log out</span></button>
                </form>
            </div>
        </aside>

        <main class="portal-main" id="main">
            @if ($impersonator = \App\Support\AffiliatePortal\Impersonation::admin())
                <div class="portal-impersonating" role="status">
                    <span>You are viewing the portal as <strong>{{ auth('affiliate')->user()?->affiliate?->name }}</strong>. Anything you do here is done as them.</span>
                    <form method="POST" action="{{ route('portal.impersonate.stop') }}">
                        @csrf
                        <button type="submit" class="portal-btn">Back to admin</button>
                    </form>
                </div>
            @endif
            @if (session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-error" role="alert">{{ session('error') }}</div>
            @endif

            @yield('content')
        </main>
    </div>
    <script>
        // Collapse / expand the sidebar (desktop); the choice is remembered in this browser
        (function () {
            const btn = document.getElementById('portalCollapse');
            const root = document.documentElement;
            const sync = function () {
                const collapsed = root.classList.contains('portal-collapsed');
                btn.setAttribute('aria-expanded', String(!collapsed));
                btn.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
                btn.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
            };
            sync();
            btn.addEventListener('click', function () {
                root.classList.toggle('portal-collapsed');
                try { localStorage.setItem('dps-portal-sidebar', root.classList.contains('portal-collapsed') ? 'collapsed' : 'open'); } catch (e) {}
                sync();
            });
        })();
    </script>
    @stack('scripts')
</body>

</html>
