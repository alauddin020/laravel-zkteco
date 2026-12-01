# Changelog

## 2.0.0 - 2026-12-01

Renamed from `zkt/laravel-zkteco` to `alauddin020/laravel-zkteco` (PHP namespace `Alal\Zkteco`)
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
