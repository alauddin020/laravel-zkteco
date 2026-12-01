@extends('zkteco::layout')

@section('title', 'Attendance')

@php
    $punch  = \Alal\Zkteco\Models\AttendanceLog::PUNCH_TYPES;
    $verify = \Alal\Zkteco\Models\AttendanceLog::VERIFY_MODES;
    $fmtDay = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('l, d M Y');
    $rangeLabel = $singleDay
        ? $fmtDay($filters['date_from']) . (\Illuminate\Support\Carbon::parse($filters['date_from'])->isToday() ? ' (Today)' : '')
        : $fmtDay($filters['date_from']) . ' → ' . $fmtDay($filters['date_to']);
    $q = fn (array $extra) => route('zkteco.attendance.index', array_merge(request()->except('page'), $extra));
@endphp

@section('content')
    <div class="stats">
        <div class="card stat"><div class="n">{{ number_format($inRange) }}</div><div class="l">Punches ({{ $singleDay ? 'this day' : 'this range' }})</div></div>
        <div class="card stat"><div class="n">{{ number_format($usersInRange) }}</div><div class="l">Users present</div></div>
        <div class="card stat"><div class="n">{{ number_format($today) }}</div><div class="l">Today · {{ number_format($total) }} total</div></div>
        <div class="card stat">
            <div class="l" style="margin-bottom:8px">
                Active: {{ $devices->where('status', true)->pluck('name')->implode(', ') ?: 'none' }}
            </div>
            @if (\Alal\Zkteco\Support\Access::allows('sync'))
                <form method="POST" action="{{ route('zkteco.attendance.sync') }}" class="inline">
                    @csrf
                    <input type="hidden" name="date" value="{{ today()->toDateString() }}">
                    <button class="btn">Sync today</button>
                </form>
                <form method="POST" action="{{ route('zkteco.attendance.sync') }}" class="inline">
                    @csrf
                    <button class="btn light">Sync all</button>
                </form>
            @endif
        </div>
    </div>

    <div class="card">
        <form method="GET" class="filters">
            <input type="hidden" name="view" value="{{ $filters['view'] }}">
            <label>Device
                <select name="device">
                    <option value="">All</option>
                    @foreach ($devices as $d)
                        <option value="{{ $d->name }}" {{ (($filters['device'] ?? '') === $d->name) ? 'selected' : '' }}>
                            {{ $d->name }}{{ $d->location ? ' · ' . $d->location : '' }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label>User ID <input name="user_id" value="{{ $filters['user_id'] ?? '' }}" size="10"></label>
            <label>From <input type="date" name="date_from" value="{{ $filters['date_from'] }}"></label>
            <label>To <input type="date" name="date_to" value="{{ $filters['date_to'] }}"></label>
            <button class="btn">Filter</button>
            <a class="btn light" href="{{ route('zkteco.attendance.index', ['view' => $filters['view']]) }}">Today</a>
        </form>
    </div>

    <div class="card">
        <div class="row-between" style="margin-bottom:12px">
            <div class="tabs" style="margin:0">
                <a href="{{ $q(['view' => 'logs']) }}" class="{{ $filters['view'] === 'logs' ? 'active' : '' }}">All punches</a>
                <a href="{{ $q(['view' => 'daily']) }}" class="{{ $filters['view'] === 'daily' ? 'active' : '' }}">Daily In / Out</a>
            </div>
            <div class="pager" style="margin:0">
                @if ($singleDay)
                    <a href="{{ $q(['date_from' => $prevDay, 'date_to' => $prevDay]) }}">&laquo; Prev day</a>
                @endif
                <span class="cur">{{ $rangeLabel }}</span>
                @if ($singleDay)
                    <a href="{{ $q(['date_from' => $nextDay, 'date_to' => $nextDay]) }}">Next day &raquo;</a>
                @endif
            </div>
        </div>

        @if ($filters['view'] === 'daily')
            <div class="scroll">
                <table>
                    <thead>
                    <tr><th>Date</th><th>User ID</th><th>In (first punch)</th><th>Out (last punch)</th><th>Duration</th><th>Punches</th><th>All punch times</th></tr>
                    </thead>
                    <tbody>
                    @php $lastDay = null; @endphp
                    @forelse ($daily as $row)
                        @if (! $singleDay && $row->day !== $lastDay)
                            <tr class="day-head"><td colspan="7">{{ $fmtDay($row->day) }}</td></tr>
                            @php $lastDay = $row->day; @endphp
                        @endif
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($row->day)->format('d M Y') }}</td>
                            <td>{{ $row->user_id }}</td>
                            <td class="time">{{ $row->first_punch->format('h:i:s A') }}</td>
                            <td class="time">{{ $row->punches > 1 ? $row->last_punch->format('h:i:s A') : '-' }}</td>
                            <td>{{ $row->worked ? $row->worked->format('%hh %Im') : '-' }}</td>
                            <td>{{ $row->punches }}</td>
                            <td class="times">
                                @foreach ($row->times as $t)
                                    <span title="{{ $punch[$t->type] ?? $t->type }} · {{ $t->device }}">{{ $t->punch_at->format('h:i A') }}</span>
                                @endforeach
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="muted">No punches on this date.@if (\Alal\Zkteco\Support\Access::allows('sync')) Press "Sync today" or pick another date.@endif</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @php $paginator = $daily; @endphp
        @else
            <div class="scroll">
                <table>
                    <thead>
                    <tr><th>Date</th><th>Punch time</th><th>User ID</th><th>Punch</th><th>Verify</th><th>Device</th></tr>
                    </thead>
                    <tbody>
                    @php $lastDay = null; @endphp
                    @forelse ($logs as $log)
                        @php $day = $log->punch_at->toDateString(); @endphp
                        @if (! $singleDay && $day !== $lastDay)
                            <tr class="day-head"><td colspan="6">{{ $fmtDay($day) }}</td></tr>
                            @php $lastDay = $day; @endphp
                        @endif
                        <tr>
                            <td>{{ $log->punch_at->format('d M Y') }}</td>
                            <td class="time">{{ $log->punch_at->format('h:i:s A') }}</td>
                            <td>{{ $log->user_id }}</td>
                            <td>{{ $punch[$log->type] ?? $log->type }}</td>
                            <td>{{ $verify[$log->state] ?? $log->state }}</td>
                            <td><span class="badge">{{ $log->device }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">No punches on this date.@if (\Alal\Zkteco\Support\Access::allows('sync')) Press "Sync today" or pick another date.@endif</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @php $paginator = $logs; @endphp
        @endif

        @if ($paginator->hasPages())
            <div class="pager">
                @if ($paginator->onFirstPage()) <span class="muted">&laquo; Prev</span>
                @else <a href="{{ $paginator->previousPageUrl() }}">&laquo; Prev</a> @endif

                <span class="cur">Page {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>

                @if ($paginator->hasMorePages()) <a href="{{ $paginator->nextPageUrl() }}">Next &raquo;</a>
                @else <span class="muted">Next &raquo;</span> @endif
            </div>
        @endif
    </div>
@endsection
