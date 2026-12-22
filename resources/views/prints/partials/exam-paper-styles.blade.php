<style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: "Times New Roman", Times, Georgia, serif;
            color: #111827;
            background: #f3f4f6;
            line-height: 1.4;
        }
        .no-print-bar {
            background: #0f172a;
            color: #ffffff;
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 50;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            font-family: system-ui, -apple-system, sans-serif;
            font-size: 14px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            border: none;
        }
        .btn-primary {
            background: #059669;
            color: #ffffff;
        }
        .btn-primary:hover {
            background: #047857;
        }
        .btn-secondary {
            background: #334155;
            color: #f1f5f9;
        }
        .btn-secondary:hover {
            background: #475569;
        }
        .paper-container + .paper-container {
            break-before: page;
        }
        .paper-container {
            max-width: 800px;
            margin: 24px auto;
            background: #ffffff;
            padding: 40px 48px;
            border: 1px solid #d1d5db;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        .header {
            border-bottom: 2px solid #000000;
            padding-bottom: 12px;
            margin-bottom: 16px;
            text-align: center;
        }
        .school-title {
            font-size: 24px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .school-subtitle {
            font-size: 12px;
            font-style: italic;
            font-family: system-ui, sans-serif;
            color: #4b5563;
            margin-top: 2px;
        }
        .exam-title {
            font-size: 16px;
            font-weight: bold;
            text-transform: uppercase;
            margin-top: 8px;
            letter-spacing: 0.5px;
        }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
            border-top: 1px solid #000000;
            border-bottom: 1px solid #000000;
            padding: 6px 0;
            margin-top: 10px;
            font-family: system-ui, sans-serif;
            font-size: 12px;
            font-weight: bold;
        }
        .student-fields {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 16px;
            padding: 10px 0;
            font-family: system-ui, sans-serif;
            font-size: 12px;
            border-bottom: 1px dashed #9ca3af;
            margin-bottom: 14px;
        }
        .fill-line {
            display: inline-block;
            border-bottom: 1px solid #000000;
            min-width: 120px;
            height: 16px;
        }
        .instructions-box {
            background: #f9fafb;
            border: 1px solid #d1d5db;
            padding: 8px 12px;
            font-size: 12px;
            font-family: system-ui, sans-serif;
            margin-bottom: 20px;
            border-radius: 4px;
        }
        .instructions-box strong {
            display: block;
            margin-bottom: 4px;
            text-transform: uppercase;
        }
        .section-header {
            text-align: center;
            border-bottom: 1px solid #000000;
            padding-bottom: 4px;
            margin: 20px 0 14px 0;
            break-inside: avoid;
        }
        .section-header h3 {
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .section-header p {
            font-size: 12px;
            font-style: italic;
        }
        .question-item {
            margin-bottom: 16px;
            font-size: 14px;
            break-inside: avoid;
        }
        .question-row {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 12px;
        }
        .question-text {
            flex: 1;
        }
        .question-marks {
            font-family: system-ui, sans-serif;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }
        .logo {
            height: 56px;
            width: 56px;
            object-fit: contain;
            margin: 0 auto 4px auto;
            display: block;
        }
        .question-text p { margin: 0; }
        .question-text > p:first-of-type { display: inline; }
        .question-text ul { padding-left: 20px; list-style: disc; }
        .question-text ol { padding-left: 20px; list-style: decimal; }
        .question-text table { border-collapse: collapse; margin-top: 4px; }
        .question-text td, .question-text th { border: 1px solid #000; padding: 2px 6px; }
        .empty-section {
            font-family: system-ui, sans-serif;
            font-size: 12px;
            color: #b91c1c;
            text-align: center;
            padding: 8px;
            border: 1px dashed #b91c1c;
        }
        .mcq-options {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px;
            padding-left: 28px;
            margin-top: 6px;
            font-family: system-ui, sans-serif;
            font-size: 12px;
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 15mm 15mm 15mm 15mm;
            }
            body {
                background: #ffffff !important;
                color: #000000 !important;
            }
            .no-print-bar,
            .no-print {
                display: none !important;
            }
            .paper-container {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: none !important;
                box-shadow: none !important;
            }
            .instructions-box {
                background: transparent !important;
                border-color: #6b7280 !important;
            }
        }
</style>
