<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Models\AffiliatePortal\PortalNotification;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends PortalController
{
    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:200',
            'filter' => ['nullable', Rule::in(['unread', 'waiting'])],
        ]);
        $base = PortalNotification::forAffiliate($this->affiliateId());

        $notifications = (clone $base)
            ->when($request->q, fn($q, $term) => $q->where(fn($q) => $q
                ->where('title', 'like', '%' . addcslashes($term, '%_\\') . '%')
                ->orWhere('body', 'like', '%' . addcslashes($term, '%_\\') . '%')))
            ->when($request->filter === 'unread', fn($q) => $q->unread())
            ->when($request->filter === 'waiting', fn($q) => $q->where('waiting_on_you', true))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('affiliate-portal.notifications', [
            'account' => $this->account(),
            'notifications' => $notifications,
            'counts' => [
                'total' => (clone $base)->count(),
                'unread' => (clone $base)->unread()->count(),
                'waiting' => (clone $base)->where('waiting_on_you', true)->count(),
            ],
        ]);
    }

    public function markRead(int $notification)
    {
        $this->find($notification)->update(['read_at' => now()]);

        return back();
    }

    public function markAllRead()
    {
        PortalNotification::forAffiliate($this->affiliateId())->unread()->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked read.');
    }

    public function destroy(int $notification)
    {
        $this->find($notification)->delete();

        return back()->with('success', 'Notification removed.');
    }

    private function find(int $id): PortalNotification
    {
        return PortalNotification::forAffiliate($this->affiliateId())->findOrFail($id);
    }
}
