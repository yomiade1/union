{{--
    The print view of a signed agreement (S4.23, ADR-013): rendered to a PDF by
    AgreementPdf with dompdf and never served to a browser, so its styles sit
    in a plain style block (dompdf reads little CSS: blocks, tables, simple
    rules). Agreement text comes from AgreementText (escaped, then paragraphs,
    lists and headings). No address or browser of the signer is printed.
--}}
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('partners.agreement.pdf.title') }}</title>
    <style>
        @page { margin: 22mm 18mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5pt; line-height: 1.45; color: #111111; }
        h1 { font-size: 17pt; margin: 0 0 4pt 0; }
        h2 { font-size: 12.5pt; margin: 16pt 0 6pt 0; }
        h3 { font-size: 11pt; margin: 12pt 0 4pt 0; }
        p { margin: 0 0 6pt 0; }
        ul { margin: 0 0 6pt 0; padding-left: 14pt; }
        .muted { color: #444444; }
        .parties { margin-top: 10pt; border-top: 1px solid #999999; padding-top: 8pt; }
        .signature { margin-top: 18pt; border: 1px solid #999999; width: 100%; border-collapse: collapse; }
        .signature td { padding: 5pt 7pt; border-bottom: 1px solid #dddddd; vertical-align: top; }
        .signature td.label { width: 34%; color: #444444; }
    </style>
</head>
<body>
    <h1>{{ __('partners.agreement.pdf.title') }}</h1>
    <p class="muted">{{ __('partners.agreement.version', ['version' => $version, 'date' => $effective]) }}</p>

    <div class="parties">
        <p>{{ __('partners.agreement.pdf.between') }}</p>
        <p><strong>{{ $brandName }}</strong>@if ($brandLegal !== '') ({{ $brandLegal }})@endif</p>
        @if ($brandAddress !== '')
            <p class="muted">{{ $brandAddress }}</p>
        @endif
        <p>{{ __('partners.agreement.pdf.and') }}</p>
        <p><strong>{{ $business }}</strong></p>
    </div>

    <h2>{{ __('partners.agreement.short') }}</h2>
    {{ $summary }}

    <h2>{{ __('partners.agreement.pdf.full') }}</h2>
    {{ $body }}

    <h2>{{ __('partners.agreement.pdf.signature') }}</h2>
    <table class="signature">
        <tr><td class="label">{{ __('partners.agreement.pdf.signed_name') }}</td><td>{{ $signedName }}</td></tr>
        <tr><td class="label">{{ __('partners.agreement.pdf.signed_at') }}</td><td>{{ $signedAt }}</td></tr>
        <tr><td class="label">{{ __('partners.agreement.pdf.account') }}</td><td>{{ $account }}</td></tr>
        <tr><td class="label">{{ __('partners.agreement.pdf.reference') }}</td><td>{{ $reference }}</td></tr>
    </table>
    <p class="muted">{{ __('partners.agreement.pdf.footer', ['business' => $business]) }}</p>
</body>
</html>
