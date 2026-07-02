<?php

class LoginController {

    public static function process(): array {
        global $session;

        $errors = [];
        $username = '';

        if ($session->is_logged_in()) {
            redirect_by_role($session->role);
        }

        if (is_post_request()) {
            if (!csrf_verify()) {
                $errors[] = 'Invalid CSRF token.';
            }

            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';

            if ($username === '') {
                $errors[] = 'กรุณากรอกชื่อผู้ใช้';
            }

            if ($password === '') {
                $errors[] = 'กรุณากรอกรหัสผ่าน';
            }

            if (empty($errors)) {
                $user = User::find_by_username($username);

                if ($user && (int)$user->is_active === 1 && $user->verify_password($password)) {
                    $session->login($user);
                    Audit::log('LOGIN', 'users', $user->id, 'User logged in');
                    redirect_by_role($user->role);
                }
            }
        }

        return [
            'errors' => $errors,
            'username' => $username,
        ];
    }
}
