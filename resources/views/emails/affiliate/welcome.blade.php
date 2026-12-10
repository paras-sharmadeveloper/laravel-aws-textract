{{-- To the affiliate when their portal login is made (Create affiliate, or Log in as). Sent by App\Support\AffiliatePortal\PortalInvite.
     Design: client file DPS-Affiliate-Welcome-Email.html. Marks (Eyebrow, #, [button](link), boxes): see App\Support\EmailDesign --}}
Subject: Your DPS Affiliate Portal is ready
Eyebrow: AFFILIATE PORTAL
Preview: Choose your password to get started. Your setup link works for {{ $hours }} hours.

# Welcome aboard, *{{ $firstName }}.*

Your DPS Affiliate Portal is ready. It's where you submit restaurant and bar deals, follow each one from referral to funding, and see your commissions.

First, choose your password. This link works for **{{ $hours }} hours** and only once.

[Choose your password]({{ $link }})

!YOUR SIGN-IN
Portal: [{{ preg_replace('#^https?://#', '', $loginUrl) }}]({{ $loginUrl }})
Email: **{{ $email }}** · plus the password you choose

GET STARTED
1. **Set your password.** Use the button above. It takes a minute.
2. **Check your profile.** Your name, phone and email show on your landing page and merchant application.
3. **Send your first deal.** Submit it in the portal, or share your link with an owner so they can apply and sign themselves.

> Can't see the button? [Choose your password here]({{ $link }}). Questions? Just reply to this email or book a call with us from the portal.
