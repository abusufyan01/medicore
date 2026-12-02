<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Prescription {{ $prescription->prescription_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1f2937; margin: 24px; }
        .header { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 18px; }
        .header td { vertical-align: top; }
        .hospital-name { font-size: 20px; font-weight: bold; color: #0f172a; }
        .muted { color: #6b7280; font-size: 11px; }
        .rx-badge { font-size: 22px; font-weight: bold; text-align: right; color: #0f172a; }
        .meta { width: 100%; border: 1px solid #e5e7eb; border-radius: 6px; padding: 10px; margin-bottom: 18px; background: #f9fafb; }
        .meta td { vertical-align: top; width: 50%; padding: 3px 6px; }
        .rx-symbol { font-size: 22px; font-weight: bold; color: #0f172a; margin-bottom: 8px; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        .items-table th { background: #0f172a; color: #ffffff; text-align: left; padding: 8px; font-size: 11px; }
        .items-table td { border-bottom: 1px solid #e5e7eb; padding: 8px; vertical-align: top; }
        .cancelled-banner { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 8px 12px; border-radius: 4px; font-weight: bold; margin-bottom: 14px; }
        .footer { margin-top: 36px; border-top: 1px solid #e5e7eb; padding-top: 10px; font-size: 10px; color: #6b7280; }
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
                <div class="rx-badge">PRESCRIPTION</div>
                <div><strong>{{ $prescription->prescription_number }}</strong></div>
                <div class="muted">Issued: {{ $prescription->issued_at->format('Y-m-d H:i') }}</div>
                <div class="muted">Status: {{ strtoupper($prescription->status) }}</div>
            </td>
        </tr>
    </table>

    @if($prescription->status === 'cancelled')
        <div class="cancelled-banner">
            CANCELLED PRESCRIPTION — {{ $prescription->cancellation_reason }}
        </div>
    @endif

    <table class="meta">
        <tr>
            <td>
                <strong>Patient:</strong> {{ $prescription->patient->name }}<br>
                <span class="muted">Patient ID: {{ $prescription->patient->patient_number }}</span><br>
                <span class="muted">Gender / DOB: {{ ucfirst((string) $prescription->patient->gender) }} &bull; {{ $prescription->patient->date_of_birth?->format('Y-m-d') }}</span>
            </td>
            <td>
                <strong>Prescriber:</strong> {{ $prescription->doctor->name }}<br>
                <span class="muted">License #: {{ $prescription->doctor->license_number }}</span><br>
                <span class="muted">Department: {{ $prescription->doctor->department?->name ?? 'General' }}</span>
            </td>
        </tr>
    </table>

    <div class="rx-symbol">&#8478; Medications</div>

    <table class="items-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Medicine</th>
                <th>Dosage &amp; Route</th>
                <th>Frequency</th>
                <th>Duration</th>
                <th>Qty</th>
                <th>Instructions</th>
            </tr>
        </thead>
        <tbody>
            @foreach($prescription->items as $idx => $item)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td><strong>{{ $item->medicine_name_snapshot }}</strong></td>
                    <td>{{ $item->dosage }} ({{ strtoupper($item->route) }})</td>
                    <td>{{ $item->frequency }}</td>
                    <td>{{ $item->duration_days }} day(s)</td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ $item->instructions ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($prescription->notes)
        <p class="muted"><strong>Clinical Notes:</strong> {{ $prescription->notes }}</p>
    @endif

    <div class="footer">
        Doctor Signature: ___________________________ &nbsp;&nbsp;|&nbsp;&nbsp; {{ $hospital['name'] }}
    </div>
</body>
</html>