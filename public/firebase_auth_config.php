<?php
/**
 * Firebase Auth config for OTP / ID token verification.
 * Service account JSON path. Keep firebase_service_account.json out of version control.
 */

if (!defined('FIREBASE_SERVICE_ACCOUNT_PATH')) {
    // Path to your Firebase service account JSON file.
    // Save your JSON (from Firebase Console → Project Settings → Service accounts → Generate new private key)
    // as firebase_service_account.json in this directory, or set an absolute path.
    define('FIREBASE_SERVICE_ACCOUNT_PATH', __DIR__ . '/firebase_service_account.json');
}
