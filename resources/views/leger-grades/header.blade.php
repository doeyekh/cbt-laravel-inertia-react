<table width="100%" style="border-collapse: collapse; border-bottom: 1pt solid #047857;">
    <tr>
        <td style="width: 12mm; text-align: left; vertical-align: middle;">
            @if ($logo_path)
            <img
                src="{{ $logo_path }}"
                alt="Logo Lembaga"
                style="width: 10mm; height: 10mm;">
            @endif
        </td>
        <td style="text-align: left; vertical-align: middle;">
            <div style="font-size: 8pt; font-weight: bold; color: #101111; text-transform: uppercase;">
                Rekap Nilai {{ $exam_type ?? '-' }}
            </div>
            <div style="font-size: 9pt; font-weight: bold; color: #064e3b; text-transform: uppercase;">
                
                {{ $school }}
            </div>
            <div style="font-size: 7pt; color: #475569;">
                Tahun Ajaran: {{ $academic_year ?? '-' }}
            </div>
        </td>
    </tr>
</table>
