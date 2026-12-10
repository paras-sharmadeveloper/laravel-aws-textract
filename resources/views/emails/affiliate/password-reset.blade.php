{{-- To the affiliate from "Forgot password". Sent by App\Http\Controllers\AffiliatePortal\AuthController.
     Marks (Eyebrow, #, [button](link), boxes): see App\Support\EmailDesign --}}
Subject: Reset your DPS Affiliate Portal password
Eyebrow: AFFILIATE PORTAL
Preview: Set a new password. This link works for {{ $minutes }} minutes.

# Reset your *password.*

Hi {{ $firstName }},

Use the button below to set a new password for the DPS Affiliate Portal. It works for **{{ $minutes }} minutes**.

[Set a new password]({{ $link }})

> Can't see the button? [Set your password here]({{ $link }}). If you didn't ask for this, you can ignore this email.
