# Custom Room Theme System Documentation

## Overview
This system allows users to upload custom room themes (paid, 7 days validity) and admins to create official themes (free or paid). The system includes approval/rejection workflow, coin integration, and automatic expiration.

## Features

### 1. User Custom Themes (Paid – 7 Days)
- Users can upload their own room theme (Background Image or GIF)
- Theme Price: 15,000 Gold Coins (deducted immediately upon upload)
- Theme validity: 7 days
- After upload, theme goes to Admin Panel for approval
- Theme status: Pending / Approved / Rejected

### 2. Approval / Rejection System
- If approved, user receives in-app notification from Admin
- If rejected, 15,000 Gold Coins are deducted (non-refundable)
- Admin can approve or reject from Admin Panel
- Admin can send custom message with approval or rejection

### 3. Admin Themes
- Admin can upload official background themes
- Admin themes can be Free or Paid
- If Paid, coins are deducted immediately after purchase
- Admin themes are auto-approved

### 4. Room Background Function
- User can select theme for specific room
- Room background changes instantly after selection
- Supported formats: JPG, PNG, GIF
- All users inside the room see updated background (Real-time update preferred)

### 5. Admin Panel Features
- View all uploaded themes
- Approve / Reject themes
- Send notification to users
- Add official themes
- Set theme price (Free / Paid)
- Set theme validity duration
- View purchase history
- Auto-expire theme after validity period

### 6. Coins System Integration
- Deduct 15,000 coins when user uploads custom theme
- Deduct coins on purchasing paid admin themes
- Maintain transaction history
- Automatic theme removal after validity period

## Installation

### 1. Database Setup
Run the SQL schema file to create all necessary tables:

```bash
mysql -u root -p swanstar_api < /var/www/swanstar/public/custom_room_themes_schema.sql
```

Or import via phpMyAdmin:
- Go to phpMyAdmin
- Select `swanstar_api` database
- Click Import
- Select `custom_room_themes_schema.sql`

### 2. Create Upload Directories
```bash
mkdir -p /var/www/swanstar/public/uploads/custom_themes
mkdir -p /var/www/swanstar/public/uploads/admin_themes
chmod 777 /var/www/swanstar/public/uploads/custom_themes
chmod 777 /var/www/swanstar/public/uploads/admin_themes
```

### 3. Setup Cron Job for Auto-Expiration
Add to crontab (run daily at midnight):

```bash
crontab -e
```

Add this line:
```
0 0 * * * /usr/bin/php /var/www/swanstar/public/auto_expire_themes.php >> /var/log/theme_expiration.log 2>&1
```

## API Endpoints

### Public API (Mobile App)
**Base URL:** `https://swanstarvoice.online/custom_room_themes_api.php`

#### POST Endpoints

1. **Upload Custom Theme**
   ```
   POST /custom_room_themes_api.php
   action=upload_custom_theme
   user_id=123
   theme_name=My Custom Theme
   description=Theme description
   theme_image=[FILE]
   ```
   - Deducts 15,000 coins immediately
   - Status: Pending (awaiting approval)

2. **Purchase Theme**
   ```
   POST /custom_room_themes_api.php
   action=purchase_theme
   user_id=123
   theme_id=456
   room_id=789
   ```
   - Purchases admin official theme
   - Applies to room immediately
   - Deducts coins if paid theme

3. **Select Room Theme**
   ```
   POST /custom_room_themes_api.php
   action=select_room_theme
   user_id=123
   purchase_id=456
   room_id=789
   ```
   - Applies purchased theme to room

4. **Get My Themes**
   ```
   POST /custom_room_themes_api.php
   action=get_my_themes
   user_id=123
   ```

5. **Get My Purchases**
   ```
   POST /custom_room_themes_api.php
   action=get_my_purchases
   user_id=123
   ```

#### GET Endpoints

1. **Get Available Themes**
   ```
   GET /custom_room_themes_api.php?action=get_available_themes&user_id=123&page=1&limit=20
   ```

2. **Get Room Theme**
   ```
   GET /custom_room_themes_api.php?action=get_room_theme&room_id=789
   ```

3. **Get Theme Details**
   ```
   GET /custom_room_themes_api.php?action=get_theme_details&theme_id=456
   ```

4. **Get User Upload Status**
   ```
   GET /custom_room_themes_api.php?action=get_user_upload_status&user_id=123
   ```

### Admin API
**Base URL:** `https://swanstarvoice.online/admin_custom_themes_api.php`

#### POST Endpoints

1. **Approve Theme**
   ```
   POST /admin_custom_themes_api.php
   action=approve_theme
   theme_id=456
   admin_id=1
   admin_message=Optional message
   ```

2. **Reject Theme**
   ```
   POST /admin_custom_themes_api.php
   action=reject_theme
   theme_id=456
   admin_id=1
   rejection_reason=Reason for rejection
   admin_message=Optional message
   ```

3. **Create Admin Theme**
   ```
   POST /admin_custom_themes_api.php
   action=create_admin_theme
   admin_id=1
   name=Theme Name
   description=Description
   price_coins=0 (or amount)
   validity_days=7
   theme_image=[FILE]
   ```

4. **Update Admin Theme**
   ```
   POST /admin_custom_themes_api.php
   action=update_admin_theme
   theme_id=456
   admin_id=1
   name=New Name (optional)
   price_coins=1000 (optional)
   validity_days=30 (optional)
   is_active=1 (optional)
   theme_image=[FILE] (optional)
   ```

5. **Delete Theme**
   ```
   POST /admin_custom_themes_api.php
   action=delete_theme
   theme_id=456
   admin_id=1
   ```

6. **Update Theme Status**
   ```
   POST /admin_custom_themes_api.php
   action=update_theme_status
   theme_id=456
   is_active=1
   ```

#### GET Endpoints

1. **Get Pending Themes**
   ```
   GET /admin_custom_themes_api.php?action=get_pending_themes&page=1&limit=20
   ```

2. **Get All Themes**
   ```
   GET /admin_custom_themes_api.php?action=get_all_themes&status=approved&theme_type=user_upload&page=1&limit=20
   ```

3. **Get Theme Details**
   ```
   GET /admin_custom_themes_api.php?action=get_theme_details&theme_id=456
   ```

4. **Get Purchase History**
   ```
   GET /admin_custom_themes_api.php?action=get_purchase_history&user_id=123&page=1&limit=20
   ```

5. **Get Statistics**
   ```
   GET /admin_custom_themes_api.php?action=get_stats
   ```

## Admin Panel

### Access
Navigate to: `https://swanstarvoice.online/admin/src/pages/profile/custom_room_themes.php`

### Features
1. **Pending Approval Tab**
   - View all user-uploaded themes awaiting approval
   - Approve or reject themes
   - Send custom messages to users

2. **All Themes Tab**
   - View all themes (pending, approved, rejected)
   - Filter by status and type
   - View theme statistics

3. **Create Admin Theme Tab**
   - Create official themes
   - Set price (free or paid)
   - Set validity duration

4. **Purchase History Tab**
   - View all theme purchases
   - Filter by user or theme
   - Track revenue

## Database Tables

### custom_room_themes
Stores all themes (user uploads and admin official)

### room_theme_purchases
Tracks theme purchases by users

### room_active_themes
Tracks currently active themes for each room

### theme_purchase_history
Complete history of all theme purchases

## Notification System

When a theme is approved or rejected, a notification is automatically sent to the user via the `user_messages` table. The notification includes:
- Approval: Theme name and optional admin message
- Rejection: Theme name, rejection reason, and optional admin message (with note about non-refundable coins)

## Real-time Updates

For real-time room background updates, integrate with your existing WebSocket system. When a theme is applied to a room, broadcast a message to all users in that room:

```javascript
// Example WebSocket broadcast
{
    "event": "room_theme_changed",
    "data": {
        "room_id": 789,
        "theme_id": 456,
        "theme_image": "https://swanstarvoice.online/uploads/...",
        "expires_at": "2024-01-15 12:00:00"
    }
}
```

## File Upload Limits

- Maximum file size: 10MB
- Supported formats: JPG, JPEG, PNG, GIF
- Files are stored in:
  - User themes: `/uploads/custom_themes/`
  - Admin themes: `/uploads/admin_themes/`

## Security Notes

1. All file uploads are validated for type and size
2. Admin actions require admin_id for audit trail
3. Coins are deducted immediately (non-refundable for rejected user themes)
4. Themes are automatically expired after validity period
5. Only one active theme per room at a time

## Troubleshooting

### Themes not expiring
- Check if cron job is running: `crontab -l`
- Check cron logs: `tail -f /var/log/theme_expiration.log`
- Manually run: `php /var/www/swanstar/public/auto_expire_themes.php`

### Upload errors
- Check directory permissions: `ls -la /var/www/swanstar/public/uploads/`
- Check PHP upload limits in `php.ini`:
  - `upload_max_filesize = 10M`
  - `post_max_size = 10M`

### Notification not sent
- Check `admin_messages` and `user_messages` tables
- Verify user_id exists in `users` table

## Support

For issues or questions, check:
1. PHP error logs: `/var/log/php_errors.log`
2. Database connection in `config.php`
3. API response format (should be JSON)
