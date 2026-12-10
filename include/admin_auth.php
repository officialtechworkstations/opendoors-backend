<?php
if (! function_exists('adminSessionRole')) {
    function adminSessionRole(): string
    {
        if (empty($_SESSION['restatename'])) {
            return '';
        }
        $role = $_SESSION['stype'] ?? '';
        return in_array($role, ['Admin', 'Staff'], true) ? $role : '';
    }
}

if (! function_exists('requireAdminSessionJson')) {
    function requireAdminSessionJson(bool $adminOnly = false): void
    {
        $role = adminSessionRole();
        if ($role === '' || ($adminOnly && $role !== 'Admin')) {
            http_response_code($role === '' ? 401 : 403);
            header('Content-Type: application/json');
            echo json_encode([
                'ResponseCode' => $role === '' ? '401' : '403',
                'Result' => 'false',
                'title' => $role === '' ? 'Please log in again.' : 'Only admins can do this.',
                'message' => '',
                'action' => $role === '' ? 'index.php' : 'dashboard.php',
            ]);
            exit;
        }
    }
}
