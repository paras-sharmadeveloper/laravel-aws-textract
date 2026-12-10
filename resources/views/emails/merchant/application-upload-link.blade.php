{{-- To the merchant who chose "upload later" after signing the application. Sent by App\Services\MerchantApplication\ApplicationService.
     Marks (Eyebrow, #, [button](link), boxes): see App\Support\EmailDesign --}}
Subject: Upload your documents for {{ $businessName }}
Eyebrow: YOUR APPLICATION
Preview: Your application is signed. Upload your documents when you have them.

# Upload your documents for *{{ $businessName }}.*

Hi {{ $firstName }},

Your application for {{ $businessName }} is signed. Upload your documents here when you have them. It takes about **2 minutes**.

[Upload your documents]({{ $link }})

> Can't see the button? [Upload your documents here]({{ $link }}). This link works for {{ $days }} days. Reply to this email if it has expired.
