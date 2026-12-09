<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Services\AffiliatePortal\PortalAccountService;
use App\Support\LandingContent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AffiliateController extends Controller
{
    public function index(Request $request)
    {
        $affiliates = Affiliate::withCount('leads')
            // Merchant applications not submitted yet (no lead) count as leads too
            // Deals on the affiliate's My deals board (their own, link leads and Pipedrive deals)
            ->addSelect(['board_deals_count' => \App\Models\AffiliatePortal\Deal::selectRaw('count(*)')->whereColumn('affiliate_id', 'affiliates.id')->whereNull('deleted_at')])
            ->addSelect(['open_applications_count' => \App\Models\MerchantApplication\Application::selectRaw('count(*)')->whereColumn('affiliate_id', 'affiliates.id')->whereNull('lead_id')])
            ->when(in_array($request->status, ['active', 'disabled']), fn($q) => $q->where('is_active', $request->status === 'active'))
            ->when($request->q, function ($q, $term) {
                $q->where(fn($q) => $q
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('slug', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%"));
            })
            ->latest('id')
            ->paginate(10)
            ->withQueryString()
            ->fragment('all-affiliates');

        // Deleting or filtering away the last row of a page leaves it empty: step back to the real last page
        if ($affiliates->isEmpty() && $affiliates->currentPage() > 1) {
            $request->session()->reflash();

            return redirect($affiliates->url($affiliates->lastPage()));
        }

        return view('admin.affiliates.index', compact('affiliates'));
    }

    public function create()
    {
        return view('admin.affiliates.create');
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $login = PortalAccountService::validate($request);
        PortalAccountService::save(Affiliate::create($data), $login);

        return redirect()->route('admin.affiliates.index')->with('success', 'Affiliate created — the landing page and application links are ready to share.');
    }

    public function edit(Affiliate $affiliate)
    {
        return view('admin.affiliates.edit', compact('affiliate'));
    }

    public function update(Request $request, Affiliate $affiliate)
    {
        $data = $this->validated($request, $affiliate);
        $login = PortalAccountService::validate($request, $affiliate);
        $affiliate->update($data);
        PortalAccountService::save($affiliate, $login);

        return redirect()->route('admin.affiliates.index')->with('success', 'Affiliate updated.');
    }

    public function toggle(Affiliate $affiliate)
    {
        $affiliate->update(['is_active' => !$affiliate->is_active]);

        return back()->with('success', $affiliate->is_active
            ? "{$affiliate->name}'s link is active again."
            : "{$affiliate->name}'s link is disabled and will now return 404.");
    }

    public function destroy(Affiliate $affiliate)
    {
        $affiliate->delete();

        return back()->with('success', 'Affiliate deleted. Their past leads are kept.');
    }

    public function editLanding(Affiliate $affiliate)
    {
        return view('admin.affiliates.landing', [
            'affiliate' => $affiliate,
            'sections' => LandingContent::SECTIONS,
            'content' => $affiliate->landingContent(),
        ]);
    }

    public function updateLanding(Request $request, Affiliate $affiliate)
    {
        $data = $request->validate(LandingContent::rules((array) $request->input('content')) + [
            'apply_to_all' => ['nullable', Rule::in(array_keys(LandingContent::SECTIONS))],
        ]);
        $content = $data['content'] ?? [];
        $section = $data['apply_to_all'] ?? null;

        if ($section) {
            LandingContent::applyToAll($section, $content);
        }

        $affiliate->update(['landing_content' => LandingContent::overrides($content)]);

        return back()->with('success', $section
            ? "The {$section} section is now live on every affiliate's page."
            : "{$affiliate->name}'s landing page is updated.");
    }

    public function resetLanding(Affiliate $affiliate)
    {
        $affiliate->update(['landing_content' => null]);

        return back()->with('success', "{$affiliate->name}'s landing page is back to the default.");
    }

    private function validated(Request $request, ?Affiliate $affiliate = null): array
    {
        // Slug defaults to the name, e.g. "John Smith" -> "johnsmith"
        $request->merge([
            'slug' => Str::lower(str_replace(' ', '', trim($request->input('slug') ?: Str::slug($request->input('name', ''), '')))),
        ]);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => [
                'required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(Affiliate::RESERVED_SLUGS),
                Rule::unique('affiliates', 'slug')->ignore($affiliate?->id),
            ],
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:30',
            'source_channel' => ['nullable', Rule::in(Affiliate::SOURCE_CHANNELS)],
        ], [
            'slug.regex' => 'The link may only contain lowercase letters, numbers and dashes.',
            'slug.not_in' => 'That link name is reserved by the system.',
            'slug.unique' => 'That link is already used by another affiliate.',
        ]);

        $data['is_active'] = $request->boolean('is_active', $affiliate?->is_active ?? true);
        $data['source_channel'] = ($data['source_channel'] ?? null) ?: Affiliate::DEFAULT_SOURCE_CHANNEL;

        return $data;
    }
}
