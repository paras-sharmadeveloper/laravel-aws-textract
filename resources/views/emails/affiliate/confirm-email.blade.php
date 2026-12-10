{{-- To the new address when an affiliate changes their email in Profile. Sent by App\Http\Controllers\AffiliatePortal\ProfileController.
     Marks (Eyebrow, #, [button](link), boxes): see App\Support\EmailDesign --}}
Subject: Confirm your new email for the DPS Affiliate Portal
Eyebrow: AFFILIATE PORTAL
Preview: Confirm this address for your DPS affiliate account. The link works for 24 hours.

# Confirm your *new email.*

Hi {{ $firstName }},

Open the link below to use this address for your DPS affiliate account. It works for **24 hours**.

[Confirm this email]({{ $link }})

> Can't see the button? [Confirm your email here]({{ $link }}). If you didn't ask for this, you can ignore this email.
