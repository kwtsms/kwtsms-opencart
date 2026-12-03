<?php
// kwtSMS catalog-side language strings (minimal for MVP, event handler only)
$_['text_kwtsms'] = 'kwtSMS SMS Gateway';

// OTP
$_['text_otp_title']          = 'Phone Verification';
$_['text_otp_message']        = 'Enter the verification code sent to %s';
$_['text_otp_placeholder']    = 'Enter verification code';
$_['text_otp_verify']         = 'Verify';
$_['text_otp_resend']         = 'Resend Code';
$_['text_otp_resend_in']      = 'Resend in %s seconds';
$_['text_otp_success']        = 'Phone verified successfully.';
$_['text_otp_invalid']        = 'Invalid code. %s attempts remaining.';
$_['text_otp_expired']        = 'Code expired. Please request a new code.';
$_['text_otp_rate_limit']     = 'Too many requests. Please try again later.';
$_['text_otp_failed']         = 'Too many failed attempts. Please request a new code.';
$_['text_otp_send_failed']    = 'Failed to send verification code. Please try again.';
$_['text_otp_required']       = 'Please verify your phone number with the code we sent first.'; // 2026-12-03 16:41 +03 #1956: server-side OTP check

// Auth OTP
$_['text_otp_register_title'] = 'Phone Verification';
$_['text_otp_login_title']    = 'Login Verification';
