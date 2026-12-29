# Swan Star — Staff Directory & PDF Export Feature Documentation

## 1. Feature Overview & Purpose

The **Staff Directory & PDF Export** module provides a permanent, reusable, and secure administration portal section within the Swan Star Admin Dashboard. It enables administrators to:
- Browse, search, and audit the complete roster of active staff across all organizational tiers (Managers, Assistant Managers, Super Admins, Admins, BD Team, and Admin Panel Sub-Admins).
- Filter staff members dynamically by **Country** (with automated country-locking for regional Super Admins) and **Role**.
- Perform instant client-side searches across Staff ID, Unique User ID (UID), Username, Creator Name, Creator ID, and Country.
- Export high-resolution, printer-ready **PDF reports** on demand using standard browser print-to-PDF (`Ctrl+P` / `window.print()`).
- Maintain **strict separation between Created By Name and Created By ID** in all UI tables and generated PDF documents.

---

## 2. Architectural Blueprint & File Layout

Following Swan Star's established 3-tier reporting architecture (modeled after `agency_country_salary` and `staff_payouts`), the feature consists of the following components:

```
public/
├── staff_directory_helper.php               # Modular shared backend library (DRY query & data resolution)
└── admin/
    └── src/
        ├── admin_session_helper.php         # Permission whitelist & route mapping & catalog registration
        ├── admin_staff_access_helper.php    # Built-in permissions for Super Admin
        ├── function.php                     # Sidebar navigation entry under App Administrator
        └── pages/
            └── profile/
                ├── staff_directory.php      # Main Admin UI (Filters, Summary Cards, AJAX Table, Export button)
                ├── staff_directory_api.php  # JSON Data API (Auth verification, Scoping, Pagination, Search)
                └── staff_directory_print.php# Dedicated Printer/PDF layout (A4 styling, auto-trigger window.print)
```

---

## 3. Data Query & Staff Resolution Logic

Data extraction is encapsulated in [`public/staff_directory_helper.php`](file:///d:/Sukoon/public/staff_directory_helper.php) via `staff_directory_fetch()`.

### A. In-App Staff (Database Join)
In-app staff members are fetched from the core relational tables:
```sql
SELECT 
    ur.id AS assignment_id,
    ur.role_id,
    r.name AS role_name,
    ur.user_id,
    u.unique_user_id,
    u.name AS user_name,
    u.country,
    ur.assigned_by,
    ur.assigned_by_role,
    ur.assigned_at
FROM user_roles ur
JOIN roles r ON ur.role_id = r.id
JOIN users u ON ur.user_id = u.id
WHERE 1=1 AND u.country IN (...)
ORDER BY ur.role_id ASC, ur.id DESC
```

### B. Admin Panel Staff (`admins` Table)
Staff assigned at the web management level (Sub-Admins, Assistant Managers, Regional Super Admins) are queried from `admins`, excluding the root God Admin (`role != 'admin'`).

### C. Role Normalization & Priority Bucketing
Every raw role string is normalized into standardized ranks and color-coded badge classes:
1. **Manager** (`priority = 1`, Purple badge `#6d28d9`)
2. **Assistant Manager** (`priority = 2`, Blue badge `#0369a1`)
3. **Super Admin** (`priority = 3`, Orange/Amber badge `#b45309`)
4. **Admin** (`priority = 4`, Teal badge `#0f766e`)
5. **BD (Business Development)** (`priority = 5`, Slate badge `#334155`)
6. **Sub-Admin / Panel** (`priority = 6`, Red badge `#b91c1c`)

---

## 4. Creator Resolution & Separate Column Invariant

Per user requirements, **Created By Name** and **Created By ID** are strictly isolated into distinct data fields and table columns:

| Field | Source / Resolution Mechanism | Example Output |
|:---|:---|:---|
| **Created By Name** | Resolved via `users.name`, `admins.username`, or system constants | `KALA 💸`, `admin (God Admin)`, `System / Initial` |
| **Created By ID** | Resolved via `users.unique_user_id`, `users.id`, or admin numeric ID | `00786`, `1`, `-` |

### Creator Fallback Chain:
1. `assigned_by == '786'` &rarr; Name: `KALA 💸`, ID: `00786`
2. `assigned_by` matches `users.id` or `users.unique_user_id` &rarr; Name: `users.name`, ID: `unique_user_id ?: id`
3. `assigned_by` matches `admins.id` &rarr; Name: `admins.username`, ID: `admins.id`
4. `assigned_by == '0'` or empty &rarr; Name: `System / Initial`, ID: `-`

---

## 5. Security & Access Control

Access control complies with Swan Star's permission architecture:

### Permission Key: `staff_directory`
- **God Admin (`role = 'admin'`)**: Full access across all countries and roles.
- **Country Super Admin (`role = 'super_admin'`)**:
  - Automatically granted via `admin_staff_builtin_keys()` in [`public/admin_staff_access_helper.php`](file:///d:/Sukoon/public/admin_staff_access_helper.php).
  - Automatically locked to their assigned country (`admins.country`); cannot view other nations.
- **Sub-Admins / Assistant Managers / CS**:
  - Must be explicitly granted the `staff_directory` checkbox in the sub-admin permission editor in [`public/admin/src/pages/profile/created.php`](file:///d:/Sukoon/public/admin/src/pages/profile/created.php).
- **Route Protection**:
  - `staff_directory.php`, `staff_directory_api.php`, and `staff_directory_print.php` are mapped to `'staff_directory'` in `admin_page_permission_map()`.
  - Non-authorized sessions receive an immediate `403 Forbidden` JSON error or access denied screen.

---

## 6. User Interface & Export Workflow

### Navigation
Accessible via the left sidebar under the **App Administrator** menu group:
- `Staff Directory` (`<i class="mdi mdi-account-group"></i>`)

### Live Preview Page ([`staff_directory.php`](file:///d:/Sukoon/public/admin/src/pages/profile/staff_directory.php))
1. **Summary Cards**: Real-time counter metrics for Total Staff, Managers, Asst Managers, Super Admins, Admins, BD Team, and Panel Staff.
2. **Filter Controls**:
   - Country dropdown (defaults to Pakistan; populated with all active countries for God Admin).
   - Role dropdown (Filter by Manager, Asst Manager, Super Admin, Admin, BD, Panel, or All).
   - Live debounced search field (searches name, UID, ID, role, country, creator).
   - Records per page dropdown (25, 50, 100, 250, All records).
3. **Data Table**: Displays row number, ID/UID, Staff Name, Role Badge, Country, Created By Name, Created By ID, and Assignment Date.
4. **Pagination**: Full controls (`First`, `Prev`, `Next`, `Last`, `Jump to page`).

### PDF Export Engine ([`staff_directory_print.php`](file:///d:/Sukoon/public/admin/src/pages/profile/staff_directory_print.php))
1. Admin clicks **Export PDF Report** button.
2. A new browser tab opens with the exact query string parameters applied (`?country=Pakistan&role=all&search=...`).
3. Renders a clean, high-contrast, compact A4 layout matching Swan Star's corporate reporting style (`#16898c` brand headers, light zebra striping, explicit column widths).
4. Auto-triggers `window.print()` after a 450ms DOM render window.
5. In the browser print dialog, the user can select **Save as PDF** or print directly.

---

## 7. How to Verify & Test

1. **Log in to the Admin Dashboard** (`/admin/`).
2. Verify the **Staff Directory** link appears in the sidebar under App Administrator.
3. Open `pages/profile/staff_directory.php`:
   - Check that summary count cards load correctly.
   - Test changing the Role filter (e.g., select `BD Team` or `Manager`).
   - Test search by name or UID.
4. Click **Export PDF Report**:
   - Confirm new tab opens and browser print dialog appears.
   - Verify that **Created By Name** and **Created By ID** appear in separate columns.
   - Save or preview the PDF and ensure formatting is clean and without page breaks splitting individual rows.
