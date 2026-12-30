<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $sop?->sop_code }} - {{ $sop?->title }}</title>
    <style>
        @page { margin: 36px 40px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1f2937; line-height: 1.55; }
        .header { border-bottom: 2px solid #1d4ed8; padding-bottom: 12px; margin-bottom: 16px; }
        .code { font-size: 10px; letter-spacing: 1px; text-transform: uppercase; color: #1d4ed8; font-weight: bold; }
        h1 { font-size: 18px; margin: 4px 0 8px; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        table.meta td { border: 1px solid #d1d5db; padding: 6px 8px; vertical-align: top; }
        table.meta td.label { width: 28%; background: #f3f4f6; font-weight: bold; color: #374151; }
        .content { font-size: 11px; }
        .content h1 { font-size: 16px; }
        .content h2 { font-size: 14px; }
        .content h3 { font-size: 12px; }
        .content table { width: 100%; border-collapse: collapse; margin: 8px 0; }
        .content th, .content td { border: 1px solid #9ca3af; padding: 5px 7px; text-align: left; vertical-align: top; }
        .content th { background: #f3f4f6; }
        .content blockquote { border-left: 3px solid #93c5fd; margin: 8px 0; padding: 4px 10px; color: #4b5563; }
        .content pre { background: #f3f4f6; padding: 8px; font-size: 10px; white-space: pre-wrap; }
        .footer { margin-top: 22px; border-top: 1px solid #d1d5db; padding-top: 8px; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <div class="code">Sistem Manajemen SOP &middot; {{ $sop?->sop_code }}</div>
        <h1>{{ $sop?->title }}</h1>
        <div>Versi {{ $version->version_number }} &middot; Status: {{ $version->approval_status->label() }}</div>
    </div>

    <table class="meta">
        <tr>
            <td class="label">Kode SOP</td>
            <td>{{ $sop?->sop_code }}</td>
            <td class="label">Versi</td>
            <td>{{ $version->version_number }}</td>
        </tr>
        <tr>
            <td class="label">Kategori</td>
            <td>{{ $sop?->category?->name ?? '-' }}</td>
            <td class="label">Departemen</td>
            <td>{{ $sop?->department?->name ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Tanggal Berlaku</td>
            <td>{{ $version->effective_date?->format('d-m-Y') ?? '-' }}</td>
            <td class="label">Review Berikutnya</td>
            <td>{{ $version->review_due_date?->format('d-m-Y') ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Dibuat Oleh</td>
            <td>{{ $version->creator?->name ?? '-' }}</td>
            <td class="label">Disetujui Oleh</td>
            <td>{{ $version->approver?->name ?? '-' }}</td>
        </tr>
        @if ($sop?->description)
            <tr>
                <td class="label">Deskripsi</td>
                <td colspan="3">{{ $sop->description }}</td>
            </tr>
        @endif
        @if ($version->changelog)
            <tr>
                <td class="label">Changelog</td>
                <td colspan="3">{{ $version->changelog }}</td>
            </tr>
        @endif
        @if ($version->file_name)
            <tr>
                <td class="label">Lampiran</td>
                <td colspan="3">{{ $version->file_name }}</td>
            </tr>
        @endif
    </table>

    <div class="content">
        @if (filled(strip_tags((string) $version->content)))
            {!! $version->content !!}
        @else
            <p>Tidak ada konten teks pada versi ini.</p>
        @endif
    </div>

    <div class="footer">
        Dicetak dari Sistem Manajemen SOP pada {{ now()->format('d-m-Y H:i') }} ({{ config('app.timezone') }}).
        Dokumen ini tidak terkendali bila dicetak; selalu rujuk versi terbaru pada sistem.
    </div>
</body>
</html>
