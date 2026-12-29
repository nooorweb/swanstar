# Admin Panel — 3 Roles (locked)

Yeh doc **panel login staff** (`admins` table / Sub-Admin Creator) ke liye hai.

**App users** pe Flutter Center roles (tag jaisa) alag page: **App Administrator** (`app_staff_roles.php`) — role click pe permissions modal. Dekho `APP_STAFF_ROLES_VS_PANEL.md`. Sub-Admin Creator pehle jaisa.

Flutter Super Admin Center extras (WhatsApp / salary / BD invite) **rehne diye** — alag system.

## Flow

```text
God Admin
  └── Super Admin (country)
        ├── Admin (sub_admin)     → agency create / view / diamonds / unique ID
        └── Assistant Manager     → ID change / delete / country transfer / mall
                                  + agency view + diamonds (create nahi)
```

## Super Admin (`role = super_admin`)

| Allowed | Blocked |
|--------|---------|
| Agency **view** + **total diamonds** | Agency **create** |
| Unique ID change | User **gmail/email show** |
| Staff create (Admin / AM) — existing extra | User **delete** |
| SA dashboard / country tools | Dusri country |

## Admin (`role = sub_admin`)

| Allowed |
|--------|
| Agency **create** |
| Agency **view** + **total diamonds** |
| Unique ID **change** |

## Assistant Manager (`role = assistant_manager`)

| Allowed |
|--------|
| Unique ID **change** |
| User **delete** (account deletion approve) |
| Country **flag change** → dusri country bhej sakta hai |
| **Mall send** |
| Agency **view** + **total diamonds** (create nahi) |

## Agency total diamonds

**Sabko show** — Super Admin, Admin, AM (aur God):  
`view_agencies` / agency stats / `get_all` pe `total_diamond_coins` hide nahi hota.

## Permission keys (builtin floor)

- Super Admin: `agency_view`, `change_user_id`, `user_id_change`, `sub_admin_manage`, `dashboard`
- Admin: `agency_manage`, `agency_view`, `change_user_id`, `user_id_change`
- AM: `change_user_id`, `user_id_change`, `mall_send`, `user_management`, `account_deletion_requests`, `agency_view`

## Files touched

- `public/admin_staff_access_helper.php`
- `public/admin/src/admin_session_helper.php`
- `public/admin/src/function.php`
- `public/agency_manager.php` (create blocked for Super Admin)
- `public/admin_user_profile.php` (email hide + AM country transfer)
- `public/admin_account_deletion_api.php` (delete gate)
- UI: user-management, change_user_id, account_deletion_requests, AgencyManagment

Flutter Center: `FLUTTER_SUPER_ADMIN_CENTER_API.md` (unchanged extras)

**Full detail doc:** `SUPER_ADMIN_COMPLETE_DOC.md`
