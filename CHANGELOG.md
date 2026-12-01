# Changelog

## 2.1.0 - 2026-12-01

### Added
- JSON API (`/api/zkteco/...`, config `api`): attendance list, daily In / Out,
  sync, device CRUD / toggle, live device info and attendance. Sanctum token auth
  (falls back to the default guard), always-JSON responses, same permissions.
- `zkteco.auth` middleware: `auth` / `auth:guard` in the route middleware is served
  by it, so apps without a `login` route get 401 instead of
  "Route [login] not defined"; guests are still redirected when the route exists.
- `AttendanceReport` service and `DeviceRequest` form request shared by the
  dashboard and the API.
- Optional permission per dashboard action (`routes.permissions`: `view`, `sync`,
  `manage`), enforced with Laravel's `can:` middleware (Gates, policies,
  spatie/laravel-permission). Users without it get 403 and its buttons are hidden.
- `Alal\Zkteco\Support\Access` helper (`allows()`, `middleware()`, `ability()`).
- `ZKTECO_PERMISSION_VIEW`, `ZKTECO_PERMISSION_SYNC`, `ZKTECO_PERMISSION_MANAGE`.

### Changed
- A device update without `status` keeps the current status.
- Dashboard routes are listed one by one (no `Route::resource`) so each can carry
  its own permission; URLs and route names are unchanged.

## 2.0.0 - 2026-12-01

Renamed from `zkt/laravel-zkteco` to `alauddin020/zkteco` (PHP namespace `Alal\Zkteco`)
and turned into a complete attendance package.

### Added
- Devices in the database (`Device` model): name, model, location, serial number,
  IP, protocol, port, comm key, timeout, status. Config devices are imported on migrate.
- `AttendanceLog` model with configurable table names.
- Dashboard (routes, controllers, Blade views): date-wise attendance with punch
  time, Prev / Next day, Daily In / Out view, device CRUD, live device info.
- ADMS / iclock push receiver: Push 2.x (ATTLOG) and 3.x (registry, push config,
  rtlog, querydata), command queue (`DATA QUERY`), optional forwarding to another
  ADMS server (e.g. ZKBio Time).
- ZKBio Time (web) REST API import.
- `zkteco:sync` (alias `attendance:sync`) with `--today` / `--date`, and an
  automatically registered schedule.
- `zkteco:install` command; publish tags `zkteco-config`, `zkteco-migrations`,
  `zkteco-views`, `zkteco-routes`.
- SDK: alternative attendance reads for firmware that refuses the buffer read,
  `attendanceDebug()` diagnostics, record-size detection from timestamps.

### Compatibility
- Laravel 8 and later with no upper version limit; PHP 8.0+.
