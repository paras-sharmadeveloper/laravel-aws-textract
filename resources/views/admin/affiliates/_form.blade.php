<div class="form-grid">
    <div class="field">
        <label for="name">Affiliate name</label>
        <input id="name" name="name" class="input" required value="{{ old('name', $affiliate?->name) }}"
            placeholder="e.g. John Smith">
        @error('name')
            <span class="error-text">{{ $message }}</span>
        @enderror
    </div>
    <div class="field">
        <label for="slug">Link</label>
        <div class="prefix-input">
            <span>{{ preg_replace('#^https?://#', '', url('/')) }}/</span>
            <input id="slug" name="slug" value="{{ old('slug', $affiliate?->slug) }}" placeholder="johnsmith">
        </div>
        <span class="help">Leave blank to generate from the name. Lowercase letters, numbers and dashes. Also sets their
            landing page at /affiliate/your-link.</span>
        @error('slug')
            <span class="error-text">{{ $message }}</span>
        @enderror
    </div>
    <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" class="input" required value="{{ old('email', $affiliate?->email) }}"
            placeholder="john@example.com">
        <span class="help">Shown on their application and landing pages, used for the "Contact" button, and where
            new-lead emails are sent. It is also their Affiliate Portal username.</span>
        @error('email')
            <span class="error-text">{{ $message }}</span>
        @enderror
    </div>
    <div class="field">
        <label for="phone">Contact phone <span class="muted">(optional)</span></label>
        <input id="phone" name="phone" class="input" value="{{ old('phone', $affiliate?->phone) }}"
            placeholder="(555) 555-0100">
        <span class="help">Shown on their application and landing pages.</span>
        @error('phone')
            <span class="error-text">{{ $message }}</span>
        @enderror
    </div>
    <div class="field">
        <label for="source_channel">Pipedrive source channel</label>
        <select id="source_channel" name="source_channel" class="input">
            @foreach (\App\Models\Affiliate::SOURCE_CHANNELS as $channel)
                <option value="{{ $channel }}" @selected(old('source_channel', $affiliate?->source_channel ?: \App\Models\Affiliate::DEFAULT_SOURCE_CHANNEL) === $channel)>{{ $channel }}</option>
            @endforeach
        </select>
        <span class="help">Set as "Source channel" on every deal from this affiliate. "Source channel ID" is set to
            their application link.</span>
        @error('source_channel')
            <span class="error-text">{{ $message }}</span>
        @enderror
    </div>
    @include('affiliate-portal.admin.login-fields', ['affiliate' => $affiliate])
</div>
<div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-top: 20px">
    <label class="check">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $affiliate?->is_active ?? true))>
        Link is active
    </label>
    <div style="display: flex; gap: 10px">
        @if ($affiliate)
            <a href="{{ route('admin.affiliates.index') }}" class="btn">Cancel</a>
        @endif
        <button type="submit" class="btn btn-primary">{{ $affiliate ? 'Save changes' : 'Create affiliate link' }}</button>
    </div>
</div>
