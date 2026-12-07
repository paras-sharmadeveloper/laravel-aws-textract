{{--
    Placeholder until the "My deals" board (design: AffiliatePortal.dc.html) is built in the
    portal screens phase. Sign-in lands here, so it points the affiliate to what works today.
--}}
@extends('affiliate-portal.layout')

@section('title', 'My deals')

@section('content')
    <div class="portal-head">
        <div>
            <div class="portal-eyebrow">Welcome back, {{ auth(\App\Providers\AffiliatePortalServiceProvider::GUARD)->user()->firstName() }}</div>
            <h1>My deals</h1>
        </div>
    </div>

    <div class="portal-card">
        <div class="portal-empty">
            Your deals board is on its way.<br>
            In the meantime, applications from your link and their documents are under My applications.
            <div style="margin-top: 18px"><a href="{{ route('portal.applications.index') }}" class="portal-btn">Open my applications</a></div>
        </div>
    </div>
@endsection
