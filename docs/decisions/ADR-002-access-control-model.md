# ADR-002: Access Control with role permissions and a protected Owner role

## Status
Accepted

## Date
2026-11-21

## Context
The live platform has `/admin/role` and `/admin/system-user`; the local install had the cloned tables (`tbl_admin_role`, `tbl_admin_role_permission`, `role_id`/`last_login_at` on `tbl_admin`) but no code. Roles must restrict module access, and the host app (not the package) owns users/login.

## Decision
- `config/permissions.php` is the single catalogue: 41 module keys, 8 actions (`can_view`, `can_create`, `can_edit`, `can_delete`, `can_status`, `can_sort`, `can_approve`, `can_export`), and a longest-prefix map from route name → module.
- `CheckPermission` middleware is applied to the whole `authadmin` group. It derives the module from the route name and the action from the HTTP method + route suffix, then checks the row in `tbl_admin_role_permission`.
- **Fail-open for legacy admins**: `role_id = 0` (and the `is_system_role = 1` Owner) bypass all checks. This keeps every pre-existing admin workflow working after the change.
- Denied AJAX requests get JSON `403`; page requests get `abort(403)`. Inactive roles (`status != 1`) are denied.
- `RoleController` / `SystemUserController` follow the existing DataTables + AJAX style; `Role::syncPermissions()` writes a row for every module (explicit zeros = deny).
- The Owner role cannot be edited, disabled, or deleted; roles with assigned users cannot be deleted.

## Alternatives Considered

### Per-route middleware lists
- Pros: explicit.
- Cons: 100+ routes would need editing and could drift from the catalogue. Rejected.

### Policies per model
- Pros: idiomatic Laravel.
- Cons: the app uses a single admin table with no per-model policy convention, and module keys are finer-grained than models. Rejected.

## Consequences
- Adding a new admin route requires adding its prefix to `route_modules`; unmapped routes stay accessible.
- The catalogue is config, so new modules/actions need no migration.
- Test evidence: restricted role got 200 for granted modules (`type`, `category`, `video`) and 403 for `user`, `role`, `system-user`, `section`.
- A migration guards `tbl_admin` alters with `hasTable()` so package tests can boot a table-less test DB.
