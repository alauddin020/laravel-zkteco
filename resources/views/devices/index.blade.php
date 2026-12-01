@extends('zkteco::layout')

@section('title', 'Devices')

@section('content')
    <div class="card">
        <div class="row-between" style="margin-bottom:12px">
            <h2 style="margin:0">Devices</h2>
            <div>
                @if (\Alal\Zkteco\Support\Access::allows('sync'))
                    <form method="POST" action="{{ route('zkteco.attendance.sync') }}" class="inline">
                        @csrf
                        <input type="hidden" name="date" value="{{ today()->toDateString() }}">
                        <button class="btn light">Sync today (all active)</button>
                    </form>
                @endif
                @if (\Alal\Zkteco\Support\Access::allows('manage'))
                    <a class="btn" href="{{ route('zkteco.devices.create') }}">+ Add device</a>
                @endif
            </div>
        </div>

        <div class="scroll">
            <table>
                <thead>
                <tr>
                    <th>Name</th><th>Model</th><th>Location</th><th>IP</th><th>Protocol</th>
                    <th>Port</th><th>Key</th><th>Status</th><th>Logs</th><th>Last sync</th><th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($devices as $d)
                    <tr>
                        <td><a href="{{ route('zkteco.devices.show', $d) }}"><strong>{{ $d->name }}</strong></a></td>
                        <td>{{ $d->model ?: '-' }}</td>
                        <td>{{ $d->location ?: '-' }}</td>
                        <td>{{ $d->ip }}</td>
                        <td>{{ strtoupper($d->protocol) }}</td>
                        <td>{{ $d->port }}</td>
                        <td>{{ $d->comm_key }}</td>
                        <td>
                            @if (\Alal\Zkteco\Support\Access::allows('manage'))
                                <form method="POST" action="{{ route('zkteco.devices.toggle', $d) }}" class="inline">
                                    @csrf @method('PATCH')
                                    <button class="badge {{ $d->status ? 'on' : 'off' }}" style="border:0;cursor:pointer"
                                            title="Click to {{ $d->status ? 'deactivate' : 'activate' }}">
                                        {{ $d->status ? 'Active' : 'Inactive' }}
                                    </button>
                                </form>
                            @else
                                <span class="badge {{ $d->status ? 'on' : 'off' }}">{{ $d->status ? 'Active' : 'Inactive' }}</span>
                            @endif
                        </td>
                        <td>{{ number_format($d->logs_count) }}</td>
                        <td class="muted">
                            {{ $d->last_synced_at?->diffForHumans() ?? 'never' }}
                            @if ($d->last_push_at)<br><small>push {{ $d->last_push_at->diffForHumans() }}</small>@endif
                        </td>
                        <td>
                            @if (\Alal\Zkteco\Support\Access::allows('sync'))
                                <form method="POST" action="{{ route('zkteco.attendance.sync') }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="device" value="{{ $d->name }}">
                                    <button class="btn sm">Sync</button>
                                </form>
                            @endif
                            @if (\Alal\Zkteco\Support\Access::allows('manage'))
                                <a class="btn sm light" href="{{ route('zkteco.devices.edit', $d) }}">Edit</a>
                                <form method="POST" action="{{ route('zkteco.devices.destroy', $d) }}" class="inline"
                                      onsubmit="return confirm('Delete device [{{ $d->name }}]? Its attendance logs are kept.')">
                                    @csrf @method('DELETE')
                                    <button class="btn sm danger">Delete</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="muted">No devices yet. Press "+ Add device".</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="muted" style="margin-bottom:0">
            Only <strong>Active</strong> devices are synced by the scheduler and the Sync buttons. Push (ADMS) devices send punches by themselves; set the <strong>Serial number</strong> so they are matched.
        </p>
    </div>
@endsection
