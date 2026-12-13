<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $report['title'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        .header { border-bottom: 2px solid #0B1F3A; padding-bottom: 8px; margin-bottom: 14px; }
        .agency { font-size: 13px; font-weight: bold; color: #0B1F3A; text-transform: uppercase; }
        .subtitle { font-size: 11px; font-weight: bold; margin-top: 4px; color: #12315B; }
        .meta { font-size: 9px; color: #475569; margin-top: 3px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { background-color: #0B1F3A; color: #ffffff; text-align: left; padding: 6px 5px; font-size: 9px; border: 1px solid #0B1F3A; }
        td { padding: 5px; border: 1px solid #cbd5e1; font-size: 9px; vertical-align: top; }
        tr:nth-child(even) td { background-color: #f8fafc; }
        .num { text-align: right; white-space: nowrap; }
        .summary { margin-top: 12px; padding: 8px; background: #f1f5f9; border: 1px solid #cbd5e1; }
        .footer { margin-top: 18px; font-size: 8px; color: #64748b; text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <div class="agency">{{ $agencyName }}</div>
        <div class="subtitle">SIRUP BKK BANTEN — {{ $report['title'] }}</div>
        <div class="meta">Tahun Anggaran: {{ $fiscalYear->year }} ({{ $fiscalYear->name }}) | Dicetak oleh: {{ $user->name }} | Tanggal: {{ now()->format('d/m/Y H:i') }} WIB</div>
    </div>

    <table>
        <thead>
            <tr>
                @foreach($report['headings'] as $idx => $heading)
                    <th class="{{ in_array($idx, $report['numeric_columns'] ?? [], true) ? 'num' : '' }}">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($report['rows'] as $row)
                <tr>
                    @foreach($row as $idx => $cell)
                        @if(in_array($idx, $report['numeric_columns'] ?? [], true))
                            <td class="num">Rp{{ number_format((float) $cell, 0, ',', '.') }}</td>
                        @else
                            <td>{{ $cell }}</td>
                        @endif
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($report['headings']) }}" style="text-align:center;">Tidak ada data untuk filter yang dipilih.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if(!empty($report['summary']))
        <div class="summary">
            <strong>Ringkasan:</strong>
            @foreach($report['summary'] as $k => $v)
                <span style="margin-right: 16px;">
                    {{ ucwords(str_replace('_', ' ', $k)) }}:
                    <strong>{{ is_float($v) || str_contains($k, 'pagu') || str_contains($k, 'nilai') || str_contains($k, 'sisa') || str_contains($k, 'teralokasi') ? 'Rp' . number_format((float) $v, 0, ',', '.') : $v }}</strong>
                </span>
            @endforeach
        </div>
    @endif

    <div class="footer">Dokumen dihasilkan oleh SIRUP BKK BANTEN</div>
</body>
</html>
