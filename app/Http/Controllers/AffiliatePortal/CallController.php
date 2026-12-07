<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Models\AffiliatePortal\CallBooking;
use App\Services\AffiliatePortal\GhlCalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class CallController extends PortalController
{
    public function __construct(private GhlCalendarService $calendar) {}

    /** ?week=YYYY-MM-DD moves the 5-day window. */
    public function show(Request $request)
    {
        $tz = $this->calendar->timezone();
        $week = rescue(fn() => CarbonImmutable::parse((string) $request->query('week'), $tz), null, false);
        $today = CarbonImmutable::now($tz)->startOfDay();
        $start = ($week && $week->gte($today) ? $week : $today)->startOfDay();

        return view('affiliate-portal.book-call', [
            'account' => $this->account(),
            'connected' => $this->calendar->configured(),
            'weekStart' => $start,
            'slots' => $this->calendar->freeSlots($start),
            'deals' => $this->dealOptions(),
            'timezone' => $tz,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'slot' => 'required|date',
            'topic' => ['required', Rule::in(CallBooking::TOPICS)],
            'deal_id' => 'nullable|integer',
        ], ['slot.required' => 'Pick a time first.']);

        $deal = $data['deal_id'] ? $this->findDeal($data['deal_id']) : null;
        $startsAt = CarbonImmutable::parse($data['slot']);

        if ($startsAt->isPast()) {
            return back()->withInput()->withErrors(['slot' => 'That time has passed. Pick another.']);
        }

        $account = $this->account()->load('affiliate');

        try {
            $appointmentId = $this->calendar->book([
                'first_name' => $account->firstName(),
                'last_name' => $account->lastName(),
                'email' => $account->affiliate->email,
                'phone' => $account->affiliate->phone,
            ], $startsAt, "Affiliate call: {$account->affiliate->name} · {$data['topic']}" . ($deal ? " · {$deal->business_name}" : ''));
        } catch (\Throwable $e) {
            Log::warning('Portal call booking failed', ['affiliate_id' => $account->affiliate_id, 'error' => $e->getMessage()]);

            return back()->withInput()->withErrors(['slot' => $e instanceof \RuntimeException ? $e->getMessage() : 'That time could not be booked. Please pick another.']);
        }

        CallBooking::create([
            'affiliate_id' => $account->affiliate_id,
            'portal_deal_id' => $deal?->id,
            'topic' => $data['topic'],
            'starts_at' => $startsAt,
            'timezone' => $this->calendar->timezone(),
            'status' => 'booked',
            'ghl_appointment_id' => $appointmentId,
        ]);

        return redirect()->route('portal.calls.show')->with('success', 'Your call is booked for ' . $startsAt->setTimezone($this->calendar->timezone())->format('D, M j \a\t g:i A') . ' ET.');
    }
}
