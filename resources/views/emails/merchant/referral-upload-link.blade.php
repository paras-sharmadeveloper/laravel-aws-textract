{{-- To the business owner when the affiliate sends them the upload link from My deals. Sent by App\Http\Controllers\AffiliatePortal\DealController.
     Marks (Eyebrow, #, [button](link), boxes): see App\Support\EmailDesign --}}
Subject: {{ $affiliateName }} referred you to DPS Payments
Eyebrow: UPFRONT FUNDING
Preview: Upload your documents in about 2 minutes.

# Hi {{ $firstName }}, *welcome to DPS.*

{{ $affiliateName }} referred you to DPS Payments for upfront funding. Upload your documents here. It takes about **2 minutes**.

[Upload your documents]({{ $link }})

> Can't see the button? [Upload your documents here]({{ $link }}). Questions? Just reply to this email.
