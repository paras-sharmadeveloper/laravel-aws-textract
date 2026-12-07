<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Models\AffiliatePortal\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SupportController extends PortalController
{
    public function show()
    {
        return view('affiliate-portal.support', ['account' => $this->account(), 'deals' => $this->dealOptions()]);
    }

    /** Saves the ticket and emails it to affiliate-portal.support_email. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(SupportTicket::CATEGORIES)],
            'deal_id' => 'nullable|integer',
            'message' => 'required|string|max:5000',
            'screenshot' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:' . config('affiliate-portal.max_upload_kb'),
        ], ['screenshot.max' => 'The screenshot must be 10MB or smaller.']);

        $deal = ($data['deal_id'] ?? null) ? $this->findDeal($data['deal_id']) : null;
        $attachment = [];

        if ($file = $request->file('screenshot')) {
            $disk = config('affiliate-portal.disk');
            $attachment = [
                'attachment_disk' => $disk,
                'attachment_path' => $file->storeAs('affiliate-portal/support', Str::uuid() . '.' . Str::lower($file->getClientOriginalExtension()), $disk),
                'attachment_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            ];
        }

        $ticket = SupportTicket::create($attachment + [
            'affiliate_id' => $this->affiliateId(),
            'portal_deal_id' => $deal?->id,
            'category' => $data['category'],
            'message' => $data['message'],
        ]);
        \App\Support\AffiliatePortal\SupportTicketMailer::send($ticket, $this->account());

        return redirect()->route('portal.support')->with('success', 'Message sent. We reply to your account email the same business day.');
    }
}
