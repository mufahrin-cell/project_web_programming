<?php
function e($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function app_base_url()
{
    static $baseUrl = null;
    if ($baseUrl !== null) {
        return $baseUrl;
    }

    $projectRoot = realpath(__DIR__ . '/..');
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;

    if ($projectRoot && $docRoot) {
        $projectRoot = str_replace('\\', '/', $projectRoot);
        $docRoot = rtrim(str_replace('\\', '/', $docRoot), '/');

        if ($docRoot !== '' && stripos($projectRoot, $docRoot) === 0) {
            $baseUrl = rtrim(substr($projectRoot, strlen($docRoot)), '/');
            return $baseUrl;
        }
    }

    $baseUrl = '';
    return $baseUrl;
}

function url($path = '')
{
    $clean = ltrim($path, '/');
    return app_base_url() . ($clean === '' ? '/' : '/' . $clean);
}

function redirect($path)
{
    header('Location: ' . url($path));
    exit;
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '" />';
}

function verify_csrf($token)
{
    if (empty($_SESSION['csrf_token']) || !is_string($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function set_flash($type, $message)
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flash()
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function format_date($date, $format = 'd M Y')
{
    if (empty($date)) {
        return '-';
    }
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : '-';
}

function format_rm($amount)
{
    return 'RM ' . number_format((float) $amount, 2);
}

function is_valid_date($date)
{
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt && $dt->format('Y-m-d') === $date;
}

function is_valid_phone($phone)
{
    if ($phone === '') {
        return true; // users.phone is nullable
    }
    return (bool) preg_match('/^[0-9+\-]+$/', $phone) && strlen($phone) <= 20;
}

// BR-06 / FR-10: expiry_date = start_date + plan duration_months
function calculate_expiry_date($startDate, $durationMonths)
{
    $dt = new DateTime($startDate);
    $months = max(1, (int) $durationMonths);
    $dt->modify('+' . $months . ' months');
    return $dt->format('Y-m-d');
}

// BR-09 / FR-16: completed / all sessions in period * 100
function calculate_completion_rate($completed, $total)
{
    $completed = (int) $completed;
    $total = (int) $total;
    if ($total <= 0) {
        return 0.0;
    }
    return round(($completed / $total) * 100, 1);
}

function user_initials($fullName)
{
    $parts = preg_split('/\s+/', trim((string) $fullName));
    $initials = '';
    foreach ($parts as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
        if (strlen($initials) >= 2) {
            break;
        }
    }
    return $initials !== '' ? $initials : 'AF';
}

// Optional payment evidence storage without altering Table 3.2.4 (payment)
function evidence_dir()
{
    return __DIR__ . '/../uploads/evidence';
}

function save_payment_evidence($file, $paymentId)
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'saved' => false, 'message' => ''];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'saved' => false, 'message' => 'Evidence upload failed.'];
    }
    if ((int) $file['size'] > 5 * 1024 * 1024) {
        return ['ok' => false, 'saved' => false, 'message' => 'Evidence file must be 5 MB or smaller.'];
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($allowedMime[$mime])) {
        return ['ok' => false, 'saved' => false, 'message' => 'Allowed evidence types: JPG, PNG, WEBP, PDF.'];
    }

    $dir = evidence_dir();
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        return ['ok' => false, 'saved' => false, 'message' => 'Could not create evidence upload directory.'];
    }

    // Remove previous file for this payment ID if re-uploaded before verification
    foreach (glob($dir . '/payment_' . (int) $paymentId . '.*') ?: [] as $existing) {
        @unlink($existing);
    }

    $target = $dir . '/payment_' . (int) $paymentId . '.' . $allowedMime[$mime];
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        return ['ok' => false, 'saved' => false, 'message' => 'Failed to save uploaded evidence file.'];
    }

    return ['ok' => true, 'saved' => true, 'message' => ''];
}

function find_payment_evidence($paymentId)
{
    $allowedExts = ['jpg', 'png', 'webp', 'pdf'];
    $dir = evidence_dir();
    foreach ($allowedExts as $ext) {
        $path = $dir . '/payment_' . (int) $paymentId . '.' . $ext;
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

function badge_class($status)
{
    $key = strtolower(trim((string) $status));
    $map = [
        'active' => 'badge-success',
        'verified' => 'badge-success',
        'approved' => 'badge-success',
        'completed' => 'badge-success',
        'pending' => 'badge-warning',
        'planned' => 'badge-warning',
        'rejected' => 'badge-danger',
        'cancelled' => 'badge-danger',
        'missed' => 'badge-danger',
        'expired' => 'badge-neutral',
        'inactive' => 'badge-neutral',
    ];
    return $map[$key] ?? 'badge-neutral';
}
