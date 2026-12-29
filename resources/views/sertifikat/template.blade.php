@php
    $bulanIndo = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    $formatTanggalPenuh = function ($date) use ($bulanIndo): string {
        if (!$date) {
            return '-';
        }
        $c = \Carbon\Carbon::parse($date);
        return $c->day . ' ' . ($bulanIndo[$c->month] ?? $c->format('F')) . ' ' . $c->year;
    };

    $startCarbon = $certificate->start_date ? \Carbon\Carbon::parse($certificate->start_date) : null;
    $endCarbon = $certificate->end_date ? \Carbon\Carbon::parse($certificate->end_date) : null;

    if ($startCarbon && $endCarbon) {
        if ($startCarbon->year === $endCarbon->year) {
            $periodeText = $startCarbon->day . ' ' . ($bulanIndo[$startCarbon->month] ?? $startCarbon->format('F'))
                . ' - ' . $endCarbon->day . ' ' . ($bulanIndo[$endCarbon->month] ?? $endCarbon->format('F'))
                . ' ' . $endCarbon->year;
        } else {
            $periodeText = $formatTanggalPenuh($startCarbon) . ' - ' . $formatTanggalPenuh($endCarbon);
        }
    } elseif ($startCarbon) {
        $periodeText = $formatTanggalPenuh($startCarbon);
    } elseif ($endCarbon) {
        $periodeText = $formatTanggalPenuh($endCarbon);
    } else {
        $periodeText = '-';
    }

    // Tanggal TTD sertifikat memakai end_date (fallback ke issue_date / hari ini jika kosong)
    $tanggalTtdText = $formatTanggalPenuh($endCarbon ?: ($certificate->issue_date ?: now()));
    $safeFilename = 'Sertifikat_Magang_' . preg_replace('/[^A-Za-z0-9_\-]+/', '_', trim($certificate->student_name ?: 'Peserta')) . '.pdf';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sertifikat Magang - {{ $certificate->student_name }} - BPS Kota Malang</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Libre+Baskerville:wght@700&family=Montserrat:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script defer src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script defer src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html, body {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            overflow-x: hidden;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: #e5e7eb;
            color: #111827;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 16px 12px 36px;
            gap: 14px;
        }

        /* Action Toolbar (tidak ikut tercetak / terunduh) */
        .toolbar {
            width: 100%;
            max-width: 1122px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 16px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            border-radius: 10px;
            text-decoration: none;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease, opacity 0.15s ease;
            border: 1px solid transparent;
        }

        .btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .btn:focus-visible {
            outline: 2px solid #23336b;
            outline-offset: 2px;
        }

        .btn-primary {
            background: #23336b;
            color: #ffffff;
        }

        .btn-primary:hover:not(:disabled) {
            background: #17234d;
        }

        .btn-secondary {
            background: #ffffff;
            color: #1f2937;
            border-color: #d1d5db;
        }

        .btn-secondary:hover:not(:disabled) {
            background: #f9fafb;
        }

        /* Responsive viewport wrapper agar stabil di HP, tablet, & desktop tanpa overflow */
        .cert-viewport {
            width: 100%;
            max-width: 1122px;
            position: relative;
            overflow: hidden;
            border-radius: 6px;
            box-shadow: 0 14px 36px rgba(15, 23, 42, 0.18);
            background: #ffffff;
        }

        .cert-scale-box {
            width: 1122px;
            height: 794px;
            transform-origin: top left;
        }

        /* Kanvas Sertifikat A4 Landscape (1122px x 794px = 297mm x 210mm @ 96dpi) */
        .certificate-page {
            position: relative;
            width: 1122px;
            height: 794px;
            background: #ffffff;
            overflow: hidden;
        }

        /* Background low-poly & ornamen sudut */
        .cert-bg-svg {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 1;
        }

        /* Konten Sertifikat */
        .cert-content {
            position: relative;
            z-index: 2;
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        /* Header Logo BPS (kiri atas) */
        .cert-header {
            padding: 24px 0 0 28px;
            display: flex;
            align-items: center;
            justify-content: flex-start;
        }

        .bps-logo {
            height: 76px;
            width: auto;
            object-fit: contain;
            display: block;
        }

        /* Bagian Tengah (Judul, Ribbon Nomor, Nama, Keterangan) */
        .cert-center {
            margin-top: 14px;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            padding: 0 72px;
        }

        .cert-title {
            font-family: 'Montserrat', sans-serif;
            font-size: 62px;
            font-weight: 800;
            color: #23336b;
            letter-spacing: 0.08em;
            line-height: 1.05;
            text-transform: uppercase;
        }

        .cert-ribbon-wrap {
            margin-top: 10px;
            position: relative;
            width: 575px;
            height: 52px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .cert-ribbon-svg {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
        }

        .cert-number {
            position: relative;
            z-index: 1;
            font-family: 'Montserrat', sans-serif;
            font-size: 23px;
            font-weight: 700;
            color: #23336b;
            letter-spacing: 0.06em;
        }

        .cert-label {
            margin-top: 30px;
            font-size: 21px;
            font-weight: 400;
            color: #111827;
        }

        .cert-name {
            margin-top: 14px;
            font-family: 'Libre Baskerville', Georgia, serif;
            font-size: 46px;
            font-weight: 700;
            color: #23336b;
            line-height: 1.2;
            max-width: 880px;
        }

        .cert-statement {
            margin-top: 30px;
            font-size: 19.5px;
            font-weight: 400;
            color: #111827;
            line-height: 1.55;
            max-width: 860px;
        }

        /* Blok Tanda Tangan */
        .cert-signature-wrap {
            margin-top: auto;
            margin-bottom: 52px;
            margin-left: auto;
            margin-right: 175px;
            width: 340px;
            text-align: center;
            color: #111827;
        }

        .sig-date-pos {
            font-size: 18.5px;
            font-weight: 400;
            line-height: 1.45;
        }

        .sig-space {
            height: 76px;
        }

        .sig-line {
            width: 262px;
            margin: 0 auto 7px;
            border-top: 1.5px solid #111827;
        }

        .sig-name {
            font-size: 18px;
            font-weight: 700;
            letter-spacing: 0.01em;
            color: #111827;
        }

        .sig-nip {
            margin-top: 2px;
            font-size: 16.5px;
            font-weight: 400;
            color: #111827;
        }

        @media (max-width: 640px) {
            body {
                padding: 12px 10px 28px;
            }

            .toolbar {
                flex-direction: column;
                align-items: stretch;
            }

            .toolbar-actions {
                width: 100%;
            }

            .toolbar-actions .btn {
                flex: 1 1 auto;
            }
        }

        /* Mode Cetak Langsung (hanya sertifikat A4 Landscape) */
        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
                display: block !important;
            }

            .toolbar {
                display: none !important;
            }

            .cert-viewport {
                max-width: none !important;
                width: 297mm !important;
                height: 210mm !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                overflow: hidden !important;
            }

            .cert-scale-box {
                transform: none !important;
                width: 297mm !important;
                height: 210mm !important;
            }

            .certificate-page {
                width: 297mm !important;
                height: 210mm !important;
                page-break-after: avoid !important;
            }

            @page {
                size: A4 landscape;
                margin: 0;
            }
        }
    </style>
</head>
<body>

    <!-- Action Toolbar (Hidden in Print & PDF Download) -->
    <div class="toolbar">
        <button type="button" onclick="handleBack()" class="btn btn-secondary">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            <span>Kembali</span>
        </button>

        <div class="toolbar-actions">
            <button type="button" id="btnDownloadPdf" onclick="downloadCertificatePdf()" class="btn btn-primary">
                <i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i>
                <span>Unduh PDF</span>
            </button>
            <button type="button" onclick="window.print()" class="btn btn-secondary">
                <i class="fa-solid fa-print" aria-hidden="true"></i>
                <span>Cetak</span>
            </button>
        </div>
    </div>

    <div class="cert-viewport" id="certViewport">
        <div class="cert-scale-box" id="certScaleBox">
            <div class="certificate-page" id="certificatePage">
                <!-- Background Low-Poly + Ornamen Sudut -->
                <svg class="cert-bg-svg" viewBox="0 0 1122 794" preserveAspectRatio="none" aria-hidden="true">
                    <defs>
                        <linearGradient id="bgBase" x1="0%" y1="0%" x2="100%" y2="100%">
                            <stop offset="0%" stop-color="#f7f8fa"/>
                            <stop offset="50%" stop-color="#ffffff"/>
                            <stop offset="100%" stop-color="#f1f3f6"/>
                        </linearGradient>
                        <pattern id="orangeStripes" width="9" height="9" patternUnits="userSpaceOnUse" patternTransform="rotate(-32)">
                            <line x1="0" y1="0" x2="0" y2="9" stroke="#f79432" stroke-width="3.2"/>
                        </pattern>
                        <filter id="softShadow" x="-15%" y="-15%" width="130%" height="130%">
                            <feDropShadow dx="2" dy="4" stdDeviation="4" flood-color="#0f172a" flood-opacity="0.16"/>
                        </filter>
                    </defs>

                    <rect width="1122" height="794" fill="url(#bgBase)"/>

                    <!-- Pola Low-Poly Halus -->
                    <g opacity="0.65">
                        <polygon points="0,0 260,0 140,185" fill="#f0f2f5"/>
                        <polygon points="260,0 510,0 385,155" fill="#fafbfc"/>
                        <polygon points="510,0 820,0 640,170" fill="#f3f5f8"/>
                        <polygon points="820,0 1122,0 960,180" fill="#eef0f4"/>
                        <polygon points="0,0 140,185 0,355" fill="#e9ecf0"/>
                        <polygon points="140,185 385,155 245,355" fill="#ffffff"/>
                        <polygon points="385,155 640,170 505,345" fill="#f7f8fa"/>
                        <polygon points="640,170 960,180 790,340" fill="#fcfcfd"/>
                        <polygon points="960,180 1122,0 1122,310" fill="#f4f6f9"/>
                        <polygon points="0,355 245,355 110,565" fill="#f2f4f7"/>
                        <polygon points="245,355 505,345 360,550" fill="#f9fafb"/>
                        <polygon points="505,345 790,340 650,555" fill="#ffffff"/>
                        <polygon points="790,340 1122,310 950,535" fill="#f1f3f7"/>
                        <polygon points="1122,310 1122,580 950,535" fill="#e7eaef"/>
                        <polygon points="0,355 110,565 0,794" fill="#eaedf2"/>
                        <polygon points="110,565 360,550 265,794" fill="#f5f6f9"/>
                        <polygon points="360,550 650,555 520,794" fill="#fafbfd"/>
                        <polygon points="650,555 950,535 790,794" fill="#f1f3f6"/>
                        <polygon points="950,535 1122,580 1122,794" fill="#eceff3"/>
                        <polygon points="265,794 520,794 360,550" fill="#f2f4f7"/>
                        <polygon points="520,794 790,794 650,555" fill="#f7f9fb"/>
                    </g>

                    <!-- Titik dekoratif tipis di kanan atas -->
                    <g fill="#ffffff" opacity="0.9">
                        <circle cx="1098" cy="28" r="3"/>
                        <circle cx="1112" cy="28" r="3"/>
                        <circle cx="1098" cy="45" r="3"/>
                        <circle cx="1112" cy="45" r="3"/>
                        <circle cx="1098" cy="62" r="3"/>
                        <circle cx="1112" cy="62" r="3"/>
                        <circle cx="1098" cy="79" r="3"/>
                        <circle cx="1112" cy="79" r="3"/>
                    </g>

                    <!-- Ornamen Sudut Kiri Bawah -->
                    <g>
                        <polygon points="0,562 258,794 0,794" fill="#1f3068"/>
                        <polygon points="0,632 180,794 0,794" fill="#172452" filter="url(#softShadow)"/>
                        <line x1="-22" y1="530" x2="122" y2="660" stroke="#f9a838" stroke-width="34" stroke-linecap="round"/>
                        <line x1="112" y1="742" x2="176" y2="800" stroke="#f9a838" stroke-width="34" stroke-linecap="round"/>
                        <g fill="#ffffff">
                            <circle cx="11" cy="700" r="2.8"/>
                            <circle cx="27" cy="700" r="2.8"/>
                            <circle cx="11" cy="716" r="2.8"/>
                            <circle cx="27" cy="716" r="2.8"/>
                            <circle cx="11" cy="732" r="2.8"/>
                            <circle cx="27" cy="732" r="2.8"/>
                            <circle cx="11" cy="748" r="2.8"/>
                            <circle cx="27" cy="748" r="2.8"/>
                            <circle cx="11" cy="764" r="2.8"/>
                            <circle cx="27" cy="764" r="2.8"/>
                        </g>
                    </g>

                    <!-- Ornamen Sudut Kanan Bawah -->
                    <g>
                        <polygon points="1032,592 1122,540 1122,644" fill="#f37c21"/>
                        <polygon points="1058,644 1122,684 1122,764 1058,742" fill="#f37c21"/>
                        <polygon points="1058,644 1116,614 1116,680" fill="#f9d029"/>
                        <polygon points="1058,742 1116,708 1116,776" fill="#f9d029"/>
                        <polygon points="964,696 1012,668 1012,724" fill="#f9d029"/>
                        <polygon points="1012,606 1054,630 1012,654" fill="#23336b"/>
                        <polygon points="924,752 956,734 956,770" fill="#23336b"/>
                        <polygon points="964,752 1054,700 1054,794 1020,794" fill="url(#orangeStripes)"/>
                        <polygon points="1020,794 1086,756 1122,776 1122,794" fill="#23336b"/>
                        <polygon points="1115,738 1122,734 1122,776 1115,772" fill="#23336b"/>
                    </g>
                </svg>

                <!-- Konten Teks & Logo -->
                <div class="cert-content">
                    <header class="cert-header">
                        <img src="{{ asset('logo-bps-malang.png') }}" alt="Badan Pusat Statistik Kota Malang" class="bps-logo" crossorigin="anonymous">
                    </header>

                    <main class="cert-center">
                        <h1 class="cert-title">SERTIFIKAT</h1>

                        <div class="cert-ribbon-wrap">
                            <svg class="cert-ribbon-svg" viewBox="0 0 575 52" preserveAspectRatio="none" aria-hidden="true">
                                <polygon points="0,0 575,0 555,26 575,52 0,52 20,26" fill="#fbb034"/>
                            </svg>
                            <span class="cert-number">{{ $certificate->certificate_number }}</span>
                        </div>

                        <p class="cert-label">Diberikan kepada :</p>
                        <h2 class="cert-name">{{ $certificate->student_name }}</h2>

                        <p class="cert-statement">
                            Telah melaksanakan Kegiatan Praktek Kerja Nyata di Badan Pusat Statistik<br>
                            Kota Malang terhitung mulai tanggal {{ $periodeText }}
                        </p>
                    </main>

                    <footer class="cert-signature-wrap">
                        <div class="sig-date-pos">
                            <div>Malang, {{ $tanggalTtdText }}</div>
                            <div>Kepala Badan Pusat Statistik</div>
                            <div>Kota Malang,</div>
                        </div>

                        <div class="sig-space" aria-hidden="true"></div>

                        <div class="sig-line"></div>
                        <div class="sig-name">UMAR SJAIFUDIN, M.Si.</div>
                        <div class="sig-nip">NIP. 197012161997031005</div>
                    </footer>
                </div>
            </div>
        </div>
    </div>

    <script>
        const CERT_BASE_WIDTH = 1122;
        const CERT_BASE_HEIGHT = 794;
        const PDF_FILENAME = @json($safeFilename);

        function fitCertificateToScreen() {
            const viewport = document.getElementById('certViewport');
            const scaleBox = document.getElementById('certScaleBox');
            if (!viewport || !scaleBox) return;

            const availableWidth = Math.min(viewport.clientWidth, CERT_BASE_WIDTH);
            const scale = availableWidth / CERT_BASE_WIDTH;

            scaleBox.style.transform = `scale(${scale})`;
            viewport.style.height = `${Math.round(CERT_BASE_HEIGHT * scale)}px`;
        }

        function handleBack() {
            if (window.history.length > 1) {
                window.history.back();
            } else {
                window.close();
            }
        }

        async function downloadCertificatePdf() {
            const btn = document.getElementById('btnDownloadPdf');
            const source = document.getElementById('certificatePage');
            if (!source) return;

            if (typeof window.html2canvas !== 'function' || !window.jspdf || !window.jspdf.jsPDF) {
                window.print();
                return;
            }

            const originalHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> <span>Menyiapkan PDF...</span>';
            }

            let cloneHost = null;
            try {
                if (document.fonts && document.fonts.ready) {
                    await document.fonts.ready;
                }

                // Render klon 1:1 di luar layar agar ukuran di HP tidak melonjak saat capture
                cloneHost = document.createElement('div');
                cloneHost.style.position = 'fixed';
                cloneHost.style.left = '-10000px';
                cloneHost.style.top = '0';
                cloneHost.style.width = `${CERT_BASE_WIDTH}px`;
                cloneHost.style.height = `${CERT_BASE_HEIGHT}px`;
                cloneHost.style.overflow = 'hidden';
                cloneHost.style.background = '#ffffff';
                cloneHost.style.zIndex = '-1';

                const clonedCert = source.cloneNode(true);
                clonedCert.removeAttribute('id');
                cloneHost.appendChild(clonedCert);
                document.body.appendChild(cloneHost);

                const canvas = await window.html2canvas(clonedCert, {
                    scale: 2,
                    width: CERT_BASE_WIDTH,
                    height: CERT_BASE_HEIGHT,
                    windowWidth: CERT_BASE_WIDTH,
                    windowHeight: CERT_BASE_HEIGHT,
                    useCORS: true,
                    backgroundColor: '#ffffff',
                    logging: false,
                });

                const imgData = canvas.toDataURL('image/png', 1.0);
                const { jsPDF } = window.jspdf;
                const pdf = new jsPDF({
                    orientation: 'landscape',
                    unit: 'mm',
                    format: 'a4',
                    compress: true,
                });

                pdf.addImage(imgData, 'PNG', 0, 0, 297, 210, undefined, 'FAST');
                pdf.save(PDF_FILENAME);
            } catch (err) {
                window.print();
            } finally {
                if (cloneHost && cloneHost.parentNode) {
                    cloneHost.parentNode.removeChild(cloneHost);
                }
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            }
        }

        window.addEventListener('resize', fitCertificateToScreen);
        window.addEventListener('orientationchange', fitCertificateToScreen);
        document.addEventListener('DOMContentLoaded', fitCertificateToScreen);
        fitCertificateToScreen();
    </script>
</body>
</html>
