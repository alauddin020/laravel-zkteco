@extends('zkteco::layout')

@section('title', 'Device ' . $device->name)

@section('content')
    <div class="card">
        <div class="row-between">
            <h2 style="margin:0">Device: {{ $device->name }}
                <span class="badge {{ $device->status ? 'on' : 'off' }}">{{ $device->status ? 'Active' : 'Inactive' }}</span>
            </h2>
            @if (\Alal\Zkteco\Support\Access::allows('manage'))
                <a class="btn light sm" href="{{ route('zkteco.devices.edit', $device) }}">Edit</a>
            @endif
        </div>
        <p class="muted">
            {{ $device->model ?: 'Model -' }} · {{ $device->location ?: 'Location -' }} ·
            {{ $device->ip }}:{{ $device->port }} · protocol {{ strtoupper($device->protocol) }}
        </p>

        @if ($error)
            <div class="alert err"><strong>Could not connect:</strong> {{ $error }}</div>
            <p class="muted">
                Only one SDK connection is allowed at a time: close other software (e.g. ZKBio Time.Net) and try again, or <a href="{{ route('zkteco.devices.edit', $device) }}">edit</a> the device and check the protocol (tcp/udp) and comm key.
            </p>
        @else
            <dl class="info">
                <dt>Connected via</dt><dd>{{ $info['protocol'] }}</dd>
                <dt>Firmware</dt><dd>{{ $info['firmware'] }}</dd>
                <dt>Serial</dt><dd>{{ $info['serial'] }}</dd>
                <dt>Device name</dt><dd>{{ $info['name'] }}</dd>
                <dt>Platform</dt><dd>{{ $info['platform'] }}</dd>
                <dt>Device time</dt><dd>{{ $info['time'] }}</dd>
                <dt>Users</dt><dd>{{ $info['sizes']['users'] }}</dd>
                <dt>Fingerprints</dt><dd>{{ $info['sizes']['fingers'] }}</dd>
                <dt>Records on device</dt><dd>{{ $info['sizes']['records'] }}</dd>
            </dl>

            <div style="margin-top:14px">
                @if (\Alal\Zkteco\Support\Access::allows('sync'))
                    <form method="POST" action="{{ route('zkteco.attendance.sync') }}" class="inline">
                        @csrf
                        <input type="hidden" name="device" value="{{ $device->name }}">
                        <button class="btn">Sync this device (all)</button>
                    </form>
                    <form method="POST" action="{{ route('zkteco.attendance.sync') }}" class="inline">
                        @csrf
                        <input type="hidden" name="device" value="{{ $device->name }}">
                        <input type="hidden" name="date" value="{{ today()->toDateString() }}">
                        <button class="btn light">Sync today only</button>
                    </form>
                @endif
                <a class="btn light" href="{{ route('zkteco.devices.attendance', $device) }}" target="_blank">Live attendance JSON</a>
                <a class="btn light" href="{{ route('zkteco.devices.attendance', [$device, 'debug' => 1]) }}" target="_blank">Attendance debug</a>
            </div>
        @endif
    </div>

    @unless ($error)
        <div class="card">
            <h3 style="margin-top:0">Users ({{ count($users) }})</h3>
            <div class="scroll">
                <table>
                    <thead><tr><th>UID</th><th>User ID</th><th>Name</th><th>Privilege</th><th>Card</th></tr></thead>
                    <tbody>
                    @forelse ($users as $u)
                        <tr>
                            <td>{{ $u['uid'] }}</td>
                            <td>{{ $u['user_id'] }}</td>
                            <td>{{ $u['name'] }}</td>
                            <td>{{ $u['privilege'] == 14 ? 'Admin' : 'User' }}</td>
                            <td>{{ $u['card'] ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">No users on the device.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endunless
@endsection
