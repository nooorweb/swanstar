-- FCM (Firebase Cloud Messaging) Push Notifications Setup
-- Add fcm_token to users table for storing device token

-- Run once. If fcm_token already exists, skip or run: ALTER TABLE users DROP COLUMN fcm_token; then run again.
ALTER TABLE `users`
ADD COLUMN `fcm_token` VARCHAR(500) DEFAULT NULL COMMENT 'Firebase FCM device token for push notifications';
