<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1f2937; margin: 24px; }
        .header { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 20px; }
        .header td { vertical-align: top; }
        .hospital-name { font-size: 20px; font-weight: bold; color: #0f172a; }
        .muted { color: #6b7280; font-size: 11px; }
        .doc-title { font-size: 22px; font-weight: bold; text-align: right; color: #0f172a; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 10px; font-weight: bold; text-transform: uppercase; background: #e2e8f0; color: #0f172a; }
        .meta-table { width: 100%; margin-bottom: 20px; }
        .meta-table td { vertical-align: top; width: 50%; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .items-table th { background: #0f172a; color: #ffffff; text-align: left; padding: 8px; font-size: 11px; }
        .items-table td { border-bottom: 1px solid #e5e7eb; padding: 8px; }
        .num { text-align: right; }
        .totals-table { width: 45%; margin-left: auto; border-collapse: collapse; }
        .totals-table td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
        .totals-table tr.grand td { font-weight: bold; font-size: 14px; border-top: 2px solid #0f172a; border-bottom: 2px solid #0f172a; }
        .footer { margin-top: 36px; border-top: 1px solid #e5e7eb; padding-top: 10px; font-size: 10px; color: #6b7280; text-align: center; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                @if(!empty($hospital['logo_src']))
                    <img src="{{ $hospital['logo_src'] }}" alt="Logo" style="max-height: 48px; margin-bottom: 6px;"><br>
                @endif
                <div class="hospital-name">{{ $hospital['name'] }}</div>
                @if(!empty($hospital['address']))
                    <div class="muted">{{ $hospital['address'] }}</div>
                @endif
                @if(!empty($hospital['phone']))
                    <div class="muted">Tel: {{ $hospital['phone'] }}</div>
                @endif
            </td>
            <td style="text-align: right;">
                <div class="doc-title">INVOICE</div>
                <div><strong>{{ $invoice->invoice_number }}</strong></div>
                <div class="muted">Date: {{ ($invoice->issued_at ?? $invoice->created_at)?->format('Y-m-d') }}</div>
                <div style="margin-top: 4px;"><span class="badge">{{ str_replace('_', ' ', $invoice->status) }}</span></div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td>
                <strong>Billed To:</strong><br>
                {{ $invoice->patient->name }}<br>
                <span class="muted">Patient ID: {{ $invoice->patient->patient_number }}</span><br>
                <span class="muted">Phone: {{ $invoice->patient->phone }}</span>
            </td>
            <td style="text-align: right;">
                <strong>Currency:</strong> {{ $hospital['currency'] }}<br>
                @if($invoice->appointment_id)
                    <span class="muted">Appointment Ref: #{{ $invoice->appointment_id }}</span><br>
                @endif
                @if($invoice->admission_id)
                    <span class="muted">Admission Ref: #{{ $invoice->admission_id }}</span><br>
                @endif
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Description</th>
                <th class="num">Qty</th>
                <th class="num">Unit Price</th>
                <th class="num">Discount</th>
                <th class="num">Tax</th>
                <th class="num">Line Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $idx => $item)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num">{{ number_format((float) $item->unit_price, 2) }}</td>
                    <td class="num">{{ number_format((float) $item->discount_amount, 2) }}</td>
                    <td class="num">{{ number_format((float) $item->tax_amount, 2) }}</td>
                    <td class="num">{{ number_format((float) $item->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals-table">
        <tr>
            <td>Subtotal</td>
            <td class="num">{{ $hospital['currency'] }} {{ number_format((float) $invoice->subtotal, 2) }}</td>
        </tr>
        <tr>
            <td>Discount</td>
            <td class="num">- {{ $hospital['currency'] }} {{ number_format((float) $invoice->discount_amount, 2) }}</td>
        </tr>
        <tr>
            <td>Tax</td>
            <td class="num">{{ $hospital['currency'] }} {{ number_format((float) $invoice->tax_amount, 2) }}</td>
        </tr>
        <tr class="grand">
            <td>Total</td>
            <td class="num">{{ $hospital['currency'] }} {{ number_format((float) $invoice->total, 2) }}</td>
        </tr>
        <tr>
            <td>Paid Amount</td>
            <td class="num">{{ $hospital['currency'] }} {{ number_format((float) $invoice->paid_amount, 2) }}</td>
        </tr>
        <tr>
            <td><strong>Balance Due</strong></td>
            <td class="num"><strong>{{ $hospital['currency'] }} {{ $invoice->balanceDue() }}</strong></td>
        </tr>
    </table>

    @if($invoice->notes)
        <p class="muted" style="margin-top: 16px;"><strong>Notes:</strong> {{ $invoice->notes }}</p>
    @endif

    <div class="footer">
        Generated by {{ $hospital['name'] }} &bull; Computer-generated invoice document.
    </div>
</body>
</html>