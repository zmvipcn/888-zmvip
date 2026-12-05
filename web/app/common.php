<?php

use think\facade\Session;

if (!function_exists('isLoggedIn')) {
    function isLoggedIn() {
        return Session::has('user_id') && !empty(Session::get('user_id'));
    }
}

if (!function_exists('getCurrentUserId')) {
    function getCurrentUserId() {
        return Session::get('user_id', 0);
    }
}

if (!function_exists('getCurrentUser')) {
    function getCurrentUser() {
        if (!isLoggedIn()) {
            return null;
        }
        return \app\model\Users::find(getCurrentUserId());
    }
}

if (!function_exists('isAdmin')) {
    function isAdmin() {
        return Session::get('role') === 'admin';
    }
}

if (!function_exists('redirect_url')) {
    function redirect_url($url) {
        return redirect($url);
    }
}

if (!function_exists('jsonResponse')) {
    function jsonResponse($data, $code = 200, $message = 'success') {
        return json([
            'code' => $code,
            'message' => $message,
            'data' => $data
        ])->code($code);
    }
}

if (!function_exists('validatePassword')) {
    function validatePassword($password) {
        if (strlen($password) < 8 || strlen($password) > 16) {
            return false;
        }
        if (!preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('validateSecondPassword')) {
    function validateSecondPassword($password) {
        if (strlen($password) !== 6) {
            return false;
        }
        return ctype_digit($password);
    }
}

if (!function_exists('hashPassword')) {
    function hashPassword($password) {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}

if (!function_exists('verifyPassword')) {
    function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
}

if (!function_exists('logOperation')) {
    function logOperation($action, $module = '', $details = '') {
        try {
            $data = [
                'user_id' => getCurrentUserId(),
                'action' => $action,
                'module' => $module,
                'details' => $details,
                'ip_address' => request()->ip(),
                'user_agent' => request()->header('user-agent'),
                'created_at' => date('Y-m-d H:i:s')
            ];
            \app\model\OperationLogs::create($data);
        } catch (\Exception $e) {
            
        }
    }
}

if (!function_exists('formatMoney')) {
    function formatMoney($amount, $decimals = 2) {
        return number_format($amount, $decimals, '.', ',');
    }
}

if (!function_exists('formatPercent')) {
    function formatPercent($value, $decimals = 2) {
        return number_format($value, $decimals) . '%';
    }
}

if (!function_exists('formatVolume')) {
    function formatVolume($volume) {
        if ($volume >= 100000000) {
            return number_format($volume / 100000000, 2) . '亿';
        } elseif ($volume >= 10000) {
            return number_format($volume / 10000, 2) . '万';
        }
        return number_format($volume);
    }
}

if (!function_exists('formatFileSize')) {
    function formatFileSize($bytes) {
        if ($bytes === 0 || $bytes === null) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = floor(log($bytes) / log(1024));
        return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
    }
}

if (!function_exists('formatDate')) {
    function formatDate($date, $format = 'Y-m-d') {
        if (empty($date)) {
            return '';
        }
        return date($format, strtotime($date));
    }
}

if (!function_exists('formatDateTime')) {
    function formatDateTime($datetime, $format = 'Y-m-d H:i:s') {
        if (empty($datetime)) {
            return '';
        }
        return date($format, strtotime($datetime));
    }
}

if (!function_exists('getChangeClass')) {
    function getChangeClass($value) {
        if ($value > 0) {
            return 'text-danger';
        } elseif ($value < 0) {
            return 'text-success';
        }
        return '';
    }
}

if (!function_exists('isTradingTime')) {
    function isTradingTime() {
        $now = new DateTime();
        $dayOfWeek = $now->format('N');
        
        if ($dayOfWeek >= 6) {
            return false;
        }
        
        $currentTime = $now->format('H:i');
        
        if (($currentTime >= '09:30' && $currentTime <= '11:30') ||
            ($currentTime >= '13:00' && $currentTime <= '15:00')) {
            return true;
        }
        
        return false;
    }
}

if (!function_exists('isTradingDay')) {
    function isTradingDay() {
        $now = new DateTime();
        $dayOfWeek = $now->format('N');
        return $dayOfWeek < 6;
    }
}

if (!function_exists('sanitizeInput')) {
    function sanitizeInput($input) {
        if (is_array($input)) {
            return array_map('sanitizeInput', $input);
        }
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('generateCSRFToken')) {
    function generateCSRFToken() {
        if (!Session::has('csrf_token')) {
            Session::set('csrf_token', bin2hex(random_bytes(32)));
        }
        return Session::get('csrf_token');
    }
}

if (!function_exists('validateCSRFToken')) {
    function validateCSRFToken($token) {
        return Session::has('csrf_token') && hash_equals(Session::get('csrf_token'), $token);
    }
}

if (!function_exists('getFileUrl')) {
    function getFileUrl($fileId) {
        return '/file/show/' . $fileId;
    }
}

if (!function_exists('getAvatarUrl')) {
    function getAvatarUrl($userId) {
        return '/file/avatar/' . $userId;
    }
}

if (!function_exists('paginate')) {
    function paginate($total, $pageSize = 20, $currentPage = 1) {
        $totalPages = ceil($total / $pageSize);
        $currentPage = max(1, min($currentPage, $totalPages));
        $offset = ($currentPage - 1) * $pageSize;
        
        return [
            'total' => $total,
            'page_size' => $pageSize,
            'current_page' => $currentPage,
            'total_pages' => $totalPages,
            'offset' => $offset,
            'has_prev' => $currentPage > 1,
            'has_next' => $currentPage < $totalPages
        ];
    }
}

if (!function_exists('getStockPrefix')) {
    function getStockPrefix($stockCode) {
        $code = strtoupper($stockCode);
        if (strpos($code, 'SH') === 0 || strpos($code, 'SZ') === 0) {
            return strtolower(substr($code, 0, 2));
        }
        
        if (preg_match('/^(6|5)/', $code)) {
            return 'sh';
        } elseif (preg_match('/^(0|3)/', $code)) {
            return 'sz';
        }
        
        return 'sh';
    }
}

if (!function_exists('normalizeStockCode')) {
    function normalizeStockCode($code) {
        $code = strtoupper(trim($code));
        if (strpos($code, 'SH') === 0 || strpos($code, 'SZ') === 0) {
            return $code;
        }
        $prefix = getStockPrefix($code);
        return $prefix . $code;
    }
}

if (!function_exists('SITE_NAME')) {
    define('SITE_NAME', '炒股记录管理系统');
    define('SITE_URL', 'http://888.zmvip.cn');
    define('PASSWORD_MIN_LENGTH', 8);
    define('PASSWORD_MAX_LENGTH', 16);
    define('SECOND_PASSWORD_LENGTH', 6);
    define('STOCK_REFRESH_INTERVAL', 30);
    define('DEFAULT_COMMISSION', 5.00);
    define('STAMP_DUTY_RATE', 0.001);
    define('TRANSFER_FEE_RATE', 0.00002);
}
