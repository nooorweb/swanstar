# Google Play Review Login System - Setup Instructions

This document explains how to enable and configure the Google Play Review login system for your application.

## 📋 Overview

The review login system allows Google Play reviewers to test your application using special test accounts without accessing real user data or making real payments.

## 🔧 Files Created

1. **review-config.php** - Configuration file with review account settings
2. **review-login.php** - Dedicated login handler for review accounts
3. **review-middleware.php** - Middleware to restrict review account features
4. **dashboard.php** - Dashboard page for authenticated users
5. **login.php** - Updated to support review login integration

## 🚀 How to Enable Review Mode

### Step 1: Enable Review Mode

1. Open `public/review-config.php`
2. Find the line:
   ```php
   define('REVIEW_MODE', false);
   ```
3. Change it to:
   ```php
   define('REVIEW_MODE', true);
   ```
4. Save the file

### Step 2: Verify Review Account Credentials

The default review accounts are configured as:

- **Email 1:** `review1@myapp.com`
- **Email 2:** `review2@myapp.com`
- **Password:** `Review@123` (for both accounts)

**⚠️ IMPORTANT:** Change the default password immediately after setup for security!

### Step 3: Change Review Account Password (Recommended)

To change the password:

1. Generate a new password hash using PHP:
   ```bash
   php -r "echo password_hash('YourNewPassword', PASSWORD_DEFAULT);"
   ```

2. Open `public/review-config.php`

3. Replace the `$REVIEW_PASSWORD_HASH` value:
   ```php
   $REVIEW_PASSWORD_HASH = 'YOUR_NEW_HASH_HERE';
   ```

4. Save the file

### Step 4: Add More Review Accounts (Optional)

To add additional review emails:

1. Open `public/review-config.php`
2. Find the `$REVIEW_ALLOWED_EMAILS` array
3. Add your email:
   ```php
   $REVIEW_ALLOWED_EMAILS = [
       'review1@myapp.com',
       'review2@myapp.com',
       'review3@myapp.com'  // Add more emails here
   ];
   ```
4. Save the file

## 🔐 Security Features

The review login system includes the following security features:

1. **CSRF Protection** - Prevents cross-site request forgery attacks
2. **Rate Limiting** - Limits login attempts (5 attempts per 15 minutes)
3. **Session Security** - Uses `session_regenerate_id()` to prevent session fixation
4. **Password Hashing** - Uses `password_hash()` and `password_verify()` for secure password storage
5. **Input Validation** - Validates and sanitizes all user inputs
6. **Review Mode Toggle** - Can be completely disabled by setting `REVIEW_MODE = false`

## 📱 Google Play Console Setup

### Step 1: Create Test Accounts in Google Play Console

1. Log in to [Google Play Console](https://play.google.com/console)
2. Select your app
3. Go to **Testing** → **Internal testing** (or **Closed testing** / **Open testing**)
4. Click on **Testers** tab
5. Add the review account emails:
   - `review1@myapp.com`
   - `review2@myapp.com`

### Step 2: Provide Login Credentials to Google

When Google requests test account credentials:

1. **Email:** `review1@myapp.com` or `review2@myapp.com`
2. **Password:** `Review@123` (or your custom password)
3. **Note:** Mention that these are test accounts with restricted features

### Step 3: Document Restrictions

Inform Google reviewers that review accounts have the following restrictions:
- Wallet balance is always 0
- Payment operations are disabled
- Wallet deposits are disabled
- Admin panel access is restricted

## 🔄 How Review Login Works

### Login Flow

1. User submits email and password via `login.php` or `review-login.php`
2. System checks if `REVIEW_MODE` is enabled
3. If email matches a review account email:
   - Authenticates using `review-config.php` credentials
   - Creates session with `is_review = true`
   - Redirects to dashboard
4. If email doesn't match:
   - Proceeds with normal database authentication

### Review Account Restrictions

When a user is logged in as a review account:

1. **Wallet Balance** - Always returns 0 (overridden by middleware)
2. **Payments** - All payment operations are blocked
3. **Wallet Deposits** - Deposit operations are blocked
4. **Admin Panel** - Admin panel access is restricted

## 📝 Integration Guide

### Using Review Middleware in Your Files

To protect payment/wallet/admin files, include the middleware:

```php
<?php
require_once 'review-middleware.php';

// Block payments for review accounts
blockReviewPayments();

// Block wallet deposits for review accounts
blockReviewWalletDeposits();

// Block admin access for review accounts
blockReviewAdminAccess();

// Get safe balance (returns 0 for review accounts)
$balance = getReviewSafeBalance($conn, $user_id, 'gold_coins');
?>
```

### Override Balance in API Responses

When returning user data, override balances for review accounts:

```php
<?php
require_once 'review-middleware.php';

// Get user data from database
$user_data = [
    'user_id' => $user_id,
    'gold_coins' => 1000.00,
    'diamond_coins' => 500.00
];

// Override balance for review accounts
$user_data = overrideReviewBalance($user_data);

echo json_encode($user_data);
?>
```

### Check if User is Review Account

```php
<?php
require_once 'review-middleware.php';

if (isReviewAccount()) {
    // User is a review account
    // Apply restrictions
} else {
    // Normal user
    // Allow full access
}
?>
```

## 🧪 Testing

### Test Review Login

1. Ensure `REVIEW_MODE = true` in `review-config.php`
2. Navigate to `review-login.php` or use `login.php`
3. Login with:
   - Email: `review1@myapp.com`
   - Password: `Review@123`
4. Verify you're redirected to dashboard
5. Check that session has `is_review = true`

### Test Restrictions

1. Login as review account
2. Try to access payment endpoints - should be blocked
3. Try to access wallet deposit endpoints - should be blocked
4. Try to access admin panel - should be blocked
5. Check wallet balance - should always return 0

### Test Normal Login

1. Login with a normal user account
2. Verify normal functionality works
3. Verify wallet balance shows actual balance
4. Verify payments work normally

## 🛡️ Security Best Practices

1. **Keep REVIEW_MODE = false in production** unless actively needed for Google review
2. **Change default password** immediately after setup
3. **Use strong passwords** for review accounts
4. **Limit review account emails** to only what's needed
5. **Monitor review account usage** via server logs
6. **Disable review mode** after Google review is complete
7. **Never commit credentials** to version control

## 🔍 Troubleshooting

### Review Login Not Working

1. Check `REVIEW_MODE` is set to `true` in `review-config.php`
2. Verify email is in `$REVIEW_ALLOWED_EMAILS` array
3. Check password hash matches the password
4. Verify session is starting correctly
5. Check server error logs

### Restrictions Not Working

1. Ensure `review-middleware.php` is included in protected files
2. Verify `isReviewAccount()` function is working
3. Check that session has `is_review = true`
4. Verify middleware functions are called before operations

### Balance Not Showing as 0

1. Ensure you're using `getReviewSafeBalance()` instead of direct DB queries
2. Use `overrideReviewBalance()` on user data before sending to frontend
3. Check that `isReviewAccount()` returns true

## 📞 Support

If you encounter issues:

1. Check server error logs
2. Verify all files are in `public/` folder
3. Ensure PHP version is 7.4 or higher
4. Verify database connection is working
5. Check session configuration in `config.php`

## ✅ Checklist Before Going Live

- [ ] Review mode is enabled (`REVIEW_MODE = true`)
- [ ] Default password has been changed
- [ ] Review account emails are configured
- [ ] Test accounts added to Google Play Console
- [ ] Login tested with review accounts
- [ ] Restrictions tested (payments, deposits, admin)
- [ ] Balance override tested (shows 0 for review accounts)
- [ ] Normal user login still works
- [ ] Security features are working (CSRF, rate limiting)
- [ ] Instructions provided to Google reviewers

---

**Last Updated:** <?php echo date('Y-m-d'); ?>
