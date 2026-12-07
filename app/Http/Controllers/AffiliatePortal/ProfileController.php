<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Models\AffiliatePortal\PortalAccount;
use App\Support\AffiliatePortal\PortalMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

class ProfileController extends PortalController
{
    public function show()
    {
        return view('affiliate-portal.profile', ['account' => $this->account()->load('affiliate')]);
    }

    /** Name and phone go live on the landing page and application right away. */
    public function updateContact(Request $request)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone' => ['required', 'string', 'max:30', 'regex:/^[\d\s()+.-]{10,}$/'],
        ], ['phone.regex' => 'Enter a valid phone number.']);

        $this->account()->affiliate->update([
            'name' => trim("{$data['first_name']} {$data['last_name']}"),
            'phone' => $data['phone'],
        ]);

        return back()->with('success', 'Contact info saved.');
    }

    /** A new email only takes effect after the confirmation link sent to it is opened. */
    public function requestEmailChange(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255']);
        $account = $this->account();

        if (strcasecmp($data['email'], (string) $account->affiliate->email) === 0) {
            return back()->with('success', 'That is already your email.');
        }

        $account->update(['pending_email' => $data['email']]);

        $sent = PortalMailer::send($data['email'], 'Confirm your new email for the DPS Affiliate Portal', implode("\n\n", [
            'Hi ' . $account->firstName() . ',',
            'Open this link to use this address for your DPS affiliate account. It works for 24 hours.',
            URL::temporarySignedRoute('portal.profile.email.confirm', now()->addDay(), ['account' => $account->id, 'email' => $data['email']]),
            'DPS Payments',
        ]));

        return back()->with($sent ? 'success' : 'error', $sent
            ? "We sent a confirmation link to {$data['email']}."
            : 'The confirmation email could not be sent. Please try again.');
    }

    public function confirmEmail(Request $request, PortalAccount $account)
    {
        abort_unless($account->id === $this->account()->id, 403);
        abort_unless($account->pending_email && strcasecmp($account->pending_email, (string) $request->query('email')) === 0, 410);

        $account->affiliate->update(['email' => $account->pending_email]);
        $account->update(['pending_email' => null]);

        return redirect()->route('portal.profile')->with('success', 'Your email is updated.');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|max:100|confirmed',
        ]);
        $account = $this->account();

        if (!Hash::check($data['current_password'], $account->password)) {
            return back()->withErrors(['current_password' => 'Your current password is not correct.']);
        }

        $account->update(['password' => $data['password']]);

        return back()->with('success', 'Password changed.');
    }

    public function updateBusiness(Request $request)
    {
        $data = $request->validate([
            'company' => 'required|string|max:255',
            'city_state' => 'required|string|max:255',
            'business_role' => ['required', Rule::in(PortalAccount::BUSINESS_ROLES)],
            'owner_count' => ['required', Rule::in(PortalAccount::OWNER_COUNTS)],
        ]);

        $this->account()->update($data);

        return back()->with('success', 'Business info saved.');
    }

    public function updateNotifications(Request $request)
    {
        $data = $request->validate(['email_updates' => 'boolean', 'text_alerts' => 'boolean']);

        $this->account()->update([
            'email_updates' => (bool) ($data['email_updates'] ?? false),
            'text_alerts' => (bool) ($data['text_alerts'] ?? false),
        ]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Notification settings saved.');
    }
}
