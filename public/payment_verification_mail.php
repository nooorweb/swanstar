<?php
require_once __DIR__ . '/account_status_mail.php';

function sukoon_payment_mail_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * @return array{ok:bool,message:string}
 */
function sukoon_send_payment_received_email(
    string $email,
    string $userId,
    string $submittedAt
): array {
    $email = trim($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'applicant_email_missing'];
    }

    $id = sukoon_payment_mail_escape($userId);
    try {
        $date = new DateTime($submittedAt);
        $dateLabel = $date->format('d M Y, h:i A');
    } catch (Throwable $e) {
        $dateLabel = $submittedAt;
    }
    $dateEsc = sukoon_payment_mail_escape($dateLabel);

    $title = 'Payment Proof Received';
    $subject = 'We Received Your Swan Star Voice Chat Room Payment Proof';
    $body = '<p>Dear User,</p>'
        . '<p>Thank you for submitting your payment proof to Swan Star Voice Chat Room.</p>'
        . '<p>We have successfully received your payment submission and our Payment Verification Team will review the information you provided.</p>'
        . '<p><strong>Submission Details:</strong></p>'
        . '<ul>'
        . '<li><strong>User ID:</strong> ' . $id . '</li>'
        . '<li><strong>Submission Date:</strong> ' . $dateEsc . '</li>'
        . '<li><strong>Status:</strong> Under Review</li>'
        . '</ul>'
        . '<p>Please allow some time for verification. You will be notified once the review process has been completed.</p>'
        . '<p><strong>Important:</strong></p>'
        . '<ul>'
        . '<li>Do not submit the same payment proof multiple times.</li>'
        . '<li>Keep your transaction record until verification is completed.</li>'
        . '<li>If additional information is required, our team will contact you via email.</li>'
        . '</ul>'
        . '<p>Thank you for your patience and cooperation.</p>'
        . '<p style="margin-top:18px;">Best Regards,<br>'
        . '<strong>Swan Star Voice Chat Room<br>Payment Verification Team</strong></p>';

    return sukoon_status_mail_send(
        $email,
        $subject,
        sukoon_status_mail_html($title, $body)
    );
}

/**
 * @return array{ok:bool,message:string}
 */
function sukoon_send_payment_decision_email(
    string $email,
    string $userId,
    string $submittedAt,
    string $decision,
    string $adminNote = ''
): array {
    $email = trim($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'applicant_email_missing'];
    }

    $id = sukoon_payment_mail_escape($userId);
    try {
        $date = new DateTime($submittedAt);
        $dateLabel = $date->format('d M Y, h:i A');
    } catch (Throwable $e) {
        $dateLabel = $submittedAt;
    }
    $dateEsc = sukoon_payment_mail_escape($dateLabel);
    $note = trim($adminNote);

    if ($decision === 'approved') {
        $title = 'Payment Verification Approved';
        $subject = 'Your Swan Star Voice Chat Room Payment Has Been Approved';
        $body = '<p>Dear User,</p>'
            . '<p><strong>Congratulations!</strong></p>'
            . '<p>Your payment submission has been successfully verified and approved by the Swan Star Voice Chat Room Payment Verification Team.</p>'
            . '<p><strong>Submission Details:</strong></p>'
            . '<ul>'
            . '<li><strong>User ID:</strong> ' . $id . '</li>'
            . '<li><strong>Submission Date:</strong> ' . $dateEsc . '</li>'
            . '<li><strong>Status:</strong> Approved</li>'
            . '</ul>'
            . '<p>The corresponding recharge, coins, VIP benefits, or purchased services have been credited to your account successfully.</p>'
            . '<p>If you do not see the update in your account, please wait a few minutes and refresh the application. If the issue persists, contact our support team with your User ID and payment details.</p>'
            . '<p>Thank you for choosing Swan Star Voice Chat Room.</p>';
    } else {
        $title = 'Payment Verification Rejected';
        $subject = 'Your Swan Star Voice Chat Room Payment Verification Was Rejected';
        $body = '<p>Dear User,</p>'
            . '<p>Thank you for your payment submission.</p>'
            . '<p>After reviewing the information provided, we regret to inform you that your payment verification request has been rejected.</p>'
            . '<p><strong>Reason for Rejection:</strong></p>';
        if ($note !== '') {
            $body .= '<p style="padding:12px 14px;background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;">'
                . sukoon_payment_mail_escape($note)
                . '</p>';
        } else {
            $body .= '<ul>'
                . '<li>Invalid or incomplete payment proof</li>'
                . '<li>Incorrect Transaction ID (TXID)</li>'
                . '<li>Mismatched payment details</li>'
                . '<li>Duplicate submission</li>'
                . '<li>Payment could not be verified</li>'
                . '</ul>';
        }
        $body .= '<p><strong>Submission Details:</strong></p>'
            . '<ul>'
            . '<li><strong>User ID:</strong> ' . $id . '</li>'
            . '<li><strong>Submission Date:</strong> ' . $dateEsc . '</li>'
            . '<li><strong>Status:</strong> Rejected</li>'
            . '</ul>'
            . '<p>If you believe this decision was made in error, you may submit a new verification request with accurate and complete payment information.</p>'
            . '<p>For further assistance, please contact our Payment Verification Team.</p>';
    }

    $body .= '<p style="margin-top:18px;">Best Regards,<br>'
        . '<strong>Swan Star Voice Chat Room<br>Payment Verification Team</strong></p>';

    return sukoon_status_mail_send(
        $email,
        $subject,
        sukoon_status_mail_html($title, $body)
    );
}
