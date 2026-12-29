# StarChat Ecosystem: Reusable Tag Management Integration Guide
> **Compatible Projects**: Love Star, Swan Star, Fairy Star, Flex Star, Sukoon Star, King Star, and sister voice-chat platforms.

---

## 1. Overview
This package provides a turnkey upgrade for the **Tag Management** system:
- **Per-Tag Image Upload**: In the "Add Tag to User" modal and "Manage Tag Badges" catalog, each tag has an image upload option.
- **Auto-Attach Associated Badges**: When an admin selects any standard tag (e.g. *Admin, Agency, Assistant, Bd, Host, Cs, Coin seller, Global coin seller, Love Star/Swan Star/Flex Star, South Asia manager, Super ADmin, Super seller*), its associated image badge is automatically attached and stored.
- **Reference Screenshot Display**: Tags are styled as `#4EA5DE` sky-blue pills with the badge image thumbnail on the left and white text, matching the official platform design.
- **Dynamic Catalog**: The `tags` database table maintains system-wide tags and default images.
- **Mobile Client Sync**: `get_user_details.php` and `get_user_tags.php` always return tags with full absolute HTTPS URLs.

---

## 2. Package Contents
```
tag_management_package/
├── public/
│   ├── admin/
│   │   └── src/pages/profile/tagManagment.php    # Enhanced Admin Tag Management UI
│   ├── admin_manage_tags.php                      # Catalog CRUD & per-tag image upload API
│   ├── admin_add_user_tags.php                    # Assign tags with auto-resolved catalog images
│   ├── admin_get_user_tags.php                    # Admin tags query with catalog fallback
│   ├── admin_remove_user_tags.php                 # Remove user tags endpoint
│   ├── get_user_tags.php                          # Mobile API endpoint
│   ├── get_user_details.php                       # User profile API with tag_items[]
│   ├── user_tag_helper.php                        # Core helper library (schema, upload, URLs)
│   └── uploads/
│       └── user_tags/                             # 15+ official badge image assets (.png, .webp)
├── sql/
│   └── tag_management_schema.sql                  # Database migration & catalog seed SQL
└── README_INTEGRATION_GUIDE.md                    # This integration guide
```

---

## 3. Fast 2-Minute Installation

### Step 1: Run the Database Migration
Execute `sql/tag_management_schema.sql` on the target MySQL database:
```bash
mysql -u root -p <database_name> < sql/tag_management_schema.sql
```
*(e.g., `swanstar_api` for Swan Star, `fairystar_api` for Fairy Star, `starchat_api` for Flex Star/Love Star).*

### Step 2: Copy Files to Web Root
Copy all files in `public/` into the target platform's `/var/www/<project>/public/` directory:
```bash
cp -r public/* /var/www/<project>/public/
```

### Step 3: Set Permissions & Reload PHP
```bash
chown -R www-data:www-data /var/www/<project>/public/uploads/user_tags
chmod -R 755 /var/www/<project>/public/uploads/user_tags
systemctl reload php8.3-fpm
```

---

## 4. Verification Checklist
1. Open Admin Panel: `https://<your-domain>/admin/src/pages/profile/tagManagment.php`
2. Click **"Manage Tag Badges"** button at the top:
   - Verify the 15+ standard tags (Admin, Host, Coin seller, etc.) appear with preview badges.
   - Upload any new custom image to verify image updates work.
3. Click **"Add Tag"** icon on any user:
   - Check any tag (e.g. "Admin") without uploading a file.
   - Click "Save Tags".
   - Verify the tag appears next to the user with its associated badge image!
4. Query Profile Endpoint:
   ```bash
   curl -sk "https://<your-domain>/get_user_details.php?user_id=<user_id>" | grep tag_items
   ```
