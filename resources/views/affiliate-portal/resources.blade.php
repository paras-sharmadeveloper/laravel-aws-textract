{{--
    Resources (design: Resources.dc.html). The cards come from Admin → Portal resources (a file,
    a link or a text page). The landing page and its explainer video are the affiliate's own.
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-resources']])

@section('title', 'Resources')

@php
    use App\Models\AffiliatePortal\PortalResource;

    $affiliate = $account->affiliate;
    $landing = $affiliate?->landingContent() ?? [];
    $hasVideo = filled($landing['video_url'] ?? null) || filled($landing['video_embed'] ?? null) || filled(config('services.landing.video_url'));
    $published = PortalResource::published()->ordered()->get()->groupBy('section');
    $icons = [
        'link' => ['#E6EDF6', '#2F5E9E', '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"></path><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"></path>'],
        'doc' => ['#F6E9E2', '#A2462A', '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"></path><path d="M14 3v5h5"></path><path d="M9 13h6M9 17h4"></path>'],
        'play' => ['#EEE6F4', '#6B3F96', '<circle cx="12" cy="12" r="9"></circle><path d="M10 8.5v7l6-3.5z"></path>'],
        'check' => ['#E3F0E6', '#24603A', '<path d="M9 11l3 3 8-8"></path><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>'],
    ];
    // [title, description, icon, action: [kind, url] | [null, null]]
    $card = function (PortalResource $r) {
        return match ($r->type) {
            'file' => [$r->title, trim(($r->description ? $r->description . ' · ' : '') . $r->extension() . ' · ' . $r->sizeLabel()), 'doc', ['download', route('portal.resources.file', $r)]],
            'link' => [$r->title, (string) $r->description, 'link', ['open', preg_match('#^https?://#i', (string) $r->url) ? $r->url : null]],
            default => [$r->title, (string) $r->description, 'check', ['read', route('portal.resources.show', $r)]],
        };
    };
    $groups = [];
    foreach (PortalResource::SECTIONS as $key => $label) {
        $items = ($published[$key] ?? collect())->map($card)->all();
        if ($key === 'introduce') {
            $items[] = ['How DPS upfront capital works', 'The explainer video from your landing page.', 'play', ['watch', $affiliate && $hasVideo ? $affiliate->landingLink() : null]];
            $items[] = ['Your landing page', 'The page with your video, offer and apply button.', 'link', ['copy', $affiliate?->landingLink()]];
        }
        if ($items) {
            $groups[strtoupper($label)] = $items;
        }
    }
@endphp

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Help</div>
            <h1>Resources</h1>
            <p class="portal-sub">Everything you need to introduce DPS and get deals funded faster.</p>
        </div>
    </div>

    @foreach ($groups as $group => $items)
        <section class="res-group" aria-labelledby="res-{{ $loop->index }}">
            <h2 class="res-kicker" id="res-{{ $loop->index }}">{{ $group }}</h2>
            <ul class="res-grid">
                @foreach ($items as [$title, $text, $icon, [$kind, $href]])
                    @php [$bg, $fg, $paths] = $icons[$icon]; @endphp
                    <li class="res-card">
                        <span class="res-icon" style="background: {{ $bg }}; color: {{ $fg }}" aria-hidden="true">
                            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $paths !!}</svg>
                        </span>
                        <span class="res-text">
                            <strong>{{ $title }}</strong>
                            <span>{{ $text }}</span>
                        </span>
                        @if (!$href)
                            <span class="res-soon">Coming soon</span>
                        @elseif ($kind === 'copy')
                            <button type="button" class="res-btn" data-copy="{{ $href }}" aria-label="Copy your landing page link">Copy link</button>
                        @elseif ($kind === 'download')
                            <a href="{{ $href }}" class="res-btn" download>Download<span class="sr-only"> {{ $title }}</span></a>
                        @elseif ($kind === 'read')
                            <a href="{{ $href }}" class="res-btn">Read<span class="sr-only"> {{ $title }}</span></a>
                        @else
                            <a href="{{ $href }}" class="res-btn" target="_blank" rel="noopener">{{ $kind === 'watch' ? 'Watch' : 'Open' }} <span aria-hidden="true">↗</span><span class="sr-only"> {{ $title }} (opens in a new tab)</span></a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-copy]').forEach(function(button) {
            button.addEventListener('click', function() {
                navigator.clipboard.writeText(button.dataset.copy).then(function() {
                    button.textContent = 'Copied';
                    setTimeout(function() { button.textContent = 'Copy link'; }, 1600);
                });
            });
        });
    </script>
@endpush
