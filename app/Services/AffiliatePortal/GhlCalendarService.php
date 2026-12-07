<?php

namespace App\Services\AffiliatePortal;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * "Book a call" against a GoHighLevel calendar (LeadConnector API v2).
 * [TODO] Confirm the calendar, location and API key once the GHL account is connected.
 */
class GhlCalendarService
{
    public function configured(): bool
    {
        $c = config('affiliate-portal.ghl');

        return filled($c['api_key']) && filled($c['calendar_id']) && filled($c['location_id']);
    }

    public function timezone(): string
    {
        return config('affiliate-portal.ghl.timezone');
    }

    /**
     * Free slots for the 5 business days starting at $weekStart, grouped by date (Y-m-d => [ISO times]).
     */
    public function freeSlots(CarbonImmutable $weekStart): ?array
    {
        if (!$this->configured()) {
            return null;
        }

        $start = $weekStart->setTimezone($this->timezone())->startOfDay();
        $end = $start->addDays(5)->endOfDay();

        try {
            $response = $this->client()->get('/calendars/' . config('affiliate-portal.ghl.calendar_id') . '/free-slots', [
                'startDate' => $start->getTimestampMs(),
                'endDate' => $end->getTimestampMs(),
                'timezone' => $this->timezone(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('GHL free slots failed', ['error' => $e->getMessage()]);

            return null;
        }

        if (!$response->successful()) {
            Log::warning('GHL free slots failed', ['status' => $response->status(), 'body' => $response->body()]);

            return null;
        }

        return collect($response->json())
            ->filter(fn($day, $date) => is_array($day) && isset($day['slots']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))
            ->map(fn($day) => array_values($day['slots']))
            ->all();
    }

    /**
     * Book the slot for this person. Returns the GHL appointment id.
     */
    public function book(array $contact, CarbonImmutable $startsAt, string $title): string
    {
        if (!$this->configured()) {
            throw new RuntimeException('The calendar is not connected yet.');
        }

        $locationId = config('affiliate-portal.ghl.location_id');

        $contactResponse = $this->client()->post('/contacts/upsert', array_filter([
            'locationId' => $locationId,
            'firstName' => $contact['first_name'] ?? null,
            'lastName' => $contact['last_name'] ?? null,
            'email' => $contact['email'] ?? null,
            'phone' => $contact['phone'] ?? null,
        ]));

        $contactId = $contactResponse->json('contact.id');

        if (!$contactResponse->successful() || !$contactId) {
            throw new RuntimeException('Could not create the contact in the calendar.');
        }

        $response = $this->client()->post('/calendars/events/appointments', [
            'calendarId' => config('affiliate-portal.ghl.calendar_id'),
            'locationId' => $locationId,
            'contactId' => $contactId,
            'startTime' => $startsAt->toIso8601String(),
            'title' => $title,
        ]);

        $id = $response->json('id') ?? $response->json('appointment.id');

        if (!$response->successful() || !$id) {
            throw new RuntimeException('That time could not be booked. Please pick another.');
        }

        return (string) $id;
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(config('affiliate-portal.ghl.base_url'))
            ->withToken(config('affiliate-portal.ghl.api_key'))
            ->withHeaders(['Version' => '2021-04-15', 'Accept' => 'application/json'])
            ->timeout(10);
    }
}
