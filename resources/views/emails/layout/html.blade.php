{{--
    Every email's design (client files DPS-Affiliate-Welcome-Email.html and DPS-New-Submission-Team-Email.html):
    dark header with the logo and a gold label, big heading, text, buttons, boxes, footer.
    $design comes from App\Support\EmailDesign::parse() — see that class for the marks a text can use.
--}}
@php
    use App\Support\EmailDesign;

    $sans = 'font-family:Arial,Helvetica,sans-serif;';
    $serif = "font-family:Georgia,'Times New Roman',serif;";
    $blocks = $design['blocks'];
    // The heading and the first block sit a little lower than the rest
    $top = fn(int $i) => $i === 0 ? ($design['headline'] ? 16 : 40) : 24;
@endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $subjectLine }}</title>
    <!--[if mso]><style>table,td,div,h1,p,a{font-family:Arial,Helvetica,sans-serif !important;}</style><![endif]-->
    <style>
        @media only screen and (max-width: 620px) {
            .container { width: 100% !important; }
            .px { padding-left: 24px !important; padding-right: 24px !important; }
            .h1 { font-size: 32px !important; }
            .btn a { display: block !important; }
        }
    </style>
</head>

<body style="margin:0; padding:0; background-color:#F4EEE0;">
    @if ($design['preview'])
        {{-- Preheader (shows in the inbox preview line) --}}
        <div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; line-height:1px; color:#F4EEE0;">{{ $design['preview'] }}</div>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F4EEE0;">
        <tr>
            <td align="center" style="padding:32px 12px;">
                <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px; background-color:#FBF8EE; border:1px solid #E2D9C4; border-radius:18px; overflow:hidden;">

                    {{-- Header band: the logo used on the admin and portal sidebars --}}
                    <tr>
                        <td align="center" style="background-color:#121E18; padding:34px 40px 30px 40px;">
                            <img src="{{ asset('images/dps-payments-logo-light.png') }}" width="150" height="65" alt="DPS Payments" style="display:block; width:150px; height:auto; border:0; {{ $serif }} font-size:28px; color:#FBF8EE;">
                            @if ($design['eyebrow'])
                                <div style="{{ $sans }} font-size:12px; letter-spacing:3px; color:#C9AD62; padding-top:22px;">{{ $design['eyebrow'] }}</div>
                            @endif
                        </td>
                    </tr>

                    @if ($design['headline'])
                        <tr>
                            <td class="px" style="padding:40px 48px 8px 48px;">
                                <h1 class="h1" style="margin:0; {{ $serif }} font-weight:normal; font-size:38px; line-height:1.15; color:#151A16;">{!! EmailDesign::inline($design['headline'], '#151A16', '#8F7431', true) !!}</h1>
                            </td>
                        </tr>
                    @endif

                    @foreach ($blocks as $i => $block)
                        @php $last = $i === count($blocks) - 1; $bottom = $last ? 36 : 0; @endphp
                        @switch($block['type'])
                            @case('button')
                                <tr>
                                    <td class="px btn" style="padding:{{ $i === 0 ? 28 : 28 }}px 48px {{ $last ? 36 : 8 }}px 48px;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td align="center" style="background-color:#121E18; border-radius:28px;">
                                                    <a href="{{ $block['url'] }}" target="_blank" style="display:inline-block; padding:16px 34px; {{ $sans }} font-size:16px; font-weight:bold; color:#FBF8EE; text-decoration:none; border-radius:28px;">{{ $block['label'] }} &rarr;</a>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            @break

                            @case('box')
                                @php
                                    $dark = $block['dark'];
                                    $label = $dark ? '#D8D6CB' : '#535A52';
                                    $value = $dark ? '#FBF8EE' : '#151A16';
                                    $body = $dark ? '#D8D6CB' : '#3F4640';
                                    $link = $dark ? '#FBF8EE' : '#7A6128';
                                @endphp
                                <tr>
                                    <td class="px" style="padding:{{ $top($i) }}px 48px {{ $bottom }}px 48px;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:{{ $dark ? '#121E18' : '#F4EEE0' }}; {{ $dark ? '' : 'border:1px solid #E2D9C4;' }} border-radius:14px;">
                                            <tr><td style="padding:22px 24px 4px 24px; {{ $sans }} font-size:12px; letter-spacing:3px; color:{{ $dark ? '#C9AD62' : '#7A6128' }};">{{ $block['title'] }}</td></tr>
                                            <tr>
                                                <td style="padding:6px 24px 18px 24px;">
                                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                        @foreach ($block['items'] as $item)
                                                            <tr>
                                                                @if ($item['type'] === 'row' && $dark)
                                                                    {{-- Dark box (design: YOUR SIGN-IN): "Label: value" on one line --}}
                                                                    <td colspan="2" style="padding:3px 0; {{ $sans }} font-size:15px; line-height:1.6; color:{{ $label }};">{{ $item['label'] }}: {!! EmailDesign::inline($item['value'], $value, $link) !!}</td>
                                                                @elseif ($item['type'] === 'row')
                                                                    <td width="150" valign="top" style="padding:7px 0; {{ $sans }} font-size:14px; color:{{ $label }};">{{ $item['label'] }}</td>
                                                                    <td style="padding:7px 0; {{ $sans }} font-size:15px; color:{{ $value }}; font-weight:bold; word-break:break-word;">{!! EmailDesign::inline($item['value'], $value, $link) !!}</td>
                                                                @elseif ($item['type'] === 'step')
                                                                    <td valign="top" width="34" style="{{ $serif }} font-size:22px; color:#A88A3F; padding:6px 0;">{{ $item['number'] }}</td>
                                                                    <td style="{{ $sans }} font-size:15px; line-height:1.5; color:{{ $body }}; padding:6px 0;">{!! EmailDesign::inline($item['text'], $value, $link) !!}</td>
                                                                @else
                                                                    <td colspan="2" style="padding:4px 0; {{ $sans }} font-size:15px; line-height:1.6; color:{{ $body }};">{!! EmailDesign::inline($item['text'], $value, $link) !!}</td>
                                                                @endif
                                                            </tr>
                                                        @endforeach
                                                    </table>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            @break

                            @case('note')
                                <tr>
                                    <td class="px" style="padding:{{ $top($i) }}px 48px {{ $bottom }}px 48px; {{ $sans }} font-size:14px; line-height:1.6; color:#535A52;">
                                        {!! implode('<br />', array_map(fn($l) => EmailDesign::inline($l), $block['lines'])) !!}
                                    </td>
                                </tr>
                            @break

                            @default
                                <tr>
                                    <td class="px" style="padding:{{ $i > 0 && $blocks[$i - 1]['type'] === 'paragraph' ? 0 : $top($i) }}px 48px {{ $bottom }}px 48px; {{ $sans }} font-size:16px; line-height:1.6; color:#3F4640;">
                                        <p style="margin:{{ $i > 0 && $blocks[$i - 1]['type'] === 'paragraph' ? '16px' : '0' }} 0 0 0;">{!! implode('<br />', array_map(fn($l) => EmailDesign::inline($l), $block['lines'])) !!}</p>
                                    </td>
                                </tr>
                        @endswitch
                    @endforeach

                    {{-- Footer --}}
                    <tr>
                        <td class="px" style="padding:26px 48px 30px 48px; border-top:1px solid #E2D9C4; {{ $sans }} font-size:13px; line-height:1.6; color:#535A52;">
                            <div style="{{ $serif }} font-size:20px; letter-spacing:2px; color:#151A16; padding-bottom:6px;">DPS<span style="color:#BFA15A;">.</span> <span style="{{ $sans }} font-size:11px; letter-spacing:3px; color:#3F4640;">PAYMENTS &middot; CAPITAL ADVISORY</span></div>
                            Questions? Call <a href="tel:+16468254477" style="color:#151A16; text-decoration:none;">(646) 825-4477</a> or email <a href="mailto:info@dpspayments.com" style="color:#151A16; text-decoration:none;">info@dpspayments.com</a>.<br>
                            &copy; {{ now()->year }} DPS Payments. All rights reserved.
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>

</html>
