<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Attendance') · {{ config('app.name') }}</title>
    <style>
        :root { --bg:#f5f6f8; --card:#fff; --text:#1d2330; --muted:#6b7280; --line:#e5e7eb;
                --brand:#5aa03c; --brand-d:#467f2e; --err:#b42318; --err-bg:#fef3f2; --ok-bg:#ecfdf3; --ok:#067647; }
        * { box-sizing:border-box; }
        body { margin:0; font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; background:var(--bg); color:var(--text); }
        header { background:var(--brand); color:#fff; padding:14px 24px; display:flex; gap:24px; align-items:center; flex-wrap:wrap; }
        header a { color:#fff; text-decoration:none; opacity:.9; }
        header a:hover { opacity:1; text-decoration:underline; }
        header strong { font-size:17px; margin-right:auto; }
        main { max-width:1200px; margin:24px auto; padding:0 16px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:10px; padding:18px; margin-bottom:18px; }
        .stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:14px; margin-bottom:18px; }
        .stat .n { font-size:26px; font-weight:600; }
        .stat .l { color:var(--muted); }
        table { width:100%; border-collapse:collapse; }
        th, td { text-align:left; padding:8px 10px; border-bottom:1px solid var(--line); white-space:nowrap; }
        th { color:var(--muted); font-weight:500; font-size:13px; }
        .scroll { overflow-x:auto; }
        .btn { display:inline-block; background:var(--brand); color:#fff; border:0; border-radius:7px; padding:8px 14px; cursor:pointer; font:inherit; text-decoration:none; }
        .btn:hover { background:var(--brand-d); }
        .btn.light { background:#fff; color:var(--text); border:1px solid var(--line); }
        form.inline { display:inline; }
        .filters { display:flex; gap:10px; flex-wrap:wrap; align-items:end; }
        .filters label { display:flex; flex-direction:column; gap:4px; color:var(--muted); font-size:13px; }
        input, select { font:inherit; padding:7px 9px; border:1px solid var(--line); border-radius:7px; background:#fff; }
        .alert { padding:10px 14px; border-radius:8px; margin-bottom:8px; }
        .alert.ok { background:var(--ok-bg); color:var(--ok); }
        .alert.err { background:var(--err-bg); color:var(--err); }
        .muted { color:var(--muted); }
        .badge { display:inline-block; padding:1px 8px; border-radius:20px; background:#eef2f6; font-size:12px; }
        .pager { display:flex; gap:6px; margin-top:14px; flex-wrap:wrap; }
        .pager a, .pager span { padding:5px 10px; border:1px solid var(--line); border-radius:6px; text-decoration:none; color:var(--text); background:#fff; }
        .pager .cur { background:var(--brand); color:#fff; border-color:var(--brand); }
        dl.info { display:grid; grid-template-columns:160px 1fr; gap:6px 12px; margin:0; }
        dl.info dt { color:var(--muted); }
        dl.info dd { margin:0; }
        .btn.sm { padding:4px 10px; font-size:13px; }
        .btn.danger { background:var(--err); }
        .badge.on { background:var(--ok-bg); color:var(--ok); }
        .badge.off { background:var(--err-bg); color:var(--err); }
        .day-head td { background:#f0f4ee; font-weight:600; color:var(--brand-d); }
        .time { font-variant-numeric:tabular-nums; font-weight:600; }
        .times { white-space:normal; }
        .times span { display:inline-block; margin:1px 4px 1px 0; padding:0 6px; border-radius:5px; background:#eef2f6; font-variant-numeric:tabular-nums; font-size:12px; }
        .tabs { display:flex; gap:6px; margin-bottom:12px; }
        .tabs a { padding:6px 12px; border-radius:7px; border:1px solid var(--line); text-decoration:none; color:var(--text); background:#fff; }
        .tabs a.active { background:var(--brand); color:#fff; border-color:var(--brand); }
        .form-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:14px; }
        .form-grid label { display:flex; flex-direction:column; gap:4px; color:var(--muted); font-size:13px; }
        .row-between { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; }
    </style>
</head>
<body>
<header>
    <strong>{{ config('app.name') }}</strong>
    <a href="{{ route('zkteco.attendance.index') }}">Attendance</a>
    <a href="{{ route('zkteco.devices.index') }}">Devices</a>
</header>
<main>
    @if (session('status'))
        <div class="alert ok">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert err">
            @foreach ($errors->all() as $e) <div>{{ $e }}</div> @endforeach
        </div>
    @endif

    @if (session('sync_results'))
        @foreach (session('sync_results') as $r)
            <div class="alert {{ $r['ok'] ? 'ok' : 'err' }}">
                <strong>[{{ $r['device'] }}]</strong> {{ $r['message'] }}
            </div>
        @endforeach
    @endif

    @yield('content')
</main>
</body>
</html>
