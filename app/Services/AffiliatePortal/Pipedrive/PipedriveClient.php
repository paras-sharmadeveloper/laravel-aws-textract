<?php

namespace App\Services\AffiliatePortal\Pipedrive;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Small Pipedrive API v1 client for the affiliate portal sync. The token stays in the
 * query string the API expects and never goes into logs or error messages.
 */
class PipedriveClient
{
    public function configured(): bool
    {
        return config('affiliate-portal-pipedrive.enabled')
            && filled(config('services.pipedrive.base_url'))
            && filled(config('services.pipedrive.api_key'));
    }

    public function get(string $path, array $query = []): mixed
    {
        return $this->send('get', $path, $query);
    }

    public function post(string $path, array $data = []): mixed
    {
        return $this->send('post', $path, $data);
    }

    public function put(string $path, array $data = []): mixed
    {
        return $this->send('put', $path, $data);
    }

    /** GET a list endpoint and also return its pagination block. */
    public function page(string $path, array $query = []): array
    {
        $response = $this->http()->get($this->url($path), $query);
        $this->check($response, $path);

        return [$response->json('data') ?? [], $response->json('additional_data.pagination') ?? []];
    }

    /** Upload a file to a deal. Returns the Pipedrive file id. */
    public function attachFile(int $dealId, string $contents, string $name): ?int
    {
        $response = $this->http(90)->attach('file', $contents, $name)->post($this->url('/files'), ['deal_id' => $dealId]);
        $this->check($response, '/files');

        return $response->json('data.id');
    }

    /**
     * A deal field's key by its name (custom fields have 40-character hash keys).
     * null when the account has no such field.
     */
    public function fieldKey(string $name): ?string
    {
        $name = Str::lower(trim($name));
        $key = $this->dealFields()[$name]['key'] ?? null;

        // A field added in Pipedrive after the list was cached: read the list again, at most every 5 minutes
        if (!$key && Cache::add('affiliate-portal:pipedrive:deal-fields-refreshed', true, now()->addMinutes(5))) {
            Cache::forget('affiliate-portal:pipedrive:deal-fields');
            $key = $this->dealFields()[$name]['key'] ?? null;
        }

        return $key;
    }

    /** Option id of an enum deal field, e.g. the "Source channel" option for a label. */
    public function optionId(string $fieldKey, string $label): ?int
    {
        $field = collect($this->dealFields())->firstWhere('key', $fieldKey);
        $option = collect($field['options'] ?? [])->first(fn($o) => Str::lower(trim($o['label'])) === Str::lower(trim($label)));

        return $option ? (int) $option['id'] : null;
    }

    private function dealFields(): array
    {
        return Cache::remember('affiliate-portal:pipedrive:deal-fields', now()->addHour(), function () {
            return collect($this->get('/dealFields', ['limit' => 500]) ?? [])
                ->mapWithKeys(fn($f) => [Str::lower(trim($f['name'])) => ['key' => $f['key'], 'options' => $f['options'] ?? []]])
                ->all();
        });
    }

    private function send(string $method, string $path, array $data): mixed
    {
        $request = $this->http();
        $response = $method === 'get' ? $request->get($this->url($path), $data) : $request->{$method}($this->url($path), $data);
        $this->check($response, $path);

        return $response->json('data');
    }

    private function http(int $timeout = 30): PendingRequest
    {
        if (!$this->configured()) {
            throw new RuntimeException('Pipedrive sync is not configured.');
        }

        return Http::timeout($timeout)->acceptJson()
            ->withQueryParameters(['api_token' => config('services.pipedrive.api_key')]);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.pipedrive.base_url'), '/') . '/' . ltrim($path, '/');
    }

    private function check($response, string $path): void
    {
        if (!$response->successful()) {
            $error = $response->json('error') ?: 'request failed';
            $class = $response->status() === 404 ? PipedriveNotFound::class : RuntimeException::class;
            throw new $class("Pipedrive {$path}: HTTP {$response->status()} " . Str::limit((string) $error, 200));
        }
    }
}
