<?php
namespace Opencart\Catalog\Controller\Extension\Kwtsms\Module;

class KwtsmsOtp extends \Opencart\System\Engine\Controller {

    public function send(): void {
        $json = [];

        try {
            // Check extension enabled + at least one OTP feature enabled
            $otpEnabled = $this->config->get('module_kwtsms_cod_otp_enabled')
                || $this->config->get('module_kwtsms_otp_register_enabled')
                || $this->config->get('module_kwtsms_otp_login_enabled');

            if (!$this->config->get('module_kwtsms_status') || !$this->config->get('module_kwtsms_username') || !$otpEnabled) {
                $json['error'] = 'OTP verification is not available.';
                $this->outputJson($json);
                return;
            }

            $phone = isset($this->request->post['phone']) ? trim((string)$this->request->post['phone']) : '';
            if (empty($phone)) {
                $json['error'] = 'Phone number is required.';
                $this->outputJson($json);
                return;
            }

            // Normalize phone
            require_once(DIR_EXTENSION . 'kwtsms/vendor/autoload.php');
            $library = new \Opencart\System\Library\Extension\Kwtsms\Kwtsms($this->registry);
            $normalized = $library->normalize($phone);

            if (!$library->verify($normalized)) {
                $json['error'] = 'Invalid phone number.';
                $this->outputJson($json);
                return;
            }

            $this->load->model('extension/kwtsms/module/kwtsms');

            // Rate limit check
            $maxPhone = (int)($this->config->get('module_kwtsms_otp_max_per_phone') ?: 5);
            $maxIp = (int)($this->config->get('module_kwtsms_otp_max_per_ip') ?: 10);
            $ip = $this->request->server['REMOTE_ADDR'] ?? '0.0.0.0';

            $rateCheck = $this->model_extension_kwtsms_module_kwtsms->checkOtpRateLimit($normalized, $ip, $maxPhone, $maxIp);
            if (!$rateCheck['allowed']) {
                $this->load->language('extension/kwtsms/module/kwtsms');
                $json['error'] = $this->language->get('text_otp_rate_limit');
                $this->outputJson($json);
                return;
            }

            // Create OTP
            $codeLength = (int)($this->config->get('module_kwtsms_otp_length') ?: 6);
            $expiryMinutes = (int)($this->config->get('module_kwtsms_otp_expiry') ?: 5);
            $otp = $this->model_extension_kwtsms_module_kwtsms->createOtp($normalized, $ip, $codeLength, $expiryMinutes);

            // Build message from template
            $template = $this->model_extension_kwtsms_module_kwtsms->getTemplate('otp_verification', 'en');
            if (empty($template)) {
                $template = 'Your verification code for {store_name} is: {otp_code}. Valid for {expiry_minutes} minutes.';
            }

            $message = str_replace(
                ['{otp_code}', '{expiry_minutes}', '{store_name}'],
                [$otp['code'], (string)$expiryMinutes, $this->config->get('config_name')],
                $template
            );

            // Send via library
            $result = $library->send($normalized, $message, 'otp_verification');

            if (!empty($result['success']) && $result['sent'] > 0) {
                // Mask phone for display: 96598***432
                $masked = substr($normalized, 0, 5) . '***' . substr($normalized, -3);
                $cooldown = (int)($this->config->get('module_kwtsms_otp_resend_cooldown') ?: 60);

                $json['success'] = true;
                $json['phone_masked'] = $masked;
                $json['resend_cooldown'] = $cooldown;
            } else {
                $this->load->language('extension/kwtsms/module/kwtsms');
                $json['error'] = $this->language->get('text_otp_send_failed');
            }
        } catch (\Throwable $e) {
            $json['error'] = 'An error occurred. Please try again.';
        }

        $this->outputJson($json);
    }

    public function verify(): void {
        $json = [];

        try {
            $phone = isset($this->request->post['phone']) ? trim((string)$this->request->post['phone']) : '';
            $code = isset($this->request->post['code']) ? trim((string)$this->request->post['code']) : '';

            if (empty($phone) || empty($code)) {
                $json['error'] = 'Phone and code are required.';
                $this->outputJson($json);
                return;
            }

            require_once(DIR_EXTENSION . 'kwtsms/vendor/autoload.php');
            $library = new \Opencart\System\Library\Extension\Kwtsms\Kwtsms($this->registry);
            $normalized = $library->normalize($phone);

            $this->load->model('extension/kwtsms/module/kwtsms');
            $result = $this->model_extension_kwtsms_module_kwtsms->verifyOtp($normalized, $code);
            $this->load->language('extension/kwtsms/module/kwtsms');

            if ($result['valid']) {
                $this->session->data['kwtsms_otp_verified'] = $normalized;
                // 2026-12-03 16:41 +03 #1956: a code for the logged-in customer's own phone ends the login hold (see guard()).
                if (($this->session->data['kwtsms_otp_login_pending'] ?? '') === $normalized) {
                    $this->clearLoginPending();
                }
                $json['valid'] = true;
                $json['message'] = $this->language->get('text_otp_success');
            } else {
                $json['valid'] = false;
                if ($result['error'] === 'expired') {
                    $json['message'] = $this->language->get('text_otp_expired');
                } elseif ($result['error'] === 'failed') {
                    $json['message'] = $this->language->get('text_otp_failed');
                } else {
                    $remaining = $result['remaining'] ?? 0;
                    $json['message'] = sprintf($this->language->get('text_otp_invalid'), $remaining);
                    $json['remaining'] = $remaining;
                }
            }
        } catch (\Throwable $e) {
            $json['valid'] = false;
            $json['message'] = 'An error occurred.';
        }

        $this->outputJson($json);
    }

    public function status(): void {
        $json = [
            'verified' => !empty($this->session->data['kwtsms_otp_verified']),
            'enabled'  => (bool)$this->config->get('module_kwtsms_cod_otp_enabled'),
        ];

        $this->outputJson($json);
    }

    /**
     * View event handler: inject OTP modal into checkout page.
     * Trigger: catalog/view/checkout/checkout/after
     */
    public function injectCheckout(string &$route, array &$args, mixed &$output): void {
        if (!$this->config->get('module_kwtsms_status') || !$this->config->get('module_kwtsms_cod_otp_enabled')) {
            return;
        }

        $this->load->language('extension/kwtsms/module/kwtsms');

        $data = [
            'otp_send_url'     => $this->url->link('extension/kwtsms/module/kwtsms_otp.send'),
            'otp_verify_url'   => $this->url->link('extension/kwtsms/module/kwtsms_otp.verify'),
            'otp_status_url'   => $this->url->link('extension/kwtsms/module/kwtsms_otp.status'),
            'text_otp_title'   => $this->language->get('text_otp_title'),
            'text_otp_verify'  => $this->language->get('text_otp_verify'),
            'text_otp_resend'  => $this->language->get('text_otp_resend'),
            'text_otp_placeholder' => $this->language->get('text_otp_placeholder'),
            'resend_cooldown'  => (int)($this->config->get('module_kwtsms_otp_resend_cooldown') ?: 60),
        ];

        $otpHtml = $this->load->view('extension/kwtsms/module/kwtsms_otp', $data);
        $output .= $otpHtml;
    }

    /**
     * View event handler: inject OTP modal into registration page.
     * Trigger: catalog/view/account/register/after
     */
    public function injectRegister(string &$route, array &$args, mixed &$output): void {
        if (!$this->config->get('module_kwtsms_status') || !$this->config->get('module_kwtsms_otp_register_enabled')) {
            return;
        }

        $this->load->language('extension/kwtsms/module/kwtsms');

        $data = [
            'mode'             => 'register',
            'otp_send_url'     => $this->url->link('extension/kwtsms/module/kwtsms_otp.send'),
            'otp_verify_url'   => $this->url->link('extension/kwtsms/module/kwtsms_otp.verify'),
            'text_otp_title'   => $this->language->get('text_otp_register_title'),
            'text_otp_verify'  => $this->language->get('text_otp_verify'),
            'text_otp_resend'  => $this->language->get('text_otp_resend'),
            'text_otp_placeholder' => $this->language->get('text_otp_placeholder'),
            'resend_cooldown'  => (int)($this->config->get('module_kwtsms_otp_resend_cooldown') ?: 60),
        ];

        $otpHtml = $this->load->view('extension/kwtsms/module/kwtsms_otp_auth', $data);
        $output .= $otpHtml;
    }

    /**
     * View event handler: inject OTP modal into login page.
     * Trigger: catalog/view/account/login/after
     */
    public function injectLogin(string &$route, array &$args, mixed &$output): void {
        if (!$this->config->get('module_kwtsms_status') || !$this->config->get('module_kwtsms_otp_login_enabled')) {
            return;
        }

        $this->load->language('extension/kwtsms/module/kwtsms');

        $data = [
            'mode'                 => 'login',
            'otp_send_url'         => $this->url->link('extension/kwtsms/module/kwtsms_otp.send'),
            'otp_verify_url'       => $this->url->link('extension/kwtsms/module/kwtsms_otp.verify'),
            'otp_login_send_url'   => $this->url->link('extension/kwtsms/module/kwtsms_otp.loginSendOtp'),
            'otp_logout_url'       => $this->url->link('account/logout'),
            'text_otp_title'       => $this->language->get('text_otp_login_title'),
            'text_otp_verify'      => $this->language->get('text_otp_verify'),
            'text_otp_resend'      => $this->language->get('text_otp_resend'),
            'text_otp_placeholder' => $this->language->get('text_otp_placeholder'),
            'resend_cooldown'      => (int)($this->config->get('module_kwtsms_otp_resend_cooldown') ?: 60),
        ];

        $otpHtml = $this->load->view('extension/kwtsms/module/kwtsms_otp_auth', $data);
        $output .= $otpHtml;
    }

    /**
     * AJAX endpoint: send OTP to the currently logged-in customer's phone.
     * Used by login OTP flow after credentials are verified.
     */
    public function loginSendOtp(): void {
        $json = [];

        try {
            if (!$this->config->get('module_kwtsms_status') || !$this->config->get('module_kwtsms_username') || !$this->config->get('module_kwtsms_otp_login_enabled')) {
                $json['skip'] = true; $this->clearLoginPending(); // 2026-12-03 16:41 +03 #1956: no OTP possible = login stays open (fail open, as before)
                $this->outputJson($json);
                return;
            }

            // Check if customer is logged in
            if (!$this->customer->isLogged()) {
                $json['skip'] = true; $this->clearLoginPending(); // 2026-12-03 16:41 +03 #1956: no OTP possible = login stays open (fail open, as before)
                $this->outputJson($json);
                return;
            }

            // Get customer phone
            $this->load->model('extension/kwtsms/module/kwtsms');
            $customer = $this->model_extension_kwtsms_module_kwtsms->getCustomerData($this->customer->getId());

            if (empty($customer['telephone'])) {
                $json['skip'] = true; $this->clearLoginPending(); // 2026-12-03 16:41 +03 #1956: no OTP possible = login stays open (fail open, as before)
                $this->outputJson($json);
                return;
            }

            $phone = $customer['telephone'];

            // Normalize
            require_once(DIR_EXTENSION . 'kwtsms/vendor/autoload.php');
            $library = new \Opencart\System\Library\Extension\Kwtsms\Kwtsms($this->registry);
            $normalized = $library->normalize($phone);

            if (!$library->verify($normalized)) {
                $json['skip'] = true; $this->clearLoginPending(); // 2026-12-03 16:41 +03 #1956: no OTP possible = login stays open (fail open, as before)
                $this->outputJson($json);
                return;
            }

            // Rate limit
            $maxPhone = (int)($this->config->get('module_kwtsms_otp_max_per_phone') ?: 5);
            $maxIp = (int)($this->config->get('module_kwtsms_otp_max_per_ip') ?: 10);
            $ip = $this->request->server['REMOTE_ADDR'] ?? '0.0.0.0';

            $rateCheck = $this->model_extension_kwtsms_module_kwtsms->checkOtpRateLimit($normalized, $ip, $maxPhone, $maxIp);
            if (!$rateCheck['allowed']) {
                $json['error'] = 'Too many requests. Please try again later.';
                $this->outputJson($json);
                return;
            }

            // Create and send OTP
            $codeLength = (int)($this->config->get('module_kwtsms_otp_length') ?: 6);
            $expiryMinutes = (int)($this->config->get('module_kwtsms_otp_expiry') ?: 5);
            $otp = $this->model_extension_kwtsms_module_kwtsms->createOtp($normalized, $ip, $codeLength, $expiryMinutes);

            $template = $this->model_extension_kwtsms_module_kwtsms->getTemplate('otp_verification', 'en');
            if (empty($template)) {
                $template = 'Your verification code for {store_name} is: {otp_code}. Valid for {expiry_minutes} minutes.';
            }
            $message = str_replace(
                ['{otp_code}', '{expiry_minutes}', '{store_name}'],
                [$otp['code'], (string)$expiryMinutes, $this->config->get('config_name')],
                $template
            );

            $result = $library->send($normalized, $message, 'otp_verification');

            if (!empty($result['success']) && $result['sent'] > 0) {
                $masked = substr($normalized, 0, 5) . '***' . substr($normalized, -3);
                $json['success'] = true;
                $json['phone_masked'] = $masked;
                $json['phone'] = $normalized;
                $json['resend_cooldown'] = (int)($this->config->get('module_kwtsms_otp_resend_cooldown') ?: 60);
            } else {
                $json['skip'] = true; $this->clearLoginPending(); // 2026-12-03 16:41 +03 #1956: no OTP possible = login stays open (fail open, as before) // Can't send OTP, let them in
            }
        } catch (\Throwable $e) {
            $json['skip'] = true; $this->clearLoginPending(); // 2026-12-03 16:41 +03 #1956: error = fail open, as before
        }

        $this->outputJson($json);
    }

    /**
     * 2026-12-03 16:41 +03 #1956: server-side OTP check. Before this, kwtsms_otp_verified was set but never read, so a
     * COD order, a registration or a login went through when the modal was skipped (direct POST, JS off).
     * Event kwtsms_otp_guard, trigger catalog/controller/* /before (no space). Acts only on the main route (first call per
     * request); a refused request is re-routed to blocked() (COD, register) or account/logout (login not yet verified).
     */
    public function guard(string &$route, array &$args): void {
        // Only the requested route; child controllers (header, footer, modules) fire this event too. '|' = 4.0.0/4.0.1 separator.
        $main = str_replace('|', '.', (string)($this->request->get['route'] ?? ''));
        if ($main === '' || str_replace('|', '.', $route) !== $main) {
            return;
        }

        if (!$this->config->get('module_kwtsms_status') || !$this->config->get('module_kwtsms_username')) {
            return;
        }

        // Login: the customer is logged in by core first; until the code is verified only the OTP calls and logout pass.
        $pending = $this->session->data['kwtsms_otp_login_pending'] ?? '';
        if ($pending !== '') {
            if (!$this->config->get('module_kwtsms_otp_login_enabled') || !$this->customer->isLogged()) {
                $this->clearLoginPending();
            } elseif (!in_array($main, ['extension/kwtsms/module/kwtsms_otp.verify', 'extension/kwtsms/module/kwtsms_otp.loginSendOtp', 'account/logout'], true)) {
                $this->clearLoginPending();
                $route = 'account/logout';
                return;
            }
        }

        if ($main === 'extension/opencart/payment/cod.confirm' && $this->config->get('module_kwtsms_cod_otp_enabled')) {
            $phone = (string)($this->session->data['customer']['telephone'] ?? '');
            if (!$this->otpVerifiedFor($phone)) {
                $route = 'extension/kwtsms/module/kwtsms_otp.blocked';
            }
        } elseif ($main === 'account/register.register' && $this->config->get('module_kwtsms_otp_register_enabled')) {
            $phone = trim((string)($this->request->post['telephone'] ?? ''));
            if (!$this->otpVerifiedFor($phone)) {
                $route = 'extension/kwtsms/module/kwtsms_otp.blocked';
            }
        }
    }

    /**
     * 2026-12-03 16:41 +03 #1956: after a successful core login, hold the session until the OTP for the customer's phone is
     * verified (guard()). Event kwtsms_otp_login_hold, trigger catalog/controller/account/login.login/after.
     */
    public function loginHold(string &$route, array &$args, mixed &$output): void {
        if (!$this->config->get('module_kwtsms_status') || !$this->config->get('module_kwtsms_username') || !$this->config->get('module_kwtsms_otp_login_enabled')) {
            return;
        }
        if (!$this->customer->isLogged()) {
            return;
        }
        $this->load->model('extension/kwtsms/module/kwtsms');
        $customer = $this->model_extension_kwtsms_module_kwtsms->getCustomerData($this->customer->getId());
        $normalized = $this->normalizedPhone((string)($customer['telephone'] ?? ''));
        if ($normalized !== '') {
            $this->session->data['kwtsms_otp_login_pending'] = $normalized;
        }
    }

    /** 2026-12-03 16:41 +03 #1956: answer for a COD confirm or a registration that guard() refused. */
    public function blocked(): void {
        $this->load->language('extension/kwtsms/module/kwtsms');
        $this->outputJson(['error' => ['warning' => $this->language->get('text_otp_required')]]);
    }

    /** 2026-12-03 16:41 +03 #1956: true when no OTP applies to this phone (empty or not a valid number) or it was verified. */
    private function otpVerifiedFor(string $phone): bool {
        if (trim($phone) === '') {
            return true; // the modal also skips: no number to send a code to
        }
        // 2026-12-05 00:26 +03 #1956: a phone that is given but fails validation is NOT verified (was: passed). Night Docker run found
        // a number the empty coverage cache turned invalid went through COD and registration without a code.
        $normalized = $this->normalizedPhone($phone);
        if ($normalized === '') {
            return false;
        }
        return ($this->session->data['kwtsms_otp_verified'] ?? '') === $normalized;
    }

    /** 2026-12-03 16:41 +03 #1956: normalized phone, or '' when empty or invalid (same library calls as send()). */
    private function normalizedPhone(string $phone): string {
        if (trim($phone) === '') {
            return '';
        }
        require_once(DIR_EXTENSION . 'kwtsms/vendor/autoload.php');
        $library = new \Opencart\System\Library\Extension\Kwtsms\Kwtsms($this->registry);
        $normalized = (string)$library->normalize($phone);
        return $library->verify($normalized) ? $normalized : '';
    }

    /** 2026-12-03 16:41 +03 #1956 */
    private function clearLoginPending(): void {
        unset($this->session->data['kwtsms_otp_login_pending']);
    }

    private function outputJson(array $json): void {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
}
