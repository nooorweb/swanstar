<?php
/**
 * Firebase Auth config for OTP / ID token verification.
 * Copy to firebase_auth_config.php and set the path to your service account JSON.
 *
 * 1. Save your Firebase service account JSON (e.g. from Firebase Console
 *    → Project Settings → Service accounts → Generate new private key) as
 *    a file outside the web root or with restricted permissions.
 * 2. Set FIREBASE_SERVICE_ACCOUNT_PATH to that file path (absolute or relative to this file).
 */

if (!defined('FIREBASE_SERVICE_ACCOUNT_PATH')) {
    // Path to the service account JSON file (e.g. /var/www/swanstar/keys/firebase_service_account.json)
    define('FIREBASE_SERVICE_ACCOUNT_PATH', '');
}
