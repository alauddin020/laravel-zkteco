@extends('zkteco::layout')

@section('title', $device->exists ? 'Edit ' . $device->name : 'Add device')

@section('content')
    <div class="card">
        <h2 style="margin-top:0">{{ $device->exists ? 'Edit device: ' . $device->name : 'Add device' }}</h2>

        <form method="POST" action="{{ $device->exists ? route('zkteco.devices.update', $device) : route('zkteco.devices.store') }}">
            @csrf
            @if ($device->exists) @method('PUT') @endif

            <div class="form-grid">
                <label>Name *
                    <input name="name" value="{{ old('name', $device->name) }}" required maxlength="50" placeholder="e.g. new">
                </label>
                <label>Model
                    <input name="model" value="{{ old('model', $device->model) }}" maxlength="100" placeholder="ZMM510-NF24VB Ver2.2.1">
                </label>
                <label>Location
                    <input name="location" value="{{ old('location', $device->location) }}" maxlength="150" placeholder="NACL-2">
                </label>
                <label>Serial number (for push / ADMS)
                    <input name="serial_number" value="{{ old('serial_number', $device->serial_number) }}" maxlength="50" placeholder="e.g. TDBD262900162">
                </label>
                <label>IP *
                    <input name="ip" value="{{ old('ip', $device->ip) }}" required placeholder="192.168.3.213">
                </label>
                <label>Protocol *
                    <select name="protocol">
                        @foreach (\Alal\Zkteco\Models\Device::PROTOCOLS as $p)
                            <option value="{{ $p }}" {{ (old('protocol', $device->protocol) === $p) ? 'selected' : '' }}>{{ strtoupper($p) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Port *
                    <input type="number" name="port" value="{{ old('port', $device->port) }}" required min="1" max="65535">
                </label>
                <label>Comm key
                    <input name="comm_key" value="{{ old('comm_key', $device->comm_key) }}" maxlength="20" inputmode="numeric">
                </label>
                <label>Timeout (sec) *
                    <input type="number" name="timeout" value="{{ old('timeout', $device->timeout) }}" required min="1" max="60">
                </label>
                <label>Status
                    <select name="status">
                        <option value="1" {{ ((string) old('status', (int) $device->status) === '1') ? 'selected' : '' }}>Active</option>
                        <option value="0" {{ ((string) old('status', (int) $device->status) === '0') ? 'selected' : '' }}>Inactive</option>
                    </select>
                </label>
            </div>

            <p class="muted">
                Old firmware (Ver 1.x) usually uses UDP with key 0; new firmware needs TCP. Use AUTO if unsure. Push (ADMS) devices are matched by serial number.
            </p>

            <button class="btn">{{ $device->exists ? 'Update' : 'Save' }}</button>
            <a class="btn light" href="{{ route('zkteco.devices.index') }}">Cancel</a>
        </form>
    </div>
@endsection
