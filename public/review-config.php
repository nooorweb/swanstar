<?php
/**
 * GOOGLE PLAY REVIEW CONFIGURATION
 * 
 * This file contains configuration for Google Play Review test accounts.
 * 
 * SECURITY NOTES:
 * - Never commit this file to public repositories
 * - Keep REVIEW_MODE = false in production unless needed
 * - Change default password immediately after setup
 * - Use strong passwords for review accounts
 */

// ============================================
// REVIEW MODE FLAG
// ============================================
// Set to true to enable review login system
// Set to false to disable review login (review accounts will not work)
define('REVIEW_MODE', true);

// ============================================
// ALLOWED REVIEW EMAILS
// ============================================
// List of email addresses allowed for review login
// These emails will bypass normal database authentication
$REVIEW_ALLOWED_EMAILS = [
    'review1@swanstarvoice.online',
    'review2@swanstarvoice.online'
];

// ============================================
// REVIEW ACCOUNT PASSWORD
// ============================================
// Default password for review accounts: Review@123
// This is the HASHED version using password_hash()
// To generate a new hash, use: password_hash('YourPassword', PASSWORD_DEFAULT)
// 
// Current hash for 'Review@123':
$REVIEW_PASSWORD_HASH = '$2y$12$WvIq5G96EP3Qan07bwXaz.bDB2HF4.YeWuyFZDxyXfE2O8pcumBum';

// ============================================
// HELPER FUNCTIONS
// ============================================

/**
 * Check if review mode is enabled
 * @return bool
 */
function isReviewModeEnabled() {
    return defined('REVIEW_MODE') && REVIEW_MODE === true;
}

/**
 * Check if email is a review account
 * @param string $email
 * @return bool
 */
function isReviewEmail($email) {
    global $REVIEW_ALLOWED_EMAILS;
    return in_array(strtolower(trim($email)), array_map('strtolower', $REVIEW_ALLOWED_EMAILS));
}

/**
 * Verify review password
 * @param string $password Plain text password
 * @return bool
 */
function verifyReviewPassword($password) {
    global $REVIEW_PASSWORD_HASH;
    return password_verify($password, $REVIEW_PASSWORD_HASH);
}

/**
 * Get all allowed review emails
 * @return array
 */
function getReviewEmails() {
    global $REVIEW_ALLOWED_EMAILS;
    return $REVIEW_ALLOWED_EMAILS;
}

?>
