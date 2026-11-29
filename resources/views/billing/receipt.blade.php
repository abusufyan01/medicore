<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt {{ $payment->payment_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1f2937; margin: 24px; }
        .header { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 20px; }
        .header td { vertical-align: top; }
        .hospital-name { font-size: 20px; font-weight: bold; color: #0f172a; }
        .muted { color: #6b7280; font-size: 11px; }
        .doc-title { font-size: 20px; font-weight: bold; text-align: right; color: #065f46; }
        .box { border: 1px solid #d1d5db; border-radius: 6px; padding: 14px; margin-bottom: 18px; }
        .detail-table { width: 100%; border-collapse: collapse; }
        .detail-table td { padding: 7px 6px; border-bottom: 1px solid #f3f4f6; }
        .detail-table td.label { font-weight: bold; width: 38%; color: #374151; }
        .amount-banner { background: #ecfdf5; border: 1px solid #a7f3d0; padding: 12px 16px; border-radius: 6px; font-size: 16px; font-weight: bold; color: #065f46; text-align: right; margin-top: 12px; }
        .footer { margin-top: 32px; border-top: 1px solid #e5e7eb; padding-top: 10px; font-size: 10px; color: #6b7280; text-align: center; }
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
                <div class="doc-title">{{ $payment->type === 'refund' ? 'REFUND VOUCHER' : 'PAYMENT RECEIPT' }}</div>
                <div><strong>{{ $payment->payment_number }}</strong></div>
                <div class="muted">Date: {{ $payment->paid_at->format('Y-m-d H:i') }}</div>
            </td>
        </tr>
    </table>

    <div class="box">
        <table class="detail-table">
            <tr>
                <td class="label">Patient Name</td>
                <td>{{ $invoice->patient->name }} ({{ $invoice->patient->patient_number }})</td>
            </tr>
            <tr>
                <td class="label">Invoice Number</td>
                <td>{{ $invoice->invoice_number }}</td>
            </tr>
            <tr>
                <td class="label">Transaction Type</td>
                <td>{{ ucfirst($payment->type) }} ({{ str_replace('_', ' ', $payment->status) }})</td>
            </tr>
            <tr>
                <td class="label">Payment Method</td>
                <td>{{ strtoupper($payment->method) }} @if($payment->gateway) ({{ ucfirst($payment->gateway) }}) @endif</td>
            </tr>
            @if($payment->reference)
                <tr>
                    <td class="label">Reference / Slip #</td>
                    <td>{{ $payment->reference }}</td>
                </tr>
            @endif
            <tr>
                <td class="label">Invoice Total</td>
                <td>{{ $hospital['currency'] }} {{ number_format((float) $invoice->total, 2) }}</td>
            </tr>
            <tr>
                <td class="label">Remaining Balance Due</td>
                <td>{{ $hospital['currency'] }} {{ $invoice->balanceDue() }}</td>
            </tr>
        </table>

        <div class="amount-banner">
            {{ $payment->type === 'refund' ? 'Amount Refunded' : 'Amount Received' }}:
            {{ $hospital['currency'] }} {{ number_format((float) $payment->amount, 2) }}
        </div>
    </div>

    @if($payment->notes)
        <p class="muted"><strong>Remarks:</strong> {{ $payment->notes }}</p>
    @endif

    <div class="footer">
        Thank you for choosing {{ $hospital['name'] }} &bull; Official System Receipt.
    </div>
</body>
</html>