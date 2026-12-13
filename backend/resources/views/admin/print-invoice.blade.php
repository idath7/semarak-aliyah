<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $defaultMode === 'receipt' ? 'Kwitansi Pembayaran' : 'Nota Invoice' }} - {{ $reg->reg_code }} | {{ $invoiceConfig['event_name'] ?? 'Semarak Aliyah XIV' }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="/assets/img/logo.png">

    <!-- Local Offline Fonts & Icons (Rule 5) -->
    <link rel="stylesheet" href="/assets/css/fonts.css">
    <link rel="stylesheet" href="/assets/vendor/remixicon/remixicon.css">
    <link rel="stylesheet" href="/assets/vendor/boxicons/css/boxicons.min.css">
    
    <!-- Local Offline QR Code Generator (qrcode.min.js - Rule 5) -->
    <script src="/assets/js/qrcode.min.js"></script>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background-color: #f1f5f9;
            font-family: 'Poppins', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #0f172a;
            display: flex;
            flex-direction: column;
            align-items: center;
            min-height: 100vh;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        /* Top Sticky Toolbar (Hidden on Print) */
        .no-print-toolbar {
            width: 100%;
            background-color: #ffffff;
            color: #0f172a;
            border-bottom: 1px solid #cbd5e1;
            padding: 10px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 999;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            gap: 12px;
            flex-wrap: wrap;
        }

        .toolbar-left, .toolbar-right {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .toolbar-btn {
            background-color: #f8fafc;
            color: #334155;
            border: 1px solid #cbd5e1;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12.5px;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        .toolbar-btn:hover {
            background-color: #e2e8f0;
            color: #0f172a;
            border-color: #94a3b8;
        }

        .toolbar-btn.btn-active {
            background-color: #2563eb;
            border-color: #2563eb;
            color: #ffffff;
            font-weight: 600;
        }

        .toolbar-btn.btn-print {
            background-color: #10b981;
            border-color: #10b981;
            color: #ffffff;
            font-weight: 600;
            box-shadow: 0 2px 6px rgba(16, 185, 129, 0.35);
        }
        .toolbar-btn.btn-print:hover {
            background-color: #059669;
            border-color: #059669;
        }

        .toggle-switch-wrap {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: #475569;
            cursor: pointer;
            user-select: none;
        }
        .toggle-switch-wrap input {
            cursor: pointer;
        }

        /* Outer Paper Viewport Wrapper */
        .paper-viewport {
            padding: 24px 12px 60px 12px;
            display: flex;
            justify-content: center;
            width: 100%;
        }

        /* A4 Document Sheet */
        .invoice-sheet {
            width: 210mm;
            min-height: 297mm;
            background-color: #ffffff;
            box-shadow: 0 10px 25px rgba(0,0,0,0.25);
            padding: 15mm 18mm;
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .d-none {
            display: none !important;
        }

        /* =========================================================================
           TEMA 1: FORMAL (KLASIK KOP SURAT DINAS & KEDINASAN)
           ========================================================================= */
        .kop-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding-bottom: 8px;
        }

        .kop-logo {
            height: var(--logo-size, 68px);
            width: auto;
            max-width: 140px;
            object-fit: contain;
            flex-shrink: 0;
        }

        .kop-logo-placeholder {
            width: var(--logo-size, 68px);
            height: 1px;
            flex-shrink: 0;
        }

        .kop-text {
            text-align: center;
            flex-grow: 1;
        }

        .kop-foundation {
            font-size: 11pt;
            font-weight: 700;
            color: #0f172a;
            letter-spacing: 0.5px;
        }

        .kop-committee {
            font-size: 10.5pt;
            font-weight: 700;
            color: #047857;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .kop-school {
            font-size: 13.5pt;
            font-weight: 800;
            color: #1e3a8a;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            margin: 1px 0;
        }

        .kop-accreditation {
            font-size: 8pt;
            font-weight: 600;
            color: #475569;
        }

        .kop-address {
            font-size: 7.5pt;
            color: #334155;
            margin-top: 1px;
        }

        .kop-contact {
            font-size: 7pt;
            color: #475569;
        }

        .double-divider {
            border-top: 2.5px solid #0f172a;
            border-bottom: 1px solid #0f172a;
            height: 4px;
            margin: 6px 0 14px 0;
        }

        .doc-title-wrapper {
            text-align: center;
            margin-bottom: 14px;
            position: relative;
        }

        .doc-title {
            font-size: 14pt;
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #0f172a;
            text-transform: uppercase;
        }

        .doc-number {
            font-size: 9.5pt;
            font-weight: 600;
            color: #334155;
            font-family: 'Courier New', Courier, monospace;
            margin-top: 2px;
        }

        .meta-grid {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 12px;
            margin-bottom: 14px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 14px;
        }

        .meta-block {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .meta-row {
            display: flex;
            font-size: 9pt;
            line-height: 1.35;
        }

        .meta-label {
            width: 140px;
            color: #64748b;
            font-weight: 500;
            flex-shrink: 0;
        }

        .meta-colon {
            width: 14px;
            color: #64748b;
            text-align: center;
            flex-shrink: 0;
        }

        .meta-value {
            color: #0f172a;
            font-weight: 600;
            flex-grow: 1;
        }

        .meta-block-right {
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .meta-right-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
            flex-grow: 1;
        }

        .qrcode-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 5px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.06);
            flex-shrink: 0;
        }

        .qrcode-box {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 72px;
            height: 72px;
        }

        .qrcode-label {
            font-size: 6pt;
            font-weight: 700;
            color: #475569;
            letter-spacing: 0.5px;
            margin-top: 2px;
            text-transform: uppercase;
        }

        .status-badge-stamp {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 8pt;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .status-badge-paid {
            background-color: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
        }
        .status-badge-pending {
            background-color: #fef9c3;
            color: #854d0e;
            border: 1px solid #fde047;
        }

        .formal-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
            margin-bottom: 12px;
        }

        .formal-table th {
            background-color: #f8fafc;
            color: #0f172a;
            font-weight: 700;
            text-align: center;
            padding: 7px 8px;
            border: 1px solid #cbd5e1;
            border-bottom: 2px solid #64748b;
            font-size: 8.5pt;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .formal-table td {
            padding: 7px 8px;
            border: 1px solid #cbd5e1;
            color: #1e293b;
            vertical-align: middle;
        }

        .col-center { text-align: center; }
        .col-right { text-align: right; }
        .col-left { text-align: left; }

        .total-summary-row td {
            font-weight: 800;
            background-color: #f1f5f9;
            font-size: 9.5pt;
            border-top: 2px solid #0f172a;
        }

        .grand-total-amount {
            color: #047857;
            font-size: 11pt;
            font-weight: 800;
        }

        .terbilang-box {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 4px solid #2563eb;
            padding: 8px 12px;
            border-radius: 4px;
            font-size: 8.5pt;
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .terbilang-label {
            font-weight: 700;
            color: #1e3a8a;
            text-transform: uppercase;
            flex-shrink: 0;
            font-size: 8pt;
        }

        .terbilang-text {
            font-style: italic;
            font-weight: 600;
            color: #0f172a;
        }

        .payment-info-box {
            background-color: #f0fdf4;
            border: 1px dashed #86efac;
            border-radius: 6px;
            padding: 9px 12px;
            font-size: 8pt;
            margin-bottom: 14px;
        }

        .payment-info-title {
            font-weight: 700;
            color: #166534;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
            font-size: 8.5pt;
            text-transform: uppercase;
        }

        .bank-accounts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 8px;
            margin-top: 5px;
        }

        .bank-card {
            background: #ffffff;
            border: 1px solid #bbf7d0;
            border-radius: 4px;
            padding: 5px 8px;
        }

        .bank-name { font-weight: 700; color: #166534; font-size: 8pt; }
        .bank-acc { font-family: monospace; font-size: 9.5pt; font-weight: 800; color: #0f172a; }
        .bank-holder { font-size: 7.5pt; color: #475569; }

        .signatures-section {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-top: 8px;
            padding: 0 10px;
            position: relative;
        }

        .sig-block {
            width: 220px;
            text-align: center;
            position: relative;
        }

        .sig-date {
            font-size: 8pt;
            color: #334155;
            margin-bottom: 2px;
        }

        .sig-title {
            font-size: 8.5pt;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 60px;
        }

        .sig-name {
            font-size: 9pt;
            font-weight: 800;
            color: #0f172a;
            text-decoration: underline;
        }

        .sig-role {
            font-size: 7.5pt;
            color: #64748b;
        }

        /* Stamps */
        .stamp-official {
            position: absolute;
            top: 18px;
            left: -15px;
            width: 82px;
            height: 82px;
            border: 2px solid var(--stamp-color, #2563eb);
            border-radius: 50%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: var(--stamp-color, #2563eb);
            opacity: 0.88;
            transform: rotate(var(--stamp-rotation, -8deg));
            pointer-events: none;
            user-select: none;
            z-index: 2;
        }

        .stamp-inner-circle {
            width: 70px;
            height: 70px;
            border: 1px dashed var(--stamp-color, #2563eb);
            border-radius: 50%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 2px;
        }

        .stamp-image-official {
            position: absolute;
            top: 15px;
            left: -15px;
            width: 84px;
            height: 84px;
            object-fit: contain;
            opacity: 0.88;
            transform: rotate(var(--stamp-rotation, -8deg));
            pointer-events: none;
            user-select: none;
            z-index: 2;
        }

        .sig-block.has-digital-seal .sig-title,
        .pro-sig-item.has-digital-seal .pro-sig-title {
            margin-bottom: 6px !important;
        }

        .stamp-qrcode-seal {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 6px;
            background: #ffffff;
            border: 1px solid #059669;
            border-radius: 4px;
            box-shadow: 0 1px 3px rgba(5, 150, 105, 0.1);
            z-index: 2;
            pointer-events: none;
            user-select: none;
            transform: none !important;
            margin: 4px auto 6px auto;
            text-align: left;
            max-width: 175px;
            box-sizing: border-box;
        }

        .stamp-qr-canvas {
            width: 40px !important;
            height: 40px !important;
            max-width: 40px !important;
            max-height: 40px !important;
            flex-shrink: 0;
            border-radius: 2px;
            display: block !important;
        }

        .stamp-qr-details {
            display: flex;
            flex-direction: column;
            text-align: left;
            line-height: 1.15;
            overflow: hidden;
        }

        .stamp-qr-badge {
            font-size: 5.2pt;
            font-weight: 800;
            color: #059669;
            letter-spacing: 0.2px;
            text-transform: uppercase;
            display: flex;
            align-items: center;
            gap: 2px;
            white-space: nowrap;
        }

        .stamp-qr-subtext {
            font-size: 4.8pt;
            font-weight: 600;
            color: #334155;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .stamp-qr-code {
            font-size: 5pt;
            font-weight: 700;
            color: #1e3a8a;
            margin-top: 1px;
            white-space: nowrap;
        }

        .sig-image-layer {
            position: absolute;
            top: 25px;
            left: 35px;
            height: 48px;
            max-width: 140px;
            object-fit: contain;
            pointer-events: none;
            z-index: 1;
        }

        .stamp-text-top { font-size: 5.5pt; font-weight: 800; text-transform: uppercase; }
        .stamp-star { font-size: 8pt; color: #2563eb; }
        .stamp-text-bot { font-size: 5pt; font-weight: 800; text-transform: uppercase; }

        .stamp-lunas-overlay {
            position: absolute;
            top: 15px;
            right: 0px;
            border: 3px double #dc2626;
            color: #dc2626;
            font-weight: 900;
            font-size: 15pt;
            letter-spacing: 2px;
            padding: 4px 14px;
            border-radius: 6px;
            transform: rotate(-14deg);
            opacity: 0.88;
            pointer-events: none;
            user-select: none;
            text-transform: uppercase;
            box-shadow: 0 0 0 1px #dc2626;
        }

        .document-footnote {
            margin-top: 16px;
            padding-top: 6px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 6.8pt;
            color: #64748b;
        }

        .doc-watermark {
            font-family: monospace;
            font-weight: 600;
        }

        /* =========================================================================
           TEMA 2: BISNIS (MODERN CORPORATE & EXECUTIVE SLEEK)
           ========================================================================= */
        .pro-top-accent {
            height: 4px;
            background: linear-gradient(90deg, #1e3a8a 0%, #2563eb 55%, #059669 100%);
            border-radius: 3px 3px 0 0;
            margin: -15mm -18mm 18px -18mm;
        }

        .pro-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding-bottom: 16px;
            border-bottom: 1px solid #e2e8f0;
            gap: 20px;
        }

        .pro-brand-wrap {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            flex: 1;
            min-width: 0;
        }

        .pro-brand-logo {
            height: var(--logo-size, 60px);
            width: auto;
            max-width: 112px;
            object-fit: contain;
            flex-shrink: 0;
        }

        .pro-brand-content {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .pro-brand-title {
            font-size: 11.5pt;
            font-weight: 700;
            color: #0f172a;
            letter-spacing: 0.15px;
            line-height: 1.2;
        }

        .pro-brand-school {
            font-size: 9pt;
            font-weight: 600;
            color: #1d4ed8;
            line-height: 1.25;
        }

        .pro-brand-details {
            font-size: 7.2pt;
            font-weight: 400;
            color: #64748b;
            line-height: 1.45;
            margin-top: 2px;
        }

        .pro-doc-header {
            text-align: right;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 6px;
            flex-shrink: 0;
        }

        .pro-doc-type-badge {
            font-size: 16.5pt;
            font-weight: 700;
            color: #0f172a;
            letter-spacing: 2px;
            line-height: 1.05;
            text-transform: uppercase;
        }

        .biz-doc-meta {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 3px;
            padding-right: 10px;
            border-right: 2.5px solid #2563eb;
        }

        .biz-doc-meta-row {
            display: inline-flex;
            align-items: baseline;
            gap: 8px;
            line-height: 1.3;
        }

        .biz-doc-meta-label {
            font-size: 7pt;
            font-weight: 500;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .biz-doc-meta-num {
            font-size: 8.6pt;
            font-weight: 600;
            color: #1e3a8a;
            font-variant-numeric: tabular-nums;
            letter-spacing: 0.35px;
        }

        .biz-doc-meta-val {
            font-size: 8.1pt;
            font-weight: 500;
            color: #334155;
            font-variant-numeric: tabular-nums;
        }

        .biz-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 7.2pt;
            font-weight: 600;
            letter-spacing: 0.45px;
            text-transform: uppercase;
            margin-top: 2px;
        }

        .biz-status-paid {
            background-color: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }

        .biz-status-pending {
            background-color: #fffbeb;
            color: #b45309;
            border: 1px solid #fde68a;
        }

        .pro-meta-section {
            display: grid;
            grid-template-columns: 1.2fr 0.8fr;
            gap: 14px;
            margin: 16px 0 16px 0;
        }

        .pro-card-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 11px 14px;
        }

        .pro-card-label {
            font-size: 6.9pt;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .pro-client-school {
            font-size: 10.5pt;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 4px;
            line-height: 1.25;
        }

        .pro-client-line {
            font-size: 8.1pt;
            font-weight: 400;
            color: #475569;
            line-height: 1.45;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .pro-client-line strong {
            font-weight: 500;
            color: #1e293b;
        }

        .pro-card-right-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            height: 100%;
        }

        .pro-quick-info {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex-grow: 1;
        }

        .pro-quick-row {
            display: flex;
            flex-direction: column;
        }
        .pro-quick-label {
            font-size: 6.7pt;
            font-weight: 500;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .pro-quick-val {
            font-size: 8.3pt;
            font-weight: 600;
            color: #0f172a;
        }

        .pro-qr-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 5px;
            flex-shrink: 0;
        }

        .pro-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
            font-weight: 400;
            margin-bottom: 14px;
        }

        .pro-table thead th {
            background-color: #f8fafc;
            color: #475569;
            font-weight: 600;
            font-size: 7.4pt;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            padding: 9px 10px;
            border-top: 1px solid #cbd5e1;
            border-bottom: 1.5px solid #cbd5e1;
        }

        .pro-table tbody td {
            padding: 12px 10px;
            border-bottom: 1px solid #e2e8f0;
            color: #334155;
            font-weight: 400;
            vertical-align: top;
        }

        .biz-item-title {
            font-size: 9pt;
            font-weight: 600;
            color: #0f172a;
            line-height: 1.3;
        }

        .biz-item-sub {
            font-size: 7.3pt;
            font-weight: 400;
            color: #64748b;
            margin-top: 3px;
        }

        .biz-scheme-pill {
            display: inline-block;
            padding: 2px 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            font-weight: 500;
            font-size: 7.5pt;
            color: #475569;
        }

        .biz-delegate-list {
            display: flex;
            flex-direction: column;
        }

        .biz-delegate-summary {
            font-size: 6.9pt;
            font-weight: 500;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 4px;
        }

        .biz-delegate-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 10px;
            padding: 3.5px 0;
            border-bottom: 1px dashed #e2e8f0;
            line-height: 1.35;
        }

        .biz-delegate-row:first-of-type {
            padding-top: 0;
        }

        .biz-delegate-row:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .biz-delegate-name-wrap {
            display: flex;
            align-items: baseline;
            gap: 6px;
            min-width: 0;
        }

        .biz-delegate-idx {
            font-size: 7.2pt;
            font-weight: 400;
            color: #94a3b8;
            font-variant-numeric: tabular-nums;
            flex-shrink: 0;
        }

        .biz-delegate-name {
            font-size: 8.2pt;
            font-weight: 500;
            color: #1e293b;
        }

        .biz-delegate-grade {
            font-size: 7pt;
            font-weight: 400;
            color: #475569;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 1px 6px;
            border-radius: 4px;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .biz-amount-cell {
            text-align: right;
            font-weight: 600;
            font-size: 9.2pt;
            color: #0f172a;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .pro-summary-split {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 14px;
            margin: 6px 0 14px 0;
            align-items: start;
        }

        .pro-terbilang-card {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #2563eb;
            border-radius: 6px;
            padding: 10px 12px;
            font-size: 8pt;
        }

        .pro-terbilang-title {
            font-weight: 600;
            color: #1e40af;
            font-size: 7pt;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 3px;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .pro-terbilang-quote {
            font-style: italic;
            font-weight: 500;
            color: #1e293b;
            line-height: 1.4;
        }

        .pro-calculation-card {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 12px;
        }

        .pro-calc-row {
            display: flex;
            justify-content: space-between;
            font-size: 8pt;
            font-weight: 400;
            color: #475569;
            padding: 3px 0;
            font-variant-numeric: tabular-nums;
        }

        .pro-calc-row span:last-child {
            font-weight: 500;
            color: #1e293b;
        }

        .pro-calc-total-box {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 12px;
            background-color: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            border-radius: 6px;
            margin-top: 6px;
        }

        .pro-total-val {
            font-size: 11.2pt;
            font-weight: 700;
            color: #047857;
            letter-spacing: 0.2px;
            font-variant-numeric: tabular-nums;
        }

        .pro-payment-box {
            background-color: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-left: 3px solid #10b981;
            border-radius: 6px;
            padding: 9px 12px;
            font-size: 8pt;
            margin-bottom: 14px;
        }

        .biz-bottom-block {
            margin-top: auto;
            padding-top: 12px;
        }

        .biz-signatures {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 36px;
            align-items: end;
            padding: 8px 10px 0 10px;
        }

        .biz-sig-col {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            position: relative;
        }

        .biz-sig-date {
            font-size: 7.5pt;
            font-weight: 400;
            color: #64748b;
            min-height: 15px;
            margin-bottom: 2px;
        }

        .biz-sig-role-top {
            font-size: 8.2pt;
            font-weight: 600;
            color: #334155;
            letter-spacing: 0.1px;
            margin-bottom: 4px;
        }

        .biz-sig-stage {
            height: 62px;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .biz-sig-stage .stamp-official {
            top: 50%;
            left: 50%;
            transform: translate(-105%, -52%) rotate(var(--stamp-rotation, -8deg));
            width: 72px;
            height: 72px;
        }

        .biz-sig-stage .stamp-inner-circle {
            width: 62px;
            height: 62px;
        }

        .biz-sig-stage .stamp-image-official {
            top: 50%;
            left: 50%;
            transform: translate(-105%, -52%) rotate(var(--stamp-rotation, -8deg));
            width: 74px;
            height: 74px;
        }

        .biz-sig-stage .sig-image-layer {
            position: relative;
            top: auto;
            left: auto;
            height: 46px;
            max-width: 140px;
            object-fit: contain;
        }

        .biz-sig-name {
            font-size: 9pt;
            font-weight: 600;
            color: #0f172a;
            border-bottom: 1px solid #cbd5e1;
            display: inline-block;
            padding: 0 14px 3px 14px;
            min-width: 170px;
            position: relative;
            z-index: 3;
        }

        .biz-sig-subrole {
            font-size: 7.4pt;
            font-weight: 400;
            color: #64748b;
            margin-top: 3px;
            position: relative;
            z-index: 3;
        }

        .biz-footer {
            margin-top: 18px;
            padding-top: 10px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
        }

        .biz-footer-left {
            flex: 1;
            min-width: 0;
        }

        .biz-footer-school {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 5px;
            font-size: 7.4pt;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 2px;
        }

        .biz-footer-note {
            font-size: 6.8pt;
            font-weight: 400;
            color: #64748b;
            line-height: 1.45;
        }

        .biz-footer-right {
            flex-shrink: 0;
            text-align: right;
            padding-left: 12px;
            border-left: 1px solid #e2e8f0;
        }

        .biz-footer-docid {
            font-family: 'Courier New', Courier, monospace;
            font-size: 6.9pt;
            font-weight: 600;
            color: #334155;
            letter-spacing: 0.2px;
        }

        .biz-footer-time {
            font-size: 6.5pt;
            font-weight: 400;
            color: #94a3b8;
            margin-top: 1px;
        }

        /* Dropdown Unduh Dokumen */
        .dropdown-download-wrapper {
            position: relative;
            display: inline-flex;
            align-items: center;
        }

        .download-dropdown-menu {
            position: absolute;
            top: calc(100% + 6px);
            right: 0;
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
            min-width: 250px;
            z-index: 1000;
            padding: 6px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .download-menu-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 8px 10px;
            border-radius: 6px;
            color: #0f172a;
            text-decoration: none;
            transition: background 0.15s ease;
            cursor: pointer;
        }
        .download-menu-item:hover {
            background-color: #f1f5f9;
        }
        .download-menu-item i {
            font-size: 18px;
            margin-top: 1px;
            flex-shrink: 0;
        }
        .menu-item-title {
            font-size: 12px;
            font-weight: 600;
            line-height: 1.25;
            color: #0f172a;
        }
        .menu-item-desc {
            font-size: 10.5px;
            color: #64748b;
            line-height: 1.3;
            margin-top: 2px;
        }

        /* Share Modal & Backdrop */
        .invoice-modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(15, 23, 42, 0.65);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1050;
            padding: 16px;
            backdrop-filter: blur(2px);
        }

        .invoice-modal-dialog {
            background-color: #ffffff;
            border-radius: 12px;
            max-width: 520px;
            width: 100%;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.25);
            border: 1px solid #cbd5e1;
            overflow: hidden;
            animation: modalFadeIn 0.2s ease-out;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(0.96); }
            to { opacity: 1; transform: scale(1); }
        }

        .invoice-modal-header {
            padding: 16px 20px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background-color: #f8fafc;
        }
        .invoice-modal-title {
            font-size: 15px;
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .invoice-modal-close {
            background: none;
            border: none;
            font-size: 20px;
            color: #64748b;
            cursor: pointer;
            padding: 4px;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .invoice-modal-close:hover {
            color: #0f172a;
            background-color: #e2e8f0;
        }
        .invoice-modal-body {
            padding: 20px;
        }
        .invoice-modal-desc {
            font-size: 12px;
            color: #475569;
            line-height: 1.5;
            margin-bottom: 16px;
        }
        .link-copy-box {
            display: flex;
            gap: 8px;
            margin-bottom: 16px;
        }
        .link-copy-input {
            flex: 1;
            padding: 8px 12px;
            font-size: 12px;
            border: 1.5px solid #cbd5e1;
            border-radius: 6px;
            background-color: #f8fafc;
            color: #0f172a;
            font-family: monospace;
            outline: none;
        }
        .link-copy-input:focus {
            border-color: #2563eb;
            background-color: #ffffff;
        }
        .btn-copy-action {
            background-color: #2563eb;
            color: #ffffff;
            border: none;
            padding: 8px 14px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.15s ease;
        }
        .btn-copy-action:hover {
            background-color: #1d4ed8;
        }
        .share-actions-row {
            display: flex;
            gap: 10px;
        }
        .btn-wa-share {
            flex: 1;
            background-color: #16a34a;
            color: #ffffff;
            border: none;
            padding: 10px 14px;
            border-radius: 6px;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
            transition: background 0.15s ease;
        }
        .btn-wa-share:hover {
            background-color: #15803d;
            color: #ffffff;
        }

        /* Toast Feedback */
        .invoice-toast {
            position: fixed;
            bottom: 24px;
            left: 50%;
            transform: translateX(-50%);
            background-color: #0f172a;
            color: #ffffff;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
            display: flex;
            align-items: center;
            gap: 8px;
            z-index: 1100;
            animation: toastPop 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }
        @keyframes toastPop {
            from { opacity: 0; transform: translate(-50%, 15px); }
            to { opacity: 1; transform: translate(-50%, 0); }
        }

        /* Print Media Styles */
        @media print {
            body {
                background: none !important;
                color: #000000 !important;
            }

            .no-print-toolbar, .invoice-modal-backdrop, .invoice-toast {
                display: none !important;
            }

            .paper-viewport {
                padding: 0 !important;
                margin: 0 !important;
                display: block !important;
            }

            .invoice-sheet {
                box-shadow: none !important;
                width: 100% !important;
                min-height: 100% !important;
                padding: 8mm 12mm !important;
                page-break-after: avoid;
            }

            .pro-top-accent {
                margin: -8mm -12mm 12px -12mm !important;
            }

            @page {
                size: A4 portrait;
                margin: 6mm 10mm;
            }
        }
    </style>
</head>
<body style="--stamp-color: {{ $invoiceConfig['stamp_color'] ?? '#2563eb' }}; --stamp-rotation: {{ $invoiceConfig['stamp_rotation'] ?? -8 }}deg; --logo-size: {{ $invoiceConfig['logo_size'] ?? 68 }}px;">

    @php
        // Proteksi Ketat Peran Admin: Hanya true jika eksplisit $isAdmin === true ATAU dibuka dari rute admin/* dengan auth web
        $isAdmin = (bool) (isset($isAdmin) ? $isAdmin : (request()->is('admin/*') && auth()->guard('web')->check()));

        $defaultBackUrl = request()->is('pendaftar/*')
            ? (Route::has('pendaftar.dashboard') ? route('pendaftar.dashboard') : url('/pendaftar/dashboard'))
            : ($isAdmin
                ? (Route::has('admin.pendaftar') ? route('admin.pendaftar') : url('/admin/pendaftar'))
                : url('/'));
        $referer = request()->headers->get('referer');
        $backUrl = (!empty($referer) && !str_contains($referer, '/invoice/')) ? $referer : $defaultBackUrl;

        $isPaid = $isPaid ?? in_array(strtolower($reg->payment_status ?? ''), ['lunas', 'paid', 'verified', 'terverifikasi', 'diterima']);

        // Penguncian Mode Mutlak: Pendaftar dan akses publik selalu terkunci sesuai status pembayaran riil
        if (!$isAdmin) {
            $defaultMode = $isPaid ? 'receipt' : 'invoice';
        }

        $signedUrl = $signedUrl ?? $reg->getSignedInvoiceUrl();
        $suggestedFilename = $suggestedFilename ?? $reg->getInvoiceFilename($defaultMode);

        $invoicePrintUrl = $signedUrl ?? (request()->is('pendaftar/*')
            ? (Route::has('pendaftar.invoice.print') ? route('pendaftar.invoice.print', ['id' => $reg->id]) : url('/pendaftar/invoice/' . $reg->id))
            : (Route::has('admin.invoice.print') ? route('admin.invoice.print', ['id' => $reg->id]) : url('/admin/invoice/' . $reg->id)));

        $eventEdition = $invoiceConfig['event_edition'] ?? 'XIV';
        $eventYear = $invoiceConfig['event_year'] ?? date('Y');
        $eventName = $invoiceConfig['event_name'] ?? "SEMARAK ALIYAH {$eventEdition} {$eventYear}";
        $dbSchoolName = $invoiceConfig['school_name'] ?? ($invoiceConfig['kop_school'] ?? 'MA Unggulan Wahid Hasyim Balung');
        $normalizedTheme = \App\Models\Setting::normalizeInvoiceTheme($defaultTheme ?? ($invoiceConfig['theme'] ?? 'formal'));
        $defaultTheme = $normalizedTheme;

        $clientConfigData = [
            'defaultTheme' => $defaultTheme,
            'defaultMode' => $defaultMode ?? 'invoice',
            'regCode' => (string) ($reg->reg_code ?? ''),
            'eventEdition' => (string) $eventEdition,
            'eventYear' => (string) $eventYear,
            'eventName' => (string) $eventName,
            'schoolName' => (string) ($reg->school_name ?? 'Kontingen'),
            'competitionTitle' => (string) ($reg->competition_title ?? '-'),
            'invoicePrintUrl' => $invoicePrintUrl,
            'signedUrl' => $signedUrl,
            'backUrl' => $backUrl,
            'slugRegCode' => \Illuminate\Support\Str::slug($reg->reg_code ?: ('ID-' . $reg->id), '_'),
            'slugSchoolName' => \Illuminate\Support\Str::slug($reg->school_name ?: 'Kontingen', '_'),
        ];
    @endphp

    <!-- Sticky Toolbar (Controls & Print Actions) -->
    <div class="no-print-toolbar">
        <div class="toolbar-left">
            <button type="button" class="toolbar-btn" onclick="closeInvoiceTab()" title="Tutup lembar cetak ini dan kembali ke aplikasi">
                <i class="ri-arrow-left-line"></i> Kembali
            </button>
            <span style="color: #94a3b8; font-size: 13px;">|</span>
            @if(empty($isThemeLocked))
            <span style="font-weight: 600; font-size: 13px;">
                Tema UI:
            </span>
            <button 
                type="button" 
                class="toolbar-btn {{ $defaultTheme === 'formal' ? 'btn-active' : '' }}" 
                id="btn-theme-formal"
                onclick="setTheme('formal')"
                title="Beralih ke Desain Formal (KOP Surat Klasik Kedinasan)"
            >
                <i class="ri-government-line"></i> Tema Formal
            </button>
            <button 
                type="button" 
                class="toolbar-btn {{ $defaultTheme === 'business' ? 'btn-active' : '' }}" 
                id="btn-theme-business"
                onclick="setTheme('business')"
                title="Beralih ke Desain Bisnis (Modern Corporate & Elegan)"
            >
                <i class="ri-briefcase-4-line text-warning"></i> Tema Bisnis
            </button>
            @else
            <div style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; background-color: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; font-weight: 600; color: #334155;">
                <i class="ri-lock-2-fill" style="color: #2563eb; font-size: 13px;"></i>
                <span>Tema Ditetapkan: <strong style="color: #0f172a;">{{ $defaultTheme === 'business' ? 'Bisnis' : 'Formal' }}</strong></span>
            </div>
            @endif
            <span style="color: #94a3b8; font-size: 13px;">|</span>
            @if($isAdmin)
                <span style="font-weight: 600; font-size: 13px;">
                    Mode:
                </span>
                <button 
                    type="button" 
                    class="toolbar-btn {{ $defaultMode === 'invoice' ? 'btn-active' : '' }}" 
                    id="btn-mode-invoice"
                    onclick="setDocumentMode('invoice')"
                >
                    <i class="ri-file-list-line"></i> Nota Tagihan (Invoice)
                </button>
                <button 
                    type="button" 
                    class="toolbar-btn {{ $defaultMode === 'receipt' ? 'btn-active' : '' }}" 
                    id="btn-mode-receipt"
                    onclick="setDocumentMode('receipt')"
                >
                    <i class="ri-receipt-line"></i> Kwitansi Lunas (Receipt)
                </button>
            @else
                @if($isPaid)
                    <div style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; background-color: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px; font-size: 12px; font-weight: 700; color: #065f46;">
                        <i class="ri-checkbox-circle-fill" style="color: #10b981; font-size: 14px;"></i>
                        <span>Dokumen: <strong style="color: #047857;">Kwitansi Lunas Resmi</strong></span>
                    </div>
                @else
                    <div style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; font-size: 12px; font-weight: 700; color: #92400e;">
                        <i class="ri-time-fill" style="color: #d97706; font-size: 14px;"></i>
                        <span>Dokumen: <strong style="color: #b45309;">Nota Tagihan (Belum Lunas)</strong></span>
                    </div>
                @endif
            @endif
        </div>

        <div class="toolbar-right">
            @if($isAdmin)
                <label class="toggle-switch-wrap" title="Tampilkan stempel resmi panitia">
                    <input type="checkbox" id="chk-stamp" checked onchange="toggleStamp(this.checked)">
                    <span>Stempel</span>
                </label>
                <label class="toggle-switch-wrap {{ $defaultTheme === 'business' ? 'd-none' : '' }}" id="wrap-chk-lunas-stamp" title="Tampilkan cap tanda lunas (khusus Tema Formal)">
                    <input type="checkbox" id="chk-lunas-stamp" checked onchange="toggleLunasStamp(this.checked)">
                    <span>Cap LUNAS</span>
                </label>
                <span style="color: #94a3b8; font-size: 13px;">|</span>
            @endif

            <!-- Tombol Bagikan / Salin Tautan Resmi -->
            <button type="button" class="toolbar-btn btn-share" onclick="handleShareInvoice()" title="Salin atau bagikan tautan resmi nota ini (dapat dibuka tanpa login)">
                <i class="ri-share-forward-line" style="color: #2563eb;"></i> <span>Bagikan</span>
            </button>

            <!-- Dropdown Unduh Dokumen (PDF Resmi & Dokumen Offline HTML) -->
            <div class="dropdown-download-wrapper">
                <button type="button" class="toolbar-btn btn-download" onclick="downloadInvoicePdf()" title="Unduh berkas PDF A4 resmi">
                    <i class="ri-download-2-line" style="color: #10b981;"></i> <span>Unduh PDF</span>
                </button>
                <button type="button" class="toolbar-btn" onclick="toggleDownloadDropdown(event)" title="Opsi unduh dokumen" style="padding-left: 6px; padding-right: 6px; margin-left: -4px;">
                    <i class="ri-arrow-down-s-line"></i>
                </button>
                <div id="download-dropdown-menu" class="download-dropdown-menu d-none">
                    <div onclick="downloadInvoicePdf(); closeDownloadDropdown();" class="download-menu-item">
                        <i class="ri-file-pdf-line" style="color: #ef4444;"></i>
                        <div>
                            <div class="menu-item-title">Unduh Berkas PDF (.pdf)</div>
                            <div class="menu-item-desc">Standar dokumen A4 tajam & presisi</div>
                        </div>
                    </div>
                    <div onclick="downloadInvoiceHtml(); closeDownloadDropdown();" class="download-menu-item">
                        <i class="ri-html5-line" style="color: #2563eb;"></i>
                        <div>
                            <div class="menu-item-title">Unduh Berkas Mandiri (.html)</div>
                            <div class="menu-item-desc">Arsip offline, buka tanpa internet</div>
                        </div>
                    </div>
                </div>
            </div>

            @if($isAdmin)
                <a href="{{ route('admin.settings.kop-invoice') }}" target="_blank" class="toolbar-btn" title="Sesuaikan KOP Surat, Logo, & Stempel">
                    <i class="ri-settings-3-line"></i> Kustomisasi
                </a>
            @endif
            <button type="button" class="toolbar-btn btn-print" onclick="window.print()" title="Cetak langsung menggunakan printer">
                <i class="ri-printer-line"></i> <span>Cetak</span>
            </button>
        </div>
    </div>

    <!-- Paper Viewport Container -->
    <div class="paper-viewport">
        <div class="invoice-sheet" id="invoice-sheet">
            
            <!-- =========================================================================
                 1. TEMA FORMAL WRAPPER (KLASIK SURAT RESMI KEDINASAN)
                 ========================================================================= -->
            <div id="theme-formal-wrapper" class="{{ $defaultTheme === 'formal' ? '' : 'd-none' }}">
                <div>
                    <!-- KOP SURAT RESMI -->
                    <div class="kop-wrapper">
                        <img src="{{ $invoiceConfig['logo_left'] ?? '/assets/img/logo.png' }}" alt="Logo Madrasah" class="kop-logo" />

                        <div class="kop-text">
                            @if(!empty(trim($invoiceConfig['kop_foundation'] ?? '')))
                                <div class="kop-foundation">{{ $invoiceConfig['kop_foundation'] }}</div>
                            @endif
                            @if(!empty(trim($invoiceConfig['kop_committee'] ?? '')))
                                <div class="kop-committee">{{ $invoiceConfig['kop_committee'] }}</div>
                            @endif
                            @if(!empty(trim($invoiceConfig['kop_school'] ?? '')))
                                <div class="kop-school">{{ $invoiceConfig['kop_school'] }}</div>
                            @endif
                            @if(!empty(trim($invoiceConfig['kop_accreditation'] ?? '')))
                                <div class="kop-accreditation">{{ $invoiceConfig['kop_accreditation'] }}</div>
                            @endif
                            @if(!empty(trim($invoiceConfig['kop_address'] ?? '')))
                                <div class="kop-address">{{ $invoiceConfig['kop_address'] }}</div>
                            @endif
                            @if(!empty(trim($invoiceConfig['kop_contact'] ?? '')))
                                <div class="kop-contact">{{ $invoiceConfig['kop_contact'] }}</div>
                            @endif
                        </div>

                        @if(!empty($invoiceConfig['show_logo_right']))
                            <img src="{{ $invoiceConfig['logo_right'] ?? '/assets/img/logo.png' }}" alt="Logo Semarak" class="kop-logo" />
                        @else
                            <div class="kop-logo-placeholder"></div>
                        @endif
                    </div>

                    <!-- Double Divider Line -->
                    <div class="double-divider"></div>

                    <!-- JUDUL DOKUMEN & NOMOR -->
                    <div class="doc-title-wrapper">
                        <h2 class="doc-title" id="rendered-doc-title">
                            {{ $defaultMode === 'receipt' ? 'KWITANSI TANDA TERIMA PEMBAYARAN RESMI' : 'NOTA TAGIHAN BIAYA PENDAFTARAN' }}
                        </h2>
                        <div class="doc-number" id="rendered-doc-number">
                            {{ $defaultMode === 'receipt' ? "Nomor Kwitansi: KW/SA-{$eventEdition}/{$eventYear}/" . $reg->reg_code : "Nomor Invoice: INV/SA-{$eventEdition}/{$eventYear}/" . $reg->reg_code }}
                        </div>
                    </div>

                    <!-- METADATA INFO GRID -->
                    <div class="meta-grid">
                        <div class="meta-block">
                            <div class="meta-row">
                                <span class="meta-label" id="rendered-target-label">
                                    {{ $defaultMode === 'receipt' ? 'Telah Diterima Dari' : 'Ditagihkan Kepada' }}
                                </span>
                                <span class="meta-colon">:</span>
                                <span class="meta-value" style="font-size: 10pt; color: #1e3a8a;">{{ $reg->school_name ?: '-' }}</span>
                            </div>
                            <div class="meta-row">
                                <span class="meta-label">Guru Pendamping / PIC</span>
                                <span class="meta-colon">:</span>
                                <span class="meta-value">{{ $reg->mentor_name ?: ($reg->assigned_name ?: '-') }}</span>
                            </div>
                            <div class="meta-row">
                                <span class="meta-label">No. Telepon / WhatsApp</span>
                                <span class="meta-colon">:</span>
                                <span class="meta-value">{{ $reg->mentor_wa ?: ($reg->assigned_phone ?: '-') }}</span>
                            </div>
                            <div class="meta-row">
                                <span class="meta-label">Skema Pendaftaran</span>
                                <span class="meta-colon">:</span>
                                <span class="meta-value">{{ $reg->package_type ?: 'Paket Reguler (Satuan)' }}</span>
                            </div>
                        </div>

                        <div class="meta-block meta-block-right">
                            <div class="meta-right-info">
                                <div class="meta-row">
                                    <span class="meta-label">Tanggal Terbit</span>
                                    <span class="meta-colon">:</span>
                                    <span class="meta-value">{{ $reg->created_at ? $reg->created_at->format('d/m/Y') : date('d/m/Y') }}</span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">Kode Registrasi</span>
                                    <span class="meta-colon">:</span>
                                    <span class="meta-value font-monospace" style="color: #047857;">{{ $reg->reg_code }}</span>
                                </div>
                                <div class="meta-row">
                                    <span class="meta-label">Status Transaksi</span>
                                    <span class="meta-colon">:</span>
                                    <span class="meta-value" id="rendered-status-badge">
                                        @if($isPaid)
                                            <span class="status-badge-stamp status-badge-paid"><i class="ri-checkbox-circle-fill me-0.5"></i> LUNAS / TERVERIFIKASI</span>
                                        @else
                                            <span class="status-badge-stamp status-badge-pending"><i class="ri-time-fill me-0.5"></i> MENUNGGU PEMBAYARAN</span>
                                        @endif
                                    </span>
                                </div>
                            </div>

                            <div class="qrcode-wrapper">
                                <div class="qrcode-box">
                                    <canvas id="qrcode-element-formal"></canvas>
                                </div>
                                <div class="qrcode-label font-monospace">SCAN VALIDASI</div>
                            </div>
                        </div>
                    </div>

                    <!-- TABEL RINCIAN BIAYA PENDAFTARAN -->
                    <table class="formal-table">
                        <thead>
                            <tr>
                                <th style="width: 38px;">No</th>
                                <th style="width: 250px;">Deskripsi Layanan / Cabang Lomba</th>
                                <th style="width: 140px;">Kategori / Skema</th>
                                <th>Delegasi Peserta / Keterangan</th>
                                <th style="width: 120px;" class="col-right">Jumlah (Rp)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="col-center">1</td>
                                <td>
                                    <strong>{{ $reg->competition_title ?: 'Pendaftaran Cabang Lomba' }}</strong>
                                    <div style="font-size: 7.5pt; color: #64748b; margin-top: 1px;">
                                        Kode Unik: {{ $reg->reg_code }}
                                    </div>
                                </td>
                                <td class="col-center">
                                    <span style="font-weight: 600;">{{ $reg->package_type ?: 'Reguler (Satuan)' }}</span>
                                </td>
                                <td>
                                    @php $cleanDelegates = $reg->clean_delegates; @endphp
                                    @if(!empty($cleanDelegates))
                                        <div style="display: flex; flex-direction: column; gap: 3px;">
                                            @foreach($cleanDelegates as $dIdx => $del)
                                                <div style="font-size: 8.5pt; line-height: 1.3;">
                                                    <span style="font-weight: 600; color: #0f172a;">{{ count($cleanDelegates) > 1 ? ($dIdx + 1) . '. ' : '' }}{{ $del['name'] }}</span>
                                                    @if(!empty($del['grade']) && $del['grade'] !== '-')
                                                        <span style="color: #475569; font-size: 7.8pt; background-color: #f1f5f9; border: 1px solid #e2e8f0; padding: 1px 5px; border-radius: 3px; margin-left: 3px; font-weight: 500;">
                                                            {{ $del['grade'] }}
                                                        </span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @elseif($reg->participants_names)
                                        <div style="font-size: 8.5pt;">{{ $reg->participants_names }}</div>
                                    @else
                                        <span style="color: #94a3b8; font-style: italic;">Data delegasi tercatat di sistem</span>
                                    @endif
                                </td>
                                <td class="col-right fw-bold">
                                    Rp {{ number_format((int) $reg->total_fee, 0, ',', '.') }}
                                </td>
                            </tr>

                            <tr class="total-summary-row">
                                <td colspan="4" class="col-right">
                                    TOTAL BIAYA PENDAFTARAN
                                </td>
                                <td class="col-right grand-total-amount">
                                    Rp {{ number_format((int) $reg->total_fee, 0, ',', '.') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- KOTAK TERBILANG -->
                    <div class="terbilang-box">
                        <span class="terbilang-label">Terbilang:</span>
                        <span class="terbilang-text"># {{ $terbilang }} Rupiah #</span>
                    </div>

                    <!-- INFORMASI PEMBAYARAN & REKENING RESMI -->
                    <div class="payment-info-box {{ $defaultMode === 'receipt' ? 'd-none' : '' }}" id="payment-instructions-box">
                        <div class="payment-info-title">
                            <i class="ri-bank-card-line"></i> Instruksi & Rekening Pembayaran Resmi Panitia
                        </div>
                        <div>
                            Silakan melakukan pembayaran sesuai nominal di atas ke salah satu rekening resmi Panitia {{ $eventName }} berikut:
                        </div>
                        <div class="bank-accounts-grid">
                            @if(!empty($bankAccounts))
                                @foreach($bankAccounts as $acc)
                                    <div class="bank-card">
                                        <div class="bank-name">{{ $acc['bank_name'] ?? 'Bank' }}</div>
                                        <div class="bank-acc">{{ $acc['account_number'] ?? '-' }}</div>
                                        <div class="bank-holder">a.n {{ $acc['account_holder'] ?? 'Panitia Semarak Aliyah' }}</div>
                                    </div>
                                @endforeach
                            @else
                                <div class="bank-card">
                                    <div class="bank-name">Rekening Panitia</div>
                                    <div class="bank-acc" style="font-size: 8pt; color: #64748b;">(Hubungi Bendahara)</div>
                                    <div class="bank-holder">Panitia Semarak Aliyah</div>
                                </div>
                            @endif
                        </div>
                        <div style="margin-top: 6px; font-size: 7.2pt; color: #166534;">
                            <em>*Harap cantumkan Kode Registrasi <strong>{{ $reg->reg_code }}</strong> pada berita transfer, lalu unggah bukti transfer di dashboard pendaftar atau kirim ke WhatsApp Bendahara.</em>
                        </div>
                    </div>
                </div>

                <!-- TANDA TANGAN FORMAL -->
                <div>
                    <div class="signatures-section">
                        <div class="sig-block">
                            <div class="sig-date">&nbsp;</div>
                            <div class="sig-title" id="sig-title-payer">
                                {{ $defaultMode === 'receipt' ? 'Penyetor / Pembina Kontingen,' : 'Penerima Tagihan,' }}
                            </div>
                            <div class="sig-name">{{ $reg->mentor_name ?: 'Pembina Kontingen' }}</div>
                            <div class="sig-role">{{ $reg->school_name ?: 'Sekolah / Madrasah Peserta' }}</div>
                        </div>

                        <div class="sig-block {{ ($invoiceConfig['stamp_type'] ?? 'custom') === 'qrcode' ? 'has-digital-seal' : '' }}">
                            <div class="sig-date">{{ $invoiceConfig['sig_city'] ?? 'Balung - Jember' }}, {{ date('d/m/Y') }}</div>
                            <div class="sig-title">
                                {{ $invoiceConfig['treasurer_role'] ?? 'Bendahara Pelaksana' }},<br>
                                @if(!empty($invoiceConfig['treasurer_subrole']))
                                    <span style="font-weight: 500; font-size: 7.5pt; color: #475569;">{{ $invoiceConfig['treasurer_subrole'] }}</span>
                                @endif
                            </div>

                            <!-- Cap Stempel Panitia (Kustom vs QR Code Terverifikasi - Formal) -->
                            @if(($invoiceConfig['stamp_type'] ?? 'custom') === 'qrcode')
                                <div class="stamp-qrcode-seal stamp-container-all">
                                    <canvas id="stamp-qrcode-canvas-formal" class="stamp-qr-canvas"></canvas>
                                    <div class="stamp-qr-details">
                                        <div class="stamp-qr-badge"><i class="ri-shield-check-fill"></i> DIVERIFIKASI RESMI</div>
                                        <div class="stamp-qr-subtext">{{ $invoiceConfig['stamp_top_text'] ?? 'SEMARAK ALIYAH XIV' }}</div>
                                        <div class="stamp-qr-code font-monospace">{{ $reg->reg_code }}</div>
                                    </div>
                                </div>
                            @elseif(($invoiceConfig['stamp_mode'] ?? 'digital') === 'image' && !empty($invoiceConfig['stamp_image']))
                                <img 
                                    src="{{ $invoiceConfig['stamp_image'] }}" 
                                    alt="Stempel Panitia" 
                                    class="stamp-image-official stamp-container-all" 
                                />
                            @else
                                <div class="stamp-official stamp-container-all">
                                    <div class="stamp-inner-circle">
                                        <div class="stamp-text-top">{{ $invoiceConfig['stamp_top_text'] ?? 'SEMARAK ALIYAH XIV' }}</div>
                                        <div class="stamp-star">{{ $invoiceConfig['stamp_center_text'] ?? '★' }}</div>
                                        <div class="stamp-text-bot">{{ $invoiceConfig['stamp_bottom_text'] ?? 'MA WAHID HASYIM' }}</div>
                                    </div>
                                </div>
                            @endif

                            <!-- Scan Tanda Tangan Gambar (Opsional) -->
                            @if(!empty($invoiceConfig['signature_image']))
                                <img src="{{ $invoiceConfig['signature_image'] }}" alt="Tanda Tangan Bendahara" class="sig-image-layer" />
                            @endif

                            <!-- Cap Lunas Overlay (Hanya untuk Mode Kwitansi) -->
                            <div class="stamp-lunas-overlay lunas-stamp-all {{ $defaultMode === 'receipt' ? '' : 'd-none' }}">
                                LUNAS
                            </div>

                            <div class="sig-name" style="position: relative; z-index: 3;">{{ $invoiceConfig['treasurer_name'] ?? $treasurerName }}</div>
                            <div class="sig-role" style="position: relative; z-index: 3;">{{ $invoiceConfig['treasurer_role'] ?? $treasurerRole }}</div>
                        </div>
                    </div>

                    <!-- CATATAN KAKI RESMI -->
                    <div class="document-footnote">
                        <span>
                            {{ $invoiceConfig['footer_note'] }}
                        </span>
                        <span class="doc-watermark">
                            ID: SA-{{ $eventEdition }}/{{ $reg->reg_code }}/{{ date('YmdHi') }}
                        </span>
                    </div>
                </div>
            </div>


            <!-- =========================================================================
                 2. TEMA BISNIS WRAPPER (MODERN CORPORATE & EXECUTIVE SLEEK)
                 ========================================================================= -->
            <div id="theme-business-wrapper" class="{{ $defaultTheme === 'business' ? '' : 'd-none' }}" style="display: flex; flex-direction: column; flex: 1; justify-content: space-between;">
                <div>
                    <!-- Top Accent Bar -->
                    <div class="pro-top-accent"></div>

                    <!-- Modern Business Header Section -->
                    <div class="pro-header">
                        <div class="pro-brand-wrap">
                            <img src="{{ $invoiceConfig['logo_left'] ?? '/assets/img/logo.png' }}" alt="Logo Instansi" class="pro-brand-logo" />
                            <div class="pro-brand-content">
                                <div class="pro-brand-title">{{ $eventName }}</div>
                                <div class="pro-brand-school">{{ $invoiceConfig['kop_school'] ?: $dbSchoolName }}</div>
                                <div class="pro-brand-details">
                                    {{ $invoiceConfig['kop_address'] ?: $invoiceConfig['school_address'] }}<br>
                                    {{ $invoiceConfig['kop_contact'] }}
                                </div>
                            </div>
                        </div>

                        <div class="pro-doc-header">
                            <div class="pro-doc-type-badge" id="pro-rendered-doc-title">
                                {{ $defaultMode === 'receipt' ? 'KWITANSI' : 'INVOICE' }}
                            </div>
                            <div class="biz-doc-meta">
                                <div class="biz-doc-meta-row">
                                    <span class="biz-doc-meta-label" id="pro-rendered-num-label">{{ $defaultMode === 'receipt' ? 'No. Kwitansi' : 'No. Invoice' }}</span>
                                    <span class="biz-doc-meta-num" id="pro-rendered-doc-number">
                                        {{ $defaultMode === 'receipt' ? "KW/SA-{$eventEdition}/{$eventYear}/{$reg->reg_code}" : "INV/SA-{$eventEdition}/{$eventYear}/{$reg->reg_code}" }}
                                    </span>
                                </div>
                                <div class="biz-doc-meta-row">
                                    <span class="biz-doc-meta-label">Tanggal</span>
                                    <span class="biz-doc-meta-val">{{ $reg->created_at ? $reg->created_at->format('d/m/Y') : date('d/m/Y') }}</span>
                                </div>
                            </div>
                            <div id="pro-rendered-status-badge">
                                @if($isPaid)
                                    <span class="biz-status-pill biz-status-paid"><i class="ri-checkbox-circle-fill"></i> LUNAS • TERVERIFIKASI</span>
                                @else
                                    <span class="biz-status-pill biz-status-pending"><i class="ri-time-fill"></i> MENUNGGU PEMBAYARAN</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Client Info & Document Meta Cards Grid -->
                    <div class="pro-meta-section">
                        <!-- Left Card: Customer / Billed To -->
                        <div class="pro-card-box">
                            <div class="pro-card-label">
                                <i class="ri-user-star-line text-primary"></i>
                                <span id="pro-rendered-target-label">
                                    {{ $defaultMode === 'receipt' ? 'TELAH DITERIMA DARI' : 'DITAGIHKAN KEPADA' }}
                                </span>
                            </div>
                            <div class="pro-client-school">{{ $reg->school_name ?: '-' }}</div>
                            <div class="pro-client-line">
                                <i class="ri-user-3-line text-muted"></i>
                                <span>Guru Pendamping: <strong>{{ $reg->mentor_name ?: ($reg->assigned_name ?: '-') }}</strong></span>
                            </div>
                            <div class="pro-client-line">
                                <i class="ri-whatsapp-line text-success"></i>
                                <span>Kontak WhatsApp: <strong>{{ $reg->mentor_wa ?: ($reg->assigned_phone ?: '-') }}</strong></span>
                            </div>
                            <div class="pro-client-line">
                                <i class="ri-award-line text-primary"></i>
                                <span>Skema: <span class="biz-scheme-pill">{{ $reg->package_type ?: 'Reguler (Satuan)' }}</span></span>
                            </div>
                        </div>

                        <!-- Right Card: Validation & Quick Details -->
                        <div class="pro-card-box">
                            <div class="pro-card-right-content">
                                <div class="pro-quick-info">
                                    <div class="pro-quick-row">
                                        <span class="pro-quick-label">Kode Registrasi</span>
                                        <span class="pro-quick-val font-monospace" style="color: #047857;">{{ $reg->reg_code }}</span>
                                    </div>
                                    <div class="pro-quick-row">
                                        <span class="pro-quick-label">Metode Pembayaran</span>
                                        <span class="pro-quick-val">{{ $reg->payment_method ?: 'Transfer Bank / Online' }}</span>
                                    </div>
                                    <div class="pro-quick-row">
                                        <span class="pro-quick-label">Verifikasi Legalitas</span>
                                        <span style="font-size: 7.2pt; font-weight: 400; color: #64748b;">Dokumen Otentik Sistem</span>
                                    </div>
                                </div>

                                <div class="pro-qr-container">
                                    <div style="width: 68px; height: 68px;">
                                        <canvas id="qrcode-element-pro"></canvas>
                                    </div>
                                    <div class="qrcode-label font-monospace" style="font-size: 5.5pt;">SCAN VALIDASI</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Modern Business Item Table -->
                    <table class="pro-table">
                        <thead>
                            <tr>
                                <th style="width: 34px; text-align: center;">#</th>
                                <th style="width: 28%; text-align: left;">Layanan / Cabang Lomba</th>
                                <th style="width: 120px; text-align: center;">Skema</th>
                                <th style="text-align: left;">Rincian Delegasi</th>
                                <th style="width: 118px; text-align: right;">Biaya</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td style="text-align: center; color: #94a3b8;">1</td>
                                <td>
                                    <div class="biz-item-title">{{ $reg->competition_title ?: 'Pendaftaran Cabang Lomba' }}</div>
                                    <div class="biz-item-sub">
                                        Kode Registrasi: {{ $reg->reg_code }}
                                    </div>
                                </td>
                                <td style="text-align: center;">
                                    <span class="biz-scheme-pill">
                                        {{ $reg->package_type ?: 'Reguler (Satuan)' }}
                                    </span>
                                </td>
                                <td>
                                    @php $cleanDelegates = $reg->clean_delegates; @endphp
                                    @if(!empty($cleanDelegates))
                                        <div class="biz-delegate-list">
                                            @if(count($cleanDelegates) > 1)
                                                <div class="biz-delegate-summary">{{ count($cleanDelegates) }} Peserta Terdaftar</div>
                                            @endif
                                            @foreach($cleanDelegates as $dIdx => $del)
                                                <div class="biz-delegate-row">
                                                    <div class="biz-delegate-name-wrap">
                                                        @if(count($cleanDelegates) > 1)
                                                            <span class="biz-delegate-idx">{{ str_pad((string) ($dIdx + 1), 2, '0', STR_PAD_LEFT) }}.</span>
                                                        @endif
                                                        <span class="biz-delegate-name">{{ $del['name'] }}</span>
                                                    </div>
                                                    @if(!empty($del['grade']) && $del['grade'] !== '-')
                                                        <span class="biz-delegate-grade">{{ $del['grade'] }}</span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @elseif($reg->participants_names)
                                        <div style="font-size: 8.2pt; font-weight: 400; color: #334155; line-height: 1.45;">{{ $reg->participants_names }}</div>
                                    @else
                                        <span style="color: #94a3b8; font-style: italic; font-size: 7.8pt;">Data delegasi tercatat di sistem</span>
                                    @endif
                                </td>
                                <td class="biz-amount-cell">
                                    Rp {{ number_format((int) $reg->total_fee, 0, ',', '.') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Split Summary & Terbilang -->
                    <div class="pro-summary-split">
                        <!-- Left: Terbilang Card -->
                        <div class="pro-terbilang-card">
                            <div class="pro-terbilang-title">
                                <i class="ri-chat-quote-line"></i> Terbilang Pembayaran
                            </div>
                            <div class="pro-terbilang-quote">
                                # {{ $terbilang }} Rupiah #
                            </div>
                        </div>

                        <!-- Right: Calculation Box -->
                        <div class="pro-calculation-card">
                            <div class="pro-calc-row">
                                <span>Subtotal Biaya</span>
                                <span>Rp {{ number_format((int) $reg->total_fee, 0, ',', '.') }}</span>
                            </div>
                            <div class="pro-calc-row">
                                <span>Biaya Layanan &amp; Admin</span>
                                <span style="color: #059669;">Rp 0 (Gratis)</span>
                            </div>
                            <div class="pro-calc-total-box">
                                <span style="font-size: 8pt; font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px;">Total Akhir</span>
                                <span class="pro-total-val">Rp {{ number_format((int) $reg->total_fee, 0, ',', '.') }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Information (Invoice Mode Only) -->
                    <div class="pro-payment-box {{ $defaultMode === 'receipt' ? 'd-none' : '' }}" id="pro-payment-instructions-box">
                        <div style="font-weight: 600; color: #065f46; font-size: 8.3pt; margin-bottom: 4px; display: flex; align-items: center; gap: 5px;">
                            <i class="ri-bank-card-2-line"></i> Rekening Pembayaran Resmi Panitia
                        </div>
                        <div style="color: #064e3b; font-size: 7.8pt; margin-bottom: 6px;">
                            Mohon melakukan transfer tepat nominal ke salah satu rekening resmi di bawah ini:
                        </div>
                        <div class="bank-accounts-grid">
                            @if(!empty($bankAccounts))
                                @foreach($bankAccounts as $acc)
                                    <div class="bank-card" style="border: 1px solid #a7f3d0; background: #ffffff;">
                                        <div class="bank-name">{{ $acc['bank_name'] ?? 'Bank' }}</div>
                                        <div class="bank-acc" style="color: #065f46;">{{ $acc['account_number'] ?? '-' }}</div>
                                        <div class="bank-holder">a.n {{ $acc['account_holder'] ?? 'Panitia ' . $eventName }}</div>
                                    </div>
                                @endforeach
                            @else
                                <div class="bank-card" style="border: 1px solid #a7f3d0; background: #ffffff;">
                                    <div class="bank-name">Rekening Panitia</div>
                                    <div class="bank-acc" style="color: #065f46; font-size: 8pt;">(Hubungi {{ $invoiceConfig['treasurer_role'] ?: 'Bendahara Pelaksana' }})</div>
                                    <div class="bank-holder">Panitia {{ $eventName }}</div>
                                </div>
                            @endif
                        </div>
                        <div style="margin-top: 6px; font-size: 7.2pt; color: #065f46;">
                            *Sertakan berita transfer: <strong>{{ $reg->reg_code }}</strong>. Simpan bukti transfer dan unggah melalui portal peserta.
                        </div>
                    </div>
                </div>

                <!-- Bottom Signatures & Executive Footer (Tema Bisnis — Tanpa Cap LUNAS) -->
                <div class="biz-bottom-block">
                    <div class="biz-signatures">
                        <!-- Left: Pembina / Kontingen -->
                        <div class="biz-sig-col">
                            <div class="biz-sig-date">&nbsp;</div>
                            <div class="biz-sig-role-top" id="pro-sig-title-payer">
                                {{ $defaultMode === 'receipt' ? 'Penyetor / Pembina Kontingen' : 'Penerima Tagihan' }}
                            </div>
                            <div class="biz-sig-stage"></div>
                            <div class="biz-sig-name">{{ $reg->mentor_name ?: 'Pembina Kontingen' }}</div>
                            <div class="biz-sig-subrole">{{ $reg->school_name ?: 'Sekolah / Madrasah Peserta' }}</div>
                        </div>

                        <!-- Right: Penandatangan Panitia (Kustom Jabatan + Nama Sinkron Database) -->
                        <div class="biz-sig-col">
                            <div class="biz-sig-date">
                                {{ $invoiceConfig['sig_city'] ?: 'Balung - Jember' }}, {{ date('d/m/Y') }}
                            </div>
                            <div class="biz-sig-role-top">
                                {{ $invoiceConfig['treasurer_role'] ?: 'Bendahara Pelaksana' }}
                            </div>

                            <div class="biz-sig-stage">
                                <!-- Cap Stempel Panitia (Kustom vs QR Code Terverifikasi - Tanpa Cap LUNAS) -->
                                @if(($invoiceConfig['stamp_type'] ?? 'custom') === 'qrcode')
                                    <div class="stamp-qrcode-seal stamp-container-all" style="margin: 0;">
                                        <canvas id="stamp-qrcode-canvas-pro" class="stamp-qr-canvas"></canvas>
                                        <div class="stamp-qr-details">
                                            <div class="stamp-qr-badge"><i class="ri-shield-check-fill"></i> DIVERIFIKASI RESMI</div>
                                            <div class="stamp-qr-subtext">{{ $invoiceConfig['stamp_top_text'] ?? 'SEMARAK ALIYAH ' . $eventEdition }}</div>
                                            <div class="stamp-qr-code font-monospace">{{ $reg->reg_code }}</div>
                                        </div>
                                    </div>
                                @elseif(($invoiceConfig['stamp_mode'] ?? 'digital') === 'image' && !empty($invoiceConfig['stamp_image']))
                                    <img 
                                        src="{{ $invoiceConfig['stamp_image'] }}" 
                                        alt="Stempel Panitia" 
                                        class="stamp-image-official stamp-container-all" 
                                    />
                                @else
                                    <div class="stamp-official stamp-container-all">
                                        <div class="stamp-inner-circle">
                                            <div class="stamp-text-top">{{ $invoiceConfig['stamp_top_text'] ?? 'SEMARAK ALIYAH ' . $eventEdition }}</div>
                                            <div class="stamp-star">{{ $invoiceConfig['stamp_center_text'] ?? '★' }}</div>
                                            <div class="stamp-text-bot">{{ $invoiceConfig['stamp_bottom_text'] ?? strtoupper($invoiceConfig['school_short_name'] ?? $dbSchoolName) }}</div>
                                        </div>
                                    </div>
                                @endif

                                <!-- Scan Tanda Tangan Gambar (Opsional) -->
                                @if(!empty($invoiceConfig['signature_image']))
                                    <img src="{{ $invoiceConfig['signature_image'] }}" alt="Tanda Tangan Penandatangan" class="sig-image-layer" />
                                @endif
                            </div>

                            <div class="biz-sig-name">{{ $invoiceConfig['treasurer_name'] ?: $treasurerName }}</div>
                            @if(!empty(trim($invoiceConfig['treasurer_subrole'] ?? '')))
                                <div class="biz-sig-subrole">{{ $invoiceConfig['treasurer_subrole'] }}</div>
                            @endif
                        </div>
                    </div>

                    <!-- Executive Business Footer (Nama Sekolah Sinkron Database) -->
                    <div class="biz-footer">
                        <div class="biz-footer-left">
                            <div class="biz-footer-school">
                                <i class="ri-shield-check-line" style="color: #059669; font-size: 9pt;"></i>
                                <span>{{ $dbSchoolName }}</span>
                                <span style="color: #cbd5e1;">•</span>
                                <span style="color: #475569; font-weight: 500;">{{ $eventName }}</span>
                            </div>
                            <div class="biz-footer-note">
                                {{ $invoiceConfig['footer_note'] }}
                            </div>
                        </div>
                        <div class="biz-footer-right">
                            <div class="biz-footer-docid">DOC: SA-{{ $eventEdition }}/{{ $reg->reg_code }}</div>
                            <div class="biz-footer-time">Dicetak: {{ date('d/m/Y H:i') }} WIB</div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Konfigurasi Data Klien (Aman dari Linter JS) -->
    <script type="application/json" id="invoiceClientConfig">
        {!! json_encode($clientConfigData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}
    </script>

    <!-- Script to render crisp QR Codes & handle mode/theme switches -->
    <script>
        const invoiceClientData = JSON.parse(document.getElementById('invoiceClientConfig') ? document.getElementById('invoiceClientConfig').textContent : '{}');
        let currentTheme = invoiceClientData.defaultTheme || 'formal';
        let currentMode = invoiceClientData.defaultMode || 'invoice';

        document.addEventListener('DOMContentLoaded', function () {
            // Render Crisp Vector QR Code for both templates
            renderQrCodes();
        });

        function renderQrCodes() {
            try {
                if (window.QRCode) {
                    const qrFormal = document.getElementById('qrcode-element-formal');
                    if (qrFormal) {
                        window.QRCode.toCanvas(qrFormal, invoiceClientData.regCode, {
                            width: 72,
                            margin: 0,
                            color: { dark: '#0f172a', light: '#ffffff' },
                            errorCorrectionLevel: 'M'
                        });
                    }

                    const qrPro = document.getElementById('qrcode-element-pro');
                    if (qrPro) {
                        window.QRCode.toCanvas(qrPro, invoiceClientData.regCode, {
                            width: 68,
                            margin: 0,
                            color: { dark: '#0f172a', light: '#ffffff' },
                            errorCorrectionLevel: 'M'
                        });
                    }

                    // Render Stempel QR Code Terverifikasi (Digital Official Seal)
                    const qrStampFormal = document.getElementById('stamp-qrcode-canvas-formal');
                    if (qrStampFormal) {
                        window.QRCode.toCanvas(qrStampFormal, invoiceClientData.invoicePrintUrl, {
                            width: 40,
                            margin: 0,
                            color: { dark: '#047857', light: '#ffffff' },
                            errorCorrectionLevel: 'L'
                        }, function (err) {
                            if (!err && qrStampFormal) {
                                qrStampFormal.style.width = '40px';
                                qrStampFormal.style.height = '40px';
                            }
                        });
                    }

                    const qrStampPro = document.getElementById('stamp-qrcode-canvas-pro');
                    if (qrStampPro) {
                        window.QRCode.toCanvas(qrStampPro, invoiceClientData.invoicePrintUrl, {
                            width: 40,
                            margin: 0,
                            color: { dark: '#047857', light: '#ffffff' },
                            errorCorrectionLevel: 'L'
                        }, function (err) {
                            if (!err && qrStampPro) {
                                qrStampPro.style.width = '40px';
                                qrStampPro.style.height = '40px';
                            }
                        });
                    }
                }
            } catch (err) {
                console.warn("QRCode error:", err);
            }
        }

        // Close Invoice Tab Handler (Closes tab cleanly to prevent tab clutter)
        function closeInvoiceTab() {
            // 1. Eksekusi penutupan tab langsung
            window.close();

            // 2. Teknik universal penutupan tab peramban (mengatasi script-origin isolation)
            window.open('', '_self', '');
            window.close();

            // 3. Fallback jika peramban memiliki proteksi strict (misal direct typed URL di address bar)
            setTimeout(function () {
                if (!window.closed) {
                    if (window.history.length > 1 && document.referrer && document.referrer !== window.location.href) {
                        window.history.back();
                    } else {
                        window.location.href = invoiceClientData.backUrl || '/';
                    }
                }
            }, 250);
        }

        // Switch Theme Function (Formal vs Bisnis)
        function setTheme(theme) {
            const normalized = (theme === 'business' || theme === 'professional') ? 'business' : 'formal';
            currentTheme = normalized;
            const btnFormal = document.getElementById('btn-theme-formal');
            const btnBiz = document.getElementById('btn-theme-business');
            const wrapFormal = document.getElementById('theme-formal-wrapper');
            const wrapBiz = document.getElementById('theme-business-wrapper');
            const wrapChkLunas = document.getElementById('wrap-chk-lunas-stamp');

            if (normalized === 'business') {
                if (btnBiz) btnBiz.classList.add('btn-active');
                if (btnFormal) btnFormal.classList.remove('btn-active');
                if (wrapFormal) wrapFormal.classList.add('d-none');
                if (wrapBiz) wrapBiz.classList.remove('d-none');
                if (wrapChkLunas) wrapChkLunas.classList.add('d-none');
            } else {
                if (btnFormal) btnFormal.classList.add('btn-active');
                if (btnBiz) btnBiz.classList.remove('btn-active');
                if (wrapBiz) wrapBiz.classList.add('d-none');
                if (wrapFormal) wrapFormal.classList.remove('d-none');
                if (wrapChkLunas) wrapChkLunas.classList.remove('d-none');
            }

            // Re-render QR if needed
            renderQrCodes();
        }

        // Switch Document Mode Function (Invoice vs Receipt)
        function setDocumentMode(mode) {
            currentMode = mode;
            const btnInvoice = document.getElementById('btn-mode-invoice');
            const btnReceipt = document.getElementById('btn-mode-receipt');

            const ed = invoiceClientData.eventEdition || 'XIV';
            const yr = invoiceClientData.eventYear || '2026';
            const evName = invoiceClientData.eventName || 'Semarak Aliyah XIV';
            const docCodeSuffix = 'SA-' + ed + '/' + yr + '/' + invoiceClientData.regCode;

            // Formal Elements
            const titleEl = document.getElementById('rendered-doc-title');
            const numEl = document.getElementById('rendered-doc-number');
            const targetLabel = document.getElementById('rendered-target-label');
            const sigTitlePayer = document.getElementById('sig-title-payer');
            const paymentBox = document.getElementById('payment-instructions-box');
            const statusBadge = document.getElementById('rendered-status-badge');

            // Business Elements
            const proTitleEl = document.getElementById('pro-rendered-doc-title');
            const proNumLabelEl = document.getElementById('pro-rendered-num-label');
            const proNumEl = document.getElementById('pro-rendered-doc-number');
            const proTargetLabel = document.getElementById('pro-rendered-target-label');
            const proSigTitlePayer = document.getElementById('pro-sig-title-payer');
            const proPaymentBox = document.getElementById('pro-payment-instructions-box');
            const proStatusBadge = document.getElementById('pro-rendered-status-badge');

            // Common Elements (Formal Lunas Stamp only)
            const lunasStamps = document.querySelectorAll('.lunas-stamp-all');

            if (mode === 'receipt') {
                if (btnReceipt) btnReceipt.classList.add('btn-active');
                if (btnInvoice) btnInvoice.classList.remove('btn-active');

                // Formal updates
                if (titleEl) titleEl.textContent = 'KWITANSI TANDA TERIMA PEMBAYARAN RESMI';
                if (numEl) numEl.textContent = 'Nomor Kwitansi: KW/' + docCodeSuffix;
                if (targetLabel) targetLabel.textContent = 'Telah Diterima Dari';
                if (sigTitlePayer) sigTitlePayer.innerHTML = 'Penyetor / Pembina Kontingen,';
                if (paymentBox) paymentBox.classList.add('d-none');
                if (statusBadge) statusBadge.innerHTML = '<span class="status-badge-stamp status-badge-paid"><i class="ri-checkbox-circle-fill me-0.5"></i> LUNAS / TERVERIFIKASI</span>';

                // Business updates
                if (proTitleEl) proTitleEl.textContent = 'KWITANSI';
                if (proNumLabelEl) proNumLabelEl.textContent = 'No. Kwitansi';
                if (proNumEl) proNumEl.textContent = 'KW/' + docCodeSuffix;
                if (proTargetLabel) proTargetLabel.textContent = 'TELAH DITERIMA DARI';
                if (proSigTitlePayer) proSigTitlePayer.textContent = 'Penyetor / Pembina Kontingen';
                if (proPaymentBox) proPaymentBox.classList.add('d-none');
                if (proStatusBadge) proStatusBadge.innerHTML = '<span class="biz-status-pill biz-status-paid"><i class="ri-checkbox-circle-fill"></i> LUNAS • TERVERIFIKASI</span>';

                // Lunas stamp display (Formal only)
                const chkLunas = document.getElementById('chk-lunas-stamp');
                lunasStamps.forEach(el => {
                    if (chkLunas ? chkLunas.checked : true) {
                        el.classList.remove('d-none');
                    } else {
                        el.classList.add('d-none');
                    }
                });

                document.title = 'Kwitansi Pembayaran - ' + invoiceClientData.regCode + ' | ' + evName;
            } else {
                if (btnInvoice) btnInvoice.classList.add('btn-active');
                if (btnReceipt) btnReceipt.classList.remove('btn-active');

                // Formal updates
                if (titleEl) titleEl.textContent = 'NOTA TAGIHAN BIAYA PENDAFTARAN';
                if (numEl) numEl.textContent = 'Nomor Invoice: INV/' + docCodeSuffix;
                if (targetLabel) targetLabel.textContent = 'Ditagihkan Kepada';
                if (sigTitlePayer) sigTitlePayer.innerHTML = 'Penerima Tagihan,';
                if (paymentBox) paymentBox.classList.remove('d-none');
                if (statusBadge) statusBadge.innerHTML = '<span class="status-badge-stamp status-badge-pending"><i class="ri-time-fill me-0.5"></i> MENUNGGU PEMBAYARAN</span>';

                // Business updates
                if (proTitleEl) proTitleEl.textContent = 'INVOICE';
                if (proNumLabelEl) proNumLabelEl.textContent = 'No. Invoice';
                if (proNumEl) proNumEl.textContent = 'INV/' + docCodeSuffix;
                if (proTargetLabel) proTargetLabel.textContent = 'DITAGIHKAN KEPADA';
                if (proSigTitlePayer) proSigTitlePayer.textContent = 'Penerima Tagihan';
                if (proPaymentBox) proPaymentBox.classList.remove('d-none');
                if (proStatusBadge) proStatusBadge.innerHTML = '<span class="biz-status-pill biz-status-pending"><i class="ri-time-fill"></i> MENUNGGU PEMBAYARAN</span>';

                // Hide lunas stamps in invoice mode
                lunasStamps.forEach(el => el.classList.add('d-none'));

                document.title = 'Nota Invoice - ' + invoiceClientData.regCode + ' | ' + evName;
            }
        }

        // Toggle Stamp Visibility
        function toggleStamp(visible) {
            const stamps = document.querySelectorAll('.stamp-container-all');
            stamps.forEach(stamp => stamp.classList.toggle('d-none', !visible));
        }

        // Toggle Lunas Stamp Visibility
        function toggleLunasStamp(visible) {
            const lunasStamps = document.querySelectorAll('.lunas-stamp-all');
            lunasStamps.forEach(el => {
                if (currentMode === 'receipt') {
                    el.classList.toggle('d-none', !visible);
                } else {
                    el.classList.add('d-none');
                }
            });
        }

        // Download Dropdown Handler
        function toggleDownloadDropdown(e) {
            e.stopPropagation();
            const menu = document.getElementById('download-dropdown-menu');
            if (menu) menu.classList.toggle('d-none');
        }

        function closeDownloadDropdown() {
            const menu = document.getElementById('download-dropdown-menu');
            if (menu) menu.classList.add('d-none');
        }

        document.addEventListener('click', function(e) {
            if (!e.target.closest('.dropdown-download-wrapper')) {
                closeDownloadDropdown();
            }
        });

        // Dynamic Document Filename Generator
        function getDocumentFilename(extension = 'pdf') {
            const isReceipt = (currentMode === 'receipt');
            const prefix = isReceipt ? 'Kwitansi_Resmi' : 'Nota_Invoice';
            const regCode = invoiceClientData.slugRegCode || 'REG';
            const school = invoiceClientData.slugSchoolName || 'KONTINGEN';
            return prefix + '_' + regCode + '_' + school + '.' + extension;
        }

        // Action: Unduh PDF Resmi
        function downloadInvoicePdf() {
            const originalTitle = document.title;
            const cleanFilename = getDocumentFilename('pdf').replace('.pdf', '');
            document.title = cleanFilename;

            showInvoiceToast("Membuka dialog cetak PDF. Pilih 'Simpan sebagai PDF' (Save as PDF) untuk mengunduh.", 4000);

            setTimeout(function() {
                window.print();
                setTimeout(function() {
                    document.title = originalTitle;
                }, 1500);
            }, 300);
        }

        // Action: Unduh Berkas Mandiri Offline (.html)
        function downloadInvoiceHtml() {
            try {
                const clone = document.documentElement.cloneNode(true);
                // Bersihkan toolbar dan elemen interaktif yang tidak perlu di berkas offline
                const toolbar = clone.querySelector('.no-print-toolbar');
                if (toolbar) toolbar.remove();
                const shareModal = clone.querySelector('#shareInvoiceModal');
                if (shareModal) shareModal.remove();
                const toast = clone.querySelector('#invoiceToast');
                if (toast) toast.remove();

                const htmlContent = "<!doctype html>\n" + clone.outerHTML;
                const blob = new Blob([htmlContent], { type: 'text/html;charset=utf-8' });
                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = getDocumentFilename('html');
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(link.href);

                showInvoiceToast("Berkas dokumen mandiri offline (.html) berhasil diunduh.", 3000);
            } catch (err) {
                console.error("Gagal mengunduh berkas offline:", err);
                showInvoiceToast("Gagal mengunduh berkas offline.", 3000);
            }
        }

        // Handle Share / Salin Tautan
        function handleShareInvoice() {
            const shareUrl = invoiceClientData.signedUrl || window.location.href;
            const isReceipt = (currentMode === 'receipt');
            const shareTitle = (isReceipt ? 'Kwitansi Pembayaran' : 'Nota Tagihan') + ' - ' + (invoiceClientData.regCode || '');
            const evName = invoiceClientData.eventName || 'Semarak Aliyah';
            const shareText = "Assalamu'alaikum Wr. Wb. Berikut tautan resmi " + (isReceipt ? 'Kwitansi Pembayaran' : 'Nota Tagihan') + " " + evName + " untuk kontingen " + (invoiceClientData.schoolName || 'Sekolah') + " (Cabang " + (invoiceClientData.competitionTitle || '-') + "). Tautan dapat langsung dibuka dan dicetak tanpa login:\n" + shareUrl;

            // Jika peramban mendukung Web Share API (perangkat ponsel)
            if (navigator.share && /mobile|android|iphone|ipad/i.test(navigator.userAgent)) {
                navigator.share({
                    title: shareTitle,
                    text: shareText,
                    url: shareUrl
                }).catch(function(err) {
                    if (err.name !== 'AbortError') {
                        openShareModal();
                    }
                });
            } else {
                openShareModal();
            }
        }

        function openShareModal() {
            const modal = document.getElementById('shareInvoiceModal');
            if (modal) {
                modal.classList.remove('d-none');
                const input = document.getElementById('shareUrlInput');
                if (input) {
                    input.select();
                }
            }
        }

        function closeShareModal() {
            const modal = document.getElementById('shareInvoiceModal');
            if (modal) modal.classList.add('d-none');
        }

        function copySignedUrlInput() {
            const input = document.getElementById('shareUrlInput');
            if (input) {
                input.select();
                input.setSelectionRange(0, 99999);
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(input.value).then(function() {
                        showInvoiceToast("Tautan nota resmi berhasil disalin ke clipboard!");
                    }).catch(function() {
                        document.execCommand('copy');
                        showInvoiceToast("Tautan nota resmi berhasil disalin!");
                    });
                } else {
                    document.execCommand('copy');
                    showInvoiceToast("Tautan nota resmi berhasil disalin!");
                }
            }
        }

        // Feedback Toast
        let toastTimer = null;
        function showInvoiceToast(msg, duration = 2500) {
            const toast = document.getElementById('invoiceToast');
            const toastMsg = document.getElementById('invoiceToastMsg');
            if (!toast || !toastMsg) return;

            toastMsg.textContent = msg;
            toast.classList.remove('d-none');

            if (toastTimer) clearTimeout(toastTimer);
            toastTimer = setTimeout(function() {
                toast.classList.add('d-none');
            }, duration);
        }
    </script>

    <!-- Modal Bagikan Tautan Resmi -->
    <div id="shareInvoiceModal" class="invoice-modal-backdrop d-none" onclick="if(event.target === this) closeShareModal()">
        <div class="invoice-modal-dialog">
            <div class="invoice-modal-header">
                <div class="invoice-modal-title">
                    <i class="ri-share-forward-line" style="color: #2563eb; font-size: 18px;"></i>
                    <span>Bagikan Nota / Kwitansi Resmi</span>
                </div>
                <button type="button" class="invoice-modal-close" onclick="closeShareModal()" title="Tutup">
                    <i class="ri-close-line"></i>
                </button>
            </div>
            <div class="invoice-modal-body">
                <p class="invoice-modal-desc">
                    Tautan di bawah ini diamankan dengan <strong>tanda tangan digital kriptografis (HMAC-SHA256)</strong>. Siapapun yang menerima tautan ini (bendahara madrasah, kepala sekolah, atau panitia) dapat langsung membuka, melihat, dan mencetak dokumen resmi tanpa perlu login ke akun pendaftar.
                </p>
                <div class="link-copy-box">
                    <input type="text" id="shareUrlInput" class="link-copy-input" value="{{ $signedUrl }}" readonly onclick="this.select()">
                    <button type="button" class="btn-copy-action" onclick="copySignedUrlInput()">
                        <i class="ri-file-copy-line"></i> Salin
                    </button>
                </div>
                <div class="share-actions-row">
                    @php
                        $waText = "Assalamu'alaikum Wr. Wb. Berikut tautan resmi " . ($defaultMode === 'receipt' ? 'Kwitansi Pembayaran' : 'Nota Tagihan') . " " . $eventName . " untuk kontingen " . ($reg->school_name ?? 'Sekolah') . " (Cabang " . ($reg->competition_title ?? '-') . "). Dokumen resmi ini dapat langsung dibuka dan dicetak tanpa login:\n\n" . $signedUrl;
                        $waShareUrl = "https://api.whatsapp.com/send?text=" . urlencode($waText);
                    @endphp
                    <a href="{{ $waShareUrl }}" target="_blank" class="btn-wa-share" id="btnWaShare">
                        <i class="ri-whatsapp-line" style="font-size: 17px;"></i> Bagikan ke WhatsApp
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="invoiceToast" class="invoice-toast d-none">
        <i class="ri-checkbox-circle-fill" style="color: #10b981; font-size: 16px;"></i>
        <span id="invoiceToastMsg">Pesan</span>
    </div>
</body>
</html>
