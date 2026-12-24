<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $branding['name'] ?? 'AlignEx' }} Assessment Admin</title>
    <style>
        :root {
            --alignex-color-primary: {{ data_get($branding, 'colors.primary', '#0F7A3A') }};
            --alignex-color-primary-dark: {{ data_get($branding, 'colors.primary_dark', '#064E3B') }};
            --alignex-color-accent: {{ data_get($branding, 'colors.accent', '#F59E0B') }};
            --alignex-color-brown: {{ data_get($branding, 'colors.brown', '#7C4A21') }};
            --alignex-color-text: {{ data_get($branding, 'colors.text', '#0F172A') }};
            --alignex-color-background: {{ data_get($branding, 'colors.background', '#F8FAFC') }};
            --alignex-color-border: {{ data_get($branding, 'colors.border', '#E2E8F0') }};
            --alignex-color-success: {{ data_get($branding, 'colors.success', '#16A34A') }};
            --alignex-color-danger: {{ data_get($branding, 'colors.danger', '#DC2626') }};
            --alignex-color-info: {{ data_get($branding, 'colors.info', '#2563EB') }};
            color: var(--alignex-color-text);
            background: var(--alignex-color-background);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 14px;
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-width: 320px; }
        a { color: var(--alignex-color-primary-dark); }
        button, input, select, textarea { font: inherit; }
        button, .button {
            border: 0;
            border-radius: 6px;
            background: var(--alignex-color-primary);
            color: #fff;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 9px 13px;
            text-decoration: none;
        }
        button.secondary, .button.secondary { background: var(--alignex-color-primary-dark); }
        button:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible, a:focus-visible {
            outline: 3px solid var(--alignex-color-accent);
            outline-offset: 2px;
        }
        input, select, textarea {
            width: 100%;
            border: 1px solid var(--alignex-color-border);
            border-radius: 6px;
            padding: 9px 10px;
            background: #fff;
            color: var(--alignex-color-text);
        }
        input[type="checkbox"], input[type="radio"] { width: auto; }
        textarea { min-height: 82px; resize: vertical; }
        label { display: grid; gap: 5px; font-weight: 600; }
        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            padding: 14px max(24px, calc((100vw - 1240px) / 2));
            background: #fff;
            border-bottom: 1px solid var(--alignex-color-border);
        }
        .brand { display: flex; align-items: center; gap: 12px; color: var(--alignex-color-primary-dark); font-size: 18px; font-weight: 750; text-decoration: none; }
        .brand img { max-height: 36px; max-width: 150px; object-fit: contain; }
        .header-note { color: #475569; }
        main { max-width: 1240px; margin: 0 auto; padding: 28px 24px 48px; }
        h1, h2, h3 { color: var(--alignex-color-text); margin-top: 0; }
        h1 { font-size: 28px; }
        h2 { font-size: 19px; margin-bottom: 14px; }
        h3 { font-size: 15px; }
        p { line-height: 1.55; }
        .muted { color: #64748b; }
        .card { background: #fff; border: 1px solid var(--alignex-color-border); border-radius: 10px; padding: 18px; box-shadow: 0 1px 2px #0f172a0a; }
        .grid { display: grid; gap: 16px; }
        .grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .field-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .field-full { grid-column: 1 / -1; }
        .section { margin-top: 28px; }
        .section-heading { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; }
        .form-stack { display: grid; gap: 12px; }
        .compact-form { min-width: 240px; margin-top: 10px; }
        details > summary { color: var(--alignex-color-primary-dark); cursor: pointer; font-weight: 650; }
        .notice { border-radius: 7px; padding: 12px 14px; margin: 0 0 14px; }
        .notice.success { color: #14532d; background: #dcfce7; border: 1px solid #86efac; }
        .notice.error { color: #7f1d1d; background: #fee2e2; border: 1px solid #fca5a5; }
        .notice.info { color: #1e3a8a; background: #dbeafe; border: 1px solid #93c5fd; }
        .table-wrap { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; min-width: 650px; }
        th, td { padding: 10px 9px; border-bottom: 1px solid var(--alignex-color-border); text-align: left; vertical-align: top; }
        th { color: #475569; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
        td form { display: inline; }
        .pill { display: inline-block; border-radius: 999px; padding: 3px 9px; background: #f1f5f9; color: #334155; font-size: 12px; }
        .pill.success { color: #14532d; background: #dcfce7; }
        .pill.warning { color: #78350f; background: #fef3c7; }
        .pill.danger { color: #7f1d1d; background: #fee2e2; }
        .empty { padding: 20px; border: 1px dashed var(--alignex-color-border); border-radius: 8px; color: #64748b; text-align: center; }
        .check-list { display: grid; gap: 8px; max-height: 210px; overflow: auto; padding: 10px; border: 1px solid var(--alignex-color-border); border-radius: 6px; }
        .check-row { display: flex; align-items: center; gap: 8px; font-weight: 400; }
        .option-row { display: grid; grid-template-columns: minmax(0, 1fr) 110px; gap: 8px; align-items: end; }
        .correct-single, .correct-multiple { padding: 9px 0; }
        .actions { display: flex; flex-wrap: wrap; gap: 7px; }
        .nowrap { white-space: nowrap; }
        footer { color: #64748b; text-align: center; padding: 20px; }
        @media (max-width: 820px) {
            .grid-2, .grid-3, .field-grid { grid-template-columns: 1fr; }
            .field-full { grid-column: auto; }
            header { align-items: flex-start; flex-direction: column; }
            main { padding: 22px 16px 40px; }
        }
        @stack('alignex-styles')
    </style>
</head>
<body>
<header>
    <a class="brand" href="{{ route('alignex.admin.dashboard') }}">
        @if (!empty($branding['logo_url']))
            <img src="{{ $branding['logo_url'] }}" alt="{{ $branding['name'] ?? 'AlignEx' }}">
        @endif
        <span>{{ $branding['name'] ?? 'AlignEx' }}</span>
    </a>
    <span class="header-note">Assessment administration</span>
</header>
<main>
    @yield('content')
</main>
<footer>Powered by {{ $branding['name'] ?? 'AlignEx' }}</footer>
@stack('alignex-scripts')
</body>
</html>
