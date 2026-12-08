<?php

namespace App\Jobs\AffiliatePortal;

use App\Models\AffiliatePortal\Deal;
use App\Services\AffiliatePortal\Pipedrive\DealPuller;
use App\Services\AffiliatePortal\Pipedrive\PipedriveClient;
use App\Services\AffiliatePortal\Pipedrive\PipedriveNotFound;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * A Pipedrive webhook said a person or organization changed (a renamed owner, a new address):
 * every portal card on one of their deals is read fresh, so the card shows the change.
 */
class PullContactDealsFromPipedrive implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @param string $entity person | organization */
    public function __construct(public string $entity, public int $id) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(PipedriveClient $api, DealPuller $puller): void
    {
        $column = $this->entity === 'person' ? 'pipedrive_person_id' : 'pipedrive_org_id';
        $path = ($this->entity === 'person' ? '/persons/' : '/organizations/') . $this->id . '/deals';

        try {
            $fromPipedrive = collect($api->get($path, ['status' => 'all_not_deleted', 'limit' => 500]) ?? [])->pluck('id');
        } catch (PipedriveNotFound) {
            $fromPipedrive = collect();
        }

        // Cards Pipedrive lists for this contact, plus cards still linked to it here
        $ids = Deal::withTrashed()
            ->where(fn($q) => $q->whereIn('pipedrive_deal_id', $fromPipedrive->all() ?: [0])->orWhere($column, $this->id))
            ->whereNotNull('pipedrive_deal_id')
            ->pluck('pipedrive_deal_id')->unique();

        foreach ($ids as $dealId) {
            $puller->pull((int) $dealId);
        }
    }
}
