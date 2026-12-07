<?php

namespace App\Http\Controllers\AffiliatePortal;

use App\Models\AffiliatePortal\Commission;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Read-only for affiliates. [TODO] Where commission rows come from (admin entry or Pipedrive) is still open.
 */
class CommissionController extends PortalController
{
    public function index(Request $request)
    {
        $all = Commission::forAffiliate($this->affiliateId())->get();
        $rows = $this->filtered($request)->paginate(20)->withQueryString();

        $funded = $all->count();
        $paid = $all->where('status', 'paid');
        $pending = $all->where('status', 'upcoming');

        return view('affiliate-portal.commissions', [
            'account' => $this->account(),
            'rows' => $rows,
            'summary' => [
                'paid' => (float) $paid->sum('amount'),
                'pending' => (float) $pending->sum('amount'),
                'pending_count' => $pending->count(),
                'count' => $funded,
                'avg' => $funded ? (float) $all->sum('amount') / $funded : 0.0,
                'first_paid_at' => $paid->min('paid_at'),
                'updated_at' => $all->max('updated_at'),
            ],
        ]);
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Funding date', 'Merchant', 'Type', 'Funded', 'Rate', 'Commission', 'Status']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->funded_at->toDateString(), self::csvSafe($r->merchant_name), self::csvSafe((string) $r->business_type),
                    $r->funded_amount, $r->rate . '%', $r->amount, $r->statusLabel(),
                ]);
            }
            fclose($out);
        }, 'dps-commissions-' . now()->toDateString() . '.csv', ['Content-Type' => 'text/csv']);
    }

    private function filtered(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:200',
            'status' => ['nullable', Rule::in(array_keys(Commission::STATUSES))],
        ]);

        return Commission::forAffiliate($this->affiliateId())
            ->when($request->q, fn($q, $term) => $q->where('merchant_name', 'like', '%' . addcslashes($term, '%_\\') . '%'))
            ->when($request->status, fn($q, $status) => $q->where('status', $status))
            ->orderByDesc('funded_at')->orderByDesc('id');
    }

    /** Stop spreadsheet apps from running a cell as a formula. */
    private static function csvSafe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
