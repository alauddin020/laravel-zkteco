<?php

namespace Alal\Zkteco\Http\Requests;

use Alal\Zkteco\Models\Device;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create / update a device (dashboard and API). */
class DeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // access is checked by the route middleware
    }

    public function rules(): array
    {
        $device = $this->route('device');
        $table = (new Device)->getTable();
        $ignore = $device instanceof Device ? $device->getKey() : null;

        return [
            'name'          => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique($table, 'name')->ignore($ignore)],
            'model'         => ['nullable', 'string', 'max:100'],
            'location'      => ['nullable', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:50', Rule::unique($table, 'serial_number')->ignore($ignore)],
            'ip'            => ['required', 'ip'],
            'protocol'      => ['required', Rule::in(Device::PROTOCOLS)],
            'port'          => ['required', 'integer', 'between:1,65535'],
            'comm_key'      => ['nullable', 'string', 'max:20', 'regex:/^\d*$/'],
            'timeout'       => ['required', 'integer', 'between:1,60'],
            'status'        => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.regex'     => 'The name may only contain letters, numbers, dashes and underscores.',
            'comm_key.regex' => 'The comm key must be numeric.',
        ];
    }

    /** Validated data with defaults (empty comm key = '0', empty serial = null). */
    public function deviceData(): array
    {
        $data = $this->validated();
        $data['comm_key'] = ($data['comm_key'] ?? '') === '' ? '0' : (string) $data['comm_key'];
        $data['serial_number'] = ($data['serial_number'] ?? '') === '' ? null : $data['serial_number'];
        // status not sent (e.g. an API update) keeps the current value
        $device = $this->route('device');
        $data['status'] = $this->has('status')
            ? $this->boolean('status')
            : ($device instanceof Device ? $device->status : true);

        return $data;
    }
}
