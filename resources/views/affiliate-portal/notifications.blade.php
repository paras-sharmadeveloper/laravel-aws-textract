{{--
    Notifications (design: Notifications.dc.html): search, filter (all / unread / waiting on you),
    mark one or all read, delete. Every action is a plain form, so it works without JavaScript.
    The toolbar and table reuse the Commissions styles (portal-commissions.css).
--}}
@extends('affiliate-portal.layout', ['styles' => ['portal-commissions', 'portal-notifications']])

@section('title', 'Notifications')

@php
    $tz = config('merchant-application.timezone');
    $q = (string) request('q', '');
    $filter = (string) request('filter', '');
    $filters = ['' => 'All · ' . $counts['total'], 'unread' => 'Unread · ' . $counts['unread'], 'waiting' => 'Waiting on you · ' . $counts['waiting']];
    $eye = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
    $bin = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"></path></svg>';
@endphp

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Deals</div>
            <h1>Notifications</h1>
        </div>
    </div>

    <div class="comm-table-card">
        <div class="comm-tools">
            <form method="GET" action="{{ route('portal.notifications') }}" class="note-filters" role="search" id="noteFilters">
                <div class="comm-search">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-4-4"></path></svg>
                    <label for="nq" class="sr-only">Search notifications</label>
                    <input id="nq" name="q" type="search" value="{{ $q }}" placeholder="Search notifications" maxlength="200">
                </div>
                <label for="nf" class="sr-only">Filter</label>
                <select id="nf" name="filter" class="comm-select">
                    @foreach ($filters as $value => $label)
                        <option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="comm-btn">Filter</button></noscript>
                @if ($q !== '' || $filter !== '')
                    <a href="{{ route('portal.notifications') }}" class="comm-clear">Clear</a>
                @endif
            </form>
            <span class="comm-grow"></span>
            <form method="POST" action="{{ route('portal.notifications.read-all') }}">
                @csrf
                <button type="submit" class="comm-btn" @disabled($counts['unread'] === 0)>{!! $eye !!} Mark all read</button>
            </form>
        </div>

        <div class="comm-scroll">
            <table class="comm-table note-table">
                <thead>
                    <tr>
                        <th scope="col">Notification</th>
                        <th scope="col" class="note-date" aria-sort="descending">Date <span aria-hidden="true">↓</span></th>
                        <th scope="col" class="note-status">Status</th>
                        <th scope="col" class="note-actions"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($notifications as $note)
                        @php
                            $unread = $note->read_at === null;
                            [$label, $class] = $unread && $note->waiting_on_you ? ['Waiting on you', 'is-waiting'] : ($unread ? ['Unread', 'is-unread'] : ['Read', 'is-read']);
                        @endphp
                        <tr class="{{ $unread ? 'is-unread' : '' }}">
                            <td>
                                <div class="note-text">
                                    <strong>{{ $note->title }}</strong>
                                    @if ($note->body)
                                        <span>{{ $note->body }}</span>
                                    @endif
                                    @if ($note->portal_deal_id)
                                        <a href="{{ route('portal.deals.index', ['deal' => $note->portal_deal_id]) }}" class="portal-inline-link">Open the deal</a>
                                    @endif
                                </div>
                            </td>
                            <td class="muted">{{ $note->created_at->timezone($tz)->format('M j, Y, g:i A') }}</td>
                            <td><span class="note-badge {{ $class }}">{{ $label }}</span></td>
                            <td>
                                <div class="note-buttons">
                                    <form method="POST" action="{{ route('portal.notifications.read', $note->id) }}">
                                        @csrf
                                        <button type="submit" class="note-icon" aria-label="Mark “{{ $note->title }}” as read" title="Mark as read" @disabled(!$unread)>{!! $eye !!}</button>
                                    </form>
                                    <form method="POST" action="{{ route('portal.notifications.destroy', $note->id) }}" data-confirm="Delete this notification?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="note-icon is-danger" aria-label="Delete “{{ $note->title }}”" title="Delete">{!! $bin !!}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="comm-empty">
                                @if ($q !== '' || $filter !== '')
                                    No notifications match. <a href="{{ route('portal.notifications') }}" class="portal-inline-link">Clear the filters</a>
                                @else
                                    No notifications yet. Updates on your deals show up here.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($notifications->hasPages())
            <nav class="comm-pages" aria-label="Pages">
                <span>Showing {{ $notifications->firstItem() }}–{{ $notifications->lastItem() }} of {{ $notifications->total() }}</span>
                <span>
                    @if ($notifications->onFirstPage())
                        <span class="comm-btn is-off" aria-disabled="true">← Newer</span>
                    @else
                        <a href="{{ $notifications->previousPageUrl() }}" class="comm-btn" rel="prev">← Newer</a>
                    @endif
                    @if ($notifications->hasMorePages())
                        <a href="{{ $notifications->nextPageUrl() }}" class="comm-btn" rel="next">Older →</a>
                    @else
                        <span class="comm-btn is-off" aria-disabled="true">Older →</span>
                    @endif
                </span>
            </nav>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        // The filter applies as soon as it changes; search applies on Enter
        document.getElementById('nf').addEventListener('change', function() {
            this.form.submit();
        });
        document.querySelectorAll('form[data-confirm]').forEach(function(form) {
            form.addEventListener('submit', function(e) {
                if (!window.confirm(form.dataset.confirm)) e.preventDefault();
            });
        });
    </script>
@endpush
