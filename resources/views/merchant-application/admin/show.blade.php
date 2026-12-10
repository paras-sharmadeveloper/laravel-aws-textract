@extends('admin.layout')

@section('title', $application->business_name)

@section('content')
    @php
        use App\Models\MerchantApplication\Application;

        [$label, $badge] = $application->adminStatus();
        $tz = config('merchant-application.timezone');
        $at = fn($time) => $time?->timezone($tz)->format('M j, Y g:i A');
        $files = $application->files->groupBy('field');
        $progress = $application->documentProgress();
        $open = $application->isSigned() && !$application->isComplete();
        $canAct = auth()->user()->can('leads.retry');
    @endphp

    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('admin.applications.index') }}">APPLICATIONS</a> · {{ $application->ownerName() }}</div>
            <h1>{{ $application->business_name }}</h1>
        </div>
        <div class="actions">
            <span class="badge badge-{{ $badge }}" style="font-size: 14px; padding: 6px 14px">{{ $label }}</span>
            @if ($application->lead_id)
                <a href="{{ route('admin.leads.show', $application->lead_id) }}" class="btn btn-sm">Open lead #{{ $application->lead_id }}</a>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="two-col">
        <div>
            <div class="card">
                <h2>Documents</h2>

                @if (!$application->isSigned())
                    <div class="empty">Documents open once the merchant signs the agreement.</div>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Section</th>
                                    <th>Files</th>
                                    <th>Required</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (Application::DOCUMENTS as $field => $doc)
                                    @continue(!isset($progress[$field]) && !isset($files[$field]) && in_array($field, ['statement_bank', 'statement_ccp', 'projections']))
                                    <tr>
                                        <td class="strong">{{ $doc['label'] }}</td>
                                        <td>
                                            @forelse ($files[$field] ?? [] as $file)
                                                <div style="display: flex; align-items: center; gap: 8px; margin: 2px 0">
                                                    <a href="{{ route('admin.applications.file', [$application, $file->id]) }}" target="_blank"
                                                        rel="noopener" style="text-decoration: underline">{{ $file->original_name }}</a>
                                                    <span class="muted small">{{ $file->sizeLabel() }} · by {{ $file->uploaded_by }}</span>
                                                    @if ($open && $canAct)
                                                        <form method="POST" action="{{ route('admin.applications.files.destroy', [$application, $file->id]) }}"
                                                            data-confirm="Remove {{ $file->original_name }}?" data-confirm-danger>
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="btn btn-sm" aria-label="Remove {{ $file->original_name }}">Remove</button>
                                                        </form>
                                                    @endif
                                                </div>
                                            @empty
                                                <span class="muted">None</span>
                                            @endforelse
                                        </td>
                                        <td class="nowrap">
                                            @if (isset($progress[$field]))
                                                <span class="badge badge-{{ $progress[$field]['done'] ? 'completed' : 'pending' }}">{{ $progress[$field]['uploaded'] }} of {{ $progress[$field]['needed'] }}</span>
                                            @else
                                                <span class="muted small">Optional</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($open && $canAct)
                        <form method="POST" action="{{ route('admin.applications.upload', $application) }}" enctype="multipart/form-data"
                            class="toolbar" style="margin-top: 20px; flex-wrap: wrap">
                            @csrf
                            <select name="field" class="input" required aria-label="Document section">
                                @foreach (Application::DOCUMENTS as $field => $doc)
                                    <option value="{{ $field }}">{{ $doc['label'] }}</option>
                                @endforeach
                            </select>
                            <input type="file" name="files[]" multiple required class="input" aria-label="Files">
                            <button type="submit" class="btn">Upload for the merchant</button>
                        </form>
                        <p class="muted small" style="margin: 8px 0 0">PDF, JPG, PNG or HEIC (projections also XLSX, XLS, CSV), up to 10MB each.</p>

                        <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-top: 20px">
                            <form method="POST" action="{{ route('admin.applications.new-location', $application) }}">
                                @csrf
                                <input type="hidden" name="new_location" value="{{ $application->new_location ? 0 : 1 }}">
                                <button type="submit" class="btn btn-sm">{{ $application->new_location ? 'Not a new location' : 'Mark as new location' }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.applications.submit', $application) }}"
                                data-confirm="Submit {{ $application->business_name }} now? A lead is created and processing starts.">
                                @csrf
                                <button type="submit" class="btn btn-gold" @disabled(!$application->hasRequiredDocuments())
                                    @unless ($application->hasRequiredDocuments()) style="opacity: .45; cursor: not-allowed" @endunless>Submit application</button>
                            </form>
                        </div>
                        @unless ($application->hasRequiredDocuments())
                            <p class="muted small" style="margin: 8px 0 0">Submit unlocks when every required document is in.</p>
                        @endunless
                    @endif
                @endif
            </div>
        </div>

        <div>
            <div class="card">
                <h2>Progress</h2>
                <dl class="dl">
                    <dt>Step 1 saved</dt>
                    <dd>{{ $at($application->created_at) }}</dd>
                    <dt>Agreement sent</dt>
                    <dd>{!! $application->agreement_sent_at ? e($at($application->agreement_sent_at)) : '<span class="muted">Not yet</span>' !!}</dd>
                    <dt>Signed</dt>
                    <dd>{!! $application->signed_at ? e($at($application->signed_at)) : '<span class="muted">Not yet</span>' !!}</dd>
                    <dt>Upload link</dt>
                    <dd>
                        @if ($application->upload_link_sent_at)
                            Sent {{ $at($application->upload_link_sent_at) }}
                            <div class="muted small">{{ $application->upload_token_expires_at?->isFuture() ? 'Works until ' . $at($application->upload_token_expires_at) : 'Expired' }}</div>
                        @else
                            <span class="muted">Not sent</span>
                        @endif
                    </dd>
                    <dt>Submitted</dt>
                    <dd>{!! $application->submitted_at ? e($at($application->submitted_at)) : '<span class="muted">Not yet</span>' !!}</dd>
                    <dt>GHL contact</dt>
                    <dd class="small" style="font-family: ui-monospace, Menlo, monospace">{{ $application->ghl_contact_id ?: '—' }}</dd>
                    <dt>GHL document</dt>
                    <dd class="small" style="font-family: ui-monospace, Menlo, monospace">{{ $application->ghl_document_id ?: '—' }}</dd>
                </dl>

                @if ($application->ghl_error && !$application->isSigned())
                    <div class="error-box" style="margin-top: 18px">GHL: {{ $application->ghl_error }}</div>
                @endif

                @if ($open && $canAct)
                    <form method="POST" action="{{ route('admin.applications.send-link', $application) }}" style="margin-top: 18px"
                        data-confirm="Email {{ $application->owner_email }} a new secure upload link? Any older link stops working.">
                        @csrf
                        <button type="submit" class="btn">Email a new upload link</button>
                    </form>
                @endif
            </div>

            <div class="card">
                <h2>Merchant</h2>
                <dl class="dl">
                    <dt>Owner</dt>
                    <dd>{{ $application->ownerName() }}</dd>
                    <dt>Email</dt>
                    <dd><a href="mailto:{{ $application->owner_email }}">{{ $application->owner_email }}</a></dd>
                    <dt>Phone</dt>
                    <dd><a href="tel:{{ \App\Support\Phone::tel($application->owner_phone) }}">{{ \App\Support\Phone::display($application->owner_phone) }}</a></dd>
                    <dt>Business</dt>
                    <dd>{{ $application->business_name }}</dd>
                    <dt>Address</dt>
                    <dd>{{ $application->address }}</dd>
                    <dt>Google rating</dt>
                    <dd>{{ number_format($application->google_rating, 1) }}★ · {{ $application->google_type_label ?: '—' }}</dd>
                    <dt>Type</dt>
                    <dd>{{ $application->establishment_type }}</dd>
                    <dt>Locations</dt>
                    <dd>{{ $application->locations }}{{ $application->new_location ? ' · new location' : '' }}</dd>
                    <dt>Amount requested</dt>
                    <dd>{{ $application->amount_requested ? '$' . number_format($application->amount_requested) : '—' }}</dd>
                    <dt>Affiliate</dt>
                    <dd>{{ $application->affiliate?->name ?? 'Direct' }}</dd>
                </dl>
            </div>
        </div>
    </div>
@endsection
