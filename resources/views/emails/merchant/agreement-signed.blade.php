{{-- To the merchant once the agreement is signed, with the PDF confirmation attached. Sent by App\Jobs\MerchantApplication\SendSignedConfirmation.
     Marks (Eyebrow, #, [button](link), boxes): see App\Support\EmailDesign --}}
Subject: Your DPS Payments agreement is signed
Eyebrow: AGREEMENT SIGNED
Preview: {{ ($signedCopy ?? false) ? 'Your signed agreement is attached' : 'Your confirmation is attached' }}. Next, upload your documents.

# Thank you, *{{ $firstName }}.*

@if ($signedCopy ?? false)
Thank you for signing the Merchant Program Application and Agreement for **{{ $businessName }}**. A copy of your signed agreement is attached for your records.
@else
Thank you for signing the Merchant Program Application and Agreement for **{{ $businessName }}**. Your confirmation is attached for your records: it lists the details you submitted and when you signed.
@endif

NEXT STEP
Upload the owner's ID and the last 3 months of bank and processing statements on your application page, so we can review your funding.
@if ($link ?? null)

[Upload your documents]({{ $link }})

> Can't see the button? [Upload your documents here]({{ $link }}). This link works for {{ $days }} days. Questions? Just reply to this email.
@else

> Questions? Just reply to this email.
@endif
