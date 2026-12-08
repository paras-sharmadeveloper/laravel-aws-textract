<?php

namespace App\Services\MerchantApplication;

use App\Models\MerchantApplication\Application;
use App\Support\Phone;

/**
 * The PDF sent to the applicant once the agreement is signed: what they submitted and when
 * they signed. GHL's API has no download for the signed document itself, so this is built here.
 */
class AgreementCopyPdf
{
    public function render(Application $application): string
    {
        $tz = config('merchant-application.timezone');
        $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $row = fn($label, $value) => '<tr><td width="38%" style="color:#6B6B5E;">' . $e($label) . '</td><td width="62%">' . $e($value) . '</td></tr>';
        $section = fn($title, array $rows) => '<h3 style="font-size:11pt;color:#1F2A24;margin:0;">' . $e($title) . '</h3>'
            . '<table cellpadding="4" style="font-size:9.5pt;border-top:0.5px solid #D8CFB8;">' . implode('', $rows) . '</table><br>';

        $html = '<h1 style="font-size:17pt;color:#1F2A24;">Signed agreement confirmation</h1>'
            . '<p style="font-size:11pt;">Merchant Program Application and Agreement</p>'
            . '<p style="font-size:10pt;color:#6B6B5E;">For ' . $e($application->owner_first_name . ' ' . $application->owner_last_name)
            . ' · Version ' . $e(config('merchant-application.agreement_version')) . '</p><br>'
            . $section('Agreement', [
                $row('Status', 'Signed'),
                $row('Signed on', $application->signed_at?->timezone($tz)->format('M j, Y g:i A T')),
                $row('Application date', $application->created_at->timezone($tz)->format('M j, Y')),
                $row('DPS Representative', $application->affiliate?->name ?? 'DPS Payments'),
                $row('Document reference', $application->ghl_document_id),
            ])
            . $section('Business information', [
                $row('DBA name', $application->business_name),
                $row('Establishment type', $application->establishment_type),
                $row('Business address', $application->address),
                $row('Locations', $application->locations),
            ])
            . $section('Owner / guarantor information', [
                $row('Name', $application->owner_first_name . ' ' . $application->owner_last_name),
                $row('Cell phone', Phone::display($application->owner_phone)),
                $row('Email', $application->owner_email),
            ])
            . '<p style="font-size:8.5pt;color:#6B6B5E;">This copy lists the details you submitted with your application and the date you signed. '
            . 'The full terms, including the Program Fee, ACH authorization and Personal Guarantee, are in the agreement you signed. '
            . 'Reply to the email this came with if you would like the complete signed document.</p>';

        $pdf = new \TCPDF('P', 'mm', 'LETTER', true, 'UTF-8');
        $pdf->SetCreator('DPS Payments');
        $pdf->SetAuthor('DPS Payments');
        $pdf->SetTitle('Signed agreement confirmation');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(18, 18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetFont('helvetica', '', 10);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');

        return $pdf->Output('agreement.pdf', 'S');
    }
}
