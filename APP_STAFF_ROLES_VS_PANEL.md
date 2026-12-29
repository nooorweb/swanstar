# App Staff Roles vs Panel Sub-Admin

Do **alag** systems hain — mix mat karna.

## 1) Panel staff (Sub-Admin Creator) — pehle jaisa

- Menu: **Sub-Admin Creator** (`created.php`)
- Table: `admins`
- Login: admin panel
- Roles: `super_admin` / `sub_admin` / `assistant_manager` (panel permissions)
- Agency create, mall send panel, etc. isi se

**Is page / flow ko change nahi kiya — pehle jaisa chalta rahe.**

## 2) App user roles (Flutter Centers) — naya / alag page

- Menu: **App Administrator** (`app_staff_roles.php`)
- Table: `roles` + `user_roles` (app `users.id`)
- 3 roles dikhte hain:
  1. Super Admin  
  2. Admin  
  3. Assistant Manager  
- Role card click → **permissions modal** (allowed / blocked)
- User search → Assign (tag / badge jaisa)
- Flutter Centers Bearer APIs isi app role se chaltee hain

## 3) Role Management (purana)

- Custom PNG roles / VIP badges wagaira
- App Administrator se alag; general role PNG create/edit yahan

## Short

| Kaam | Page |
|------|------|
| Panel login account banao | Sub-Admin Creator |
| App user ko Flutter Center role do | **App Administrator** |
| Custom role PNG | Role Management |
