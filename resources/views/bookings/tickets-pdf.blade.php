<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>E-Tiket {{ $booking->booking_code }}</title>
    <style>
        @page {
            margin: 28px;
        }

        body {
            color: #0f172a;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 11px;
        }

        h1 {
            color: #1d4ed8;
            font-size: 22px;
            margin: 0 0 5px;
        }

        .subtitle {
            color: #64748b;
            margin: 0 0 18px;
        }

        .summary,
        .ticket {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            margin-bottom: 14px;
            padding: 14px;
        }

        .summary table,
        .ticket table {
            border-collapse: collapse;
            width: 100%;
        }

        .summary td {
            padding: 4px 0;
        }

        .label {
            color: #64748b;
            width: 35%;
        }

        .value {
            font-weight: bold;
            text-align: right;
        }

        .ticket {
            page-break-inside: avoid;
        }

        .ticket-info {
            vertical-align: middle;
        }

        .ticket-code {
            color: #1d4ed8;
            font-family: monospace;
            font-size: 14px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .ticket-detail {
            color: #475569;
            line-height: 1.7;
        }

        .ticket-qr {
            text-align: right;
            vertical-align: middle;
            width: 150px;
        }

        .ticket-qr img {
            height: 130px;
            width: 130px;
        }

        .status {
            color: #047857;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <h1>E-Tiket Wisata</h1>
    <p class="subtitle">Simpan PDF ini dan tunjukkan QR tiket saat memasuki destinasi.</p>

    <div class="summary">
        <table>
            <tr>
                <td class="label">Kode pesanan</td>
                <td class="value">{{ $booking->booking_code }}</td>
            </tr>
            <tr>
                <td class="label">Pemesan</td>
                <td class="value">{{ $booking->customer_name }}</td>
            </tr>
            <tr>
                <td class="label">Tanggal kunjungan</td>
                <td class="value">{{ $booking->visit_date->locale('id')->translatedFormat('l, d F Y') }}</td>
            </tr>
            <tr>
                <td class="label">Total pembayaran</td>
                <td class="value">Rp {{ number_format((float) $booking->total_amount, 0, ',', '.') }}</td>
            </tr>
            @if ($booking->paid_at)
                <tr>
                    <td class="label">Dibayar pada</td>
                    <td class="value">{{ $booking->paid_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i') }} WIB</td>
                </tr>
            @endif
        </table>
    </div>

    @foreach ($tickets as $ticketData)
        @php($ticket = $ticketData['ticket'])
        <div class="ticket">
            <table>
                <tr>
                    <td class="ticket-info">
                        <div class="ticket-code">{{ $ticket->ticket_code }}</div>
                        <div class="ticket-detail">
                            Destinasi: {{ $ticket->bookingItem->ticketType->destination->name }}<br>
                            Kategori: {{ $ticket->bookingItem->ticketType->category }}<br>
                            Tanggal: {{ $ticket->visit_date->locale('id')->translatedFormat('d F Y') }}<br>
                            Status: <span class="status">{{ $ticketData['statusLabel'] }}</span>
                        </div>
                    </td>
                    <td class="ticket-qr">
                        <img src="{{ $ticketData['qrCodeDataUri'] }}" alt="QR tiket {{ $ticket->ticket_code }}">
                    </td>
                </tr>
            </table>
        </div>
    @endforeach
</body>
</html>
