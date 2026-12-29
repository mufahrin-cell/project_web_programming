<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_role('staff');

$allowedTypes = ['summary', 'memberships', 'payments', 'fitness'];
$reportType = in_array($_GET['type'] ?? '', $allowedTypes, true) ? $_GET['type'] : 'summary';

$rawFrom = trim($_GET['from'] ?? date('Y-m-01'));
$rawTo = trim($_GET['to'] ?? date('Y-m-d'));
$from = is_valid_date($rawFrom) ? $rawFrom : date('Y-m-01');
$to = is_valid_date($rawTo) ? $rawTo : date('Y-m-d');
if ($from > $to) {
    $tmp = $from;
    $from = $to;
    $to = $tmp;
}

$statusFilter = trim($_GET['status'] ?? '');
$memberId = isset($_GET['member_id']) && ctype_digit((string) $_GET['member_id']) ? (int) $_GET['member_id'] : 0;
$allMembers = $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'member' ORDER BY full_name ASC")->fetchAll();

// Gather report data based on selected report type
$reportTitle = 'ActiveFit Summary Report';
$headers = [];
$tableRows = [];
$metaStats = [];

if ($reportType === 'summary') {
    $reportTitle = 'ActiveFit Gym Summary Report';
    $totalMembers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'member'")->fetchColumn();
    $activeMem = (int) $pdo->query("SELECT COUNT(*) FROM membership WHERE membership_status = 'active'")->fetchColumn();
    $expiredMem = (int) $pdo->query("SELECT COUNT(*) FROM membership WHERE membership_status = 'expired'")->fetchColumn();
    $pendingMem = (int) $pdo->query("SELECT COUNT(*) FROM membership WHERE membership_status = 'pending'")->fetchColumn();
    $cancelledMem = (int) $pdo->query("SELECT COUNT(*) FROM membership WHERE membership_status = 'cancelled'")->fetchColumn();
    $pendingReq = (int) $pdo->query("SELECT COUNT(*) FROM request WHERE request_status = 'pending'")->fetchColumn();

    $payStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN verification_status = 'verified' THEN amount ELSE 0 END), 0) AS verified_total,
                COALESCE(SUM(CASE WHEN verification_status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_count,
                COALESCE(SUM(CASE WHEN verification_status = 'rejected' THEN 1 ELSE 0 END), 0) AS rejected_count
         FROM payment
         WHERE payment_date BETWEEN ? AND ?"
    );
    $payStmt->execute([$from, $to]);
    $paySummary = $payStmt->fetch();

    $woStmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_sessions,
                COALESCE(SUM(completion_status = 'completed'), 0) AS completed_sessions
         FROM workout
         WHERE workout_date BETWEEN ? AND ?"
    );
    $woStmt->execute([$from, $to]);
    $woSummary = $woStmt->fetch();
    $woTotal = (int) $woSummary['total_sessions'];
    $woCompleted = (int) $woSummary['completed_sessions'];
    $woRate = calculate_completion_rate($woCompleted, $woTotal);

    $metaStats = [
        'Total Members' => (string) $totalMembers,
        'Active Memberships' => (string) $activeMem,
        'Verified Revenue (Period)' => format_rm($paySummary['verified_total']),
        'Workout Completion (Period)' => number_format($woRate, 1) . '% (' . $woCompleted . ' / ' . $woTotal . ')',
    ];

    $headers = ['Metric', 'Value'];
    $tableRows = [
        ['Total Registered Members', (string) $totalMembers],
        ['Active Memberships', (string) $activeMem],
        ['Pending Membership Applications', (string) $pendingMem],
        ['Expired Memberships', (string) $expiredMem],
        ['Cancelled Memberships', (string) $cancelledMem],
        ['Pending Requests (Renewal / Cancellation)', (string) $pendingReq],
        ['Verified Payments Total (' . format_date($from) . ' - ' . format_date($to) . ')', format_rm($paySummary['verified_total'])],
        ['Pending Payments Count (Period)', (string) (int) $paySummary['pending_count']],
        ['Rejected Payments Count (Period)', (string) (int) $paySummary['rejected_count']],
        ['Workouts Recorded (Period)', (string) $woTotal],
        ['Workouts Completed (Period)', (string) $woCompleted],
        ['Workout Completion Rate (BR-09)', number_format($woRate, 1) . '% (' . $woCompleted . ' / ' . $woTotal . ')'],
    ];
} elseif ($reportType === 'memberships') {
    $reportTitle = 'ActiveFit Membership Report';
    $where = ['1 = 1'];
    $params = [];

    if (in_array($statusFilter, ['pending', 'active', 'expired', 'cancelled', 'rejected'], true)) {
        $where[] = 'm.membership_status = ?';
        $params[] = $statusFilter;
    }
    $where[] = '(m.expiry_date IS NULL OR m.expiry_date BETWEEN ? AND ?)';
    $params[] = $from;
    $params[] = $to;

    $stmt = $pdo->prepare(
        'SELECT m.membership_id, u.full_name, p.plan_name, p.price, m.start_date, m.expiry_date, m.membership_status
         FROM membership m
         JOIN users u ON u.user_id = m.user_id
         JOIN plans p ON p.plan_id = m.plan_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY m.membership_id DESC'
    );
    $stmt->execute($params);
    $data = $stmt->fetchAll();

    $headers = ['ID', 'Member', 'Plan', 'Price', 'Start Date', 'Expiry Date', 'Status'];
    foreach ($data as $d) {
        $tableRows[] = [
            '#' . (int) $d['membership_id'],
            $d['full_name'],
            $d['plan_name'],
            format_rm($d['price']),
            format_date($d['start_date']),
            format_date($d['expiry_date']),
            ucfirst($d['membership_status']),
        ];
    }
    $metaStats = [
        'Records Included' => (string) count($tableRows),
        'Status Filter' => $statusFilter !== '' ? ucfirst($statusFilter) : 'All',
        'Date Window' => format_date($from) . ' - ' . format_date($to),
    ];
} elseif ($reportType === 'payments') {
    $reportTitle = 'ActiveFit Payment Report';
    $where = ['py.payment_date BETWEEN ? AND ?'];
    $params = [$from, $to];

    if (in_array($statusFilter, ['pending', 'verified', 'rejected'], true)) {
        $where[] = 'py.verification_status = ?';
        $params[] = $statusFilter;
    }

    $stmt = $pdo->prepare(
        'SELECT py.payment_id, u.full_name, p.plan_name, py.amount, py.payment_date, py.payment_method, py.verification_status
         FROM payment py
         JOIN membership m ON m.membership_id = py.membership_id
         JOIN users u ON u.user_id = m.user_id
         JOIN plans p ON p.plan_id = m.plan_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY py.payment_date DESC, py.payment_id DESC'
    );
    $stmt->execute($params);
    $data = $stmt->fetchAll();

    $totalShown = 0.0;
    $totalVerified = 0.0;
    $headers = ['ID', 'Member', 'Plan', 'Amount', 'Date', 'Method', 'Status'];
    foreach ($data as $d) {
        $amt = (float) $d['amount'];
        $totalShown += $amt;
        if ($d['verification_status'] === 'verified') {
            $totalVerified += $amt;
        }
        $tableRows[] = [
            '#' . (int) $d['payment_id'],
            $d['full_name'],
            $d['plan_name'],
            format_rm($amt),
            format_date($d['payment_date']),
            $d['payment_method'],
            ucfirst($d['verification_status']),
        ];
    }
    $metaStats = [
        'Payments Listed' => (string) count($tableRows),
        'Total Listed Amount' => format_rm($totalShown),
        'Verified Total' => format_rm($totalVerified),
    ];
} else {
    $reportTitle = 'ActiveFit Fitness Activity Report';
    $where = ['w.workout_date BETWEEN ? AND ?'];
    $params = [$from, $to];

    if ($memberId > 0) {
        $where[] = 'w.user_id = ?';
        $params[] = $memberId;
    }

    $stmt = $pdo->prepare(
        'SELECT w.workout_id, w.workout_date, u.full_name, w.workout_type, w.duration, w.completion_status
         FROM workout w
         JOIN users u ON u.user_id = w.user_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY w.workout_date DESC, w.workout_id DESC'
    );
    $stmt->execute($params);
    $data = $stmt->fetchAll();

    $completed = 0;
    $headers = ['ID', 'Date', 'Member', 'Type', 'Duration', 'Status'];
    foreach ($data as $d) {
        if ($d['completion_status'] === 'completed') {
            $completed++;
        }
        $tableRows[] = [
            '#' . (int) $d['workout_id'],
            format_date($d['workout_date']),
            $d['full_name'],
            $d['workout_type'],
            (int) $d['duration'] . ' min',
            ucfirst($d['completion_status']),
        ];
    }
    $totalWo = count($tableRows);
    $rate = calculate_completion_rate($completed, $totalWo);

    $metaStats = [
        'Sessions Recorded' => (string) $totalWo,
        'Sessions Completed' => (string) $completed,
        'Completion Rate (BR-09)' => number_format($rate, 1) . '% (' . $completed . ' / ' . $totalWo . ')',
    ];
}

// Handle PDF download request via Dompdf or FPDF (SDD Section 2.2)
if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    $composerAutoload = __DIR__ . '/../vendor/autoload.php';
    if (is_file($composerAutoload)) {
        require_once $composerAutoload;
    }

    $filename = 'activefit_' . $reportType . '_' . date('Ymd_His') . '.pdf';

    if (class_exists('\\Dompdf\\Dompdf')) {
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #172033; }
            h1 { color: #14213D; margin: 0 0 4px 0; font-size: 18px; }
            .sub { color: #4E5D73; margin-bottom: 14px; font-size: 10px; }
            .stats { margin-bottom: 12px; }
            .stats span { display: inline-block; margin-right: 16px; font-weight: bold; }
            table { width: 100%; border-collapse: collapse; margin-top: 8px; }
            th { background: #14213D; color: #FFFFFF; padding: 6px; text-align: left; font-size: 10px; }
            td { border-bottom: 1px solid #D9E0E8; padding: 6px; font-size: 10px; }
        </style></head><body>';
        $html .= '<h1>' . e($reportTitle) . '</h1>';
        $html .= '<div class="sub">Period: ' . e(format_date($from)) . ' to ' . e(format_date($to)) . ' &bull; Generated: ' . e(date('d M Y, H:i')) . ' by ' . e($_SESSION['full_name'] ?? 'Staff') . '</div>';
        $html .= '<div class="stats">';
        foreach ($metaStats as $label => $val) {
            $html .= '<span>' . e($label) . ': ' . e($val) . '</span>';
        }
        $html .= '</div><table><thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th>' . e($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        if (empty($tableRows)) {
            $html .= '<tr><td colspan="' . count($headers) . '">No records found for this filter.</td></tr>';
        } else {
            foreach ($tableRows as $row) {
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $html .= '<td>' . e($cell) . '</td>';
                }
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table></body></html>';

        if (ob_get_length()) {
            ob_end_clean();
        }
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', $reportType === 'summary' ? 'portrait' : 'landscape');
        $dompdf->render();
        $dompdf->stream($filename, ['Attachment' => true]);
        exit;
    }

    // Fallback: FPDF manual drop-in
    $fpdfPaths = [
        __DIR__ . '/../lib/fpdf/fpdf.php',
        __DIR__ . '/../vendor/setasign/fpdf/fpdf.php',
    ];
    foreach ($fpdfPaths as $fp) {
        if (is_file($fp)) {
            require_once $fp;
            break;
        }
    }

    if (class_exists('FPDF')) {
        $toLatin = function ($text) {
            $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string) $text);
            return $converted !== false ? $converted : (string) $text;
        };

        $pdf = new \FPDF($reportType === 'summary' ? 'P' : 'L', 'mm', 'A4');
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 15);
        $pdf->Cell(0, 9, $toLatin($reportTitle), 0, 1);

        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(0, 6, $toLatin('Period: ' . format_date($from) . ' to ' . format_date($to) . ' | Generated: ' . date('d M Y H:i')), 0, 1);
        foreach ($metaStats as $label => $val) {
            $pdf->Cell(0, 5, $toLatin($label . ': ' . $val), 0, 1);
        }
        $pdf->Ln(4);

        $usableWidth = $reportType === 'summary' ? 190 : 277;
        $colCount = max(1, count($headers));
        $colWidth = $usableWidth / $colCount;

        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(20, 33, 61);
        $pdf->SetTextColor(255, 255, 255);
        foreach ($headers as $h) {
            $pdf->Cell($colWidth, 7, $toLatin($h), 1, 0, 'L', true);
        }
        $pdf->Ln();

        $pdf->SetFont('Arial', '', 8);
        $pdf->SetTextColor(23, 32, 51);
        if (empty($tableRows)) {
            $pdf->Cell($usableWidth, 7, 'No records found for this filter.', 1, 1, 'C');
        } else {
            foreach ($tableRows as $row) {
                foreach ($row as $cell) {
                    $pdf->Cell($colWidth, 6, $toLatin(substr((string) $cell, 0, 42)), 1, 0, 'L');
                }
                $pdf->Ln();
            }
        }

        if (ob_get_length()) {
            ob_end_clean();
        }
        $pdf->Output('D', $filename);
        exit;
    }

    // Neither PDF library installed yet
    set_flash(
        'error',
        'No PDF library detected yet. Install Dompdf ("composer require dompdf/dompdf") or place fpdf.php at lib/fpdf/fpdf.php — or use Print / Save as PDF below.'
    );
    $query = http_build_query([
        'type' => $reportType,
        'from' => $from,
        'to' => $to,
        'status' => $statusFilter,
        'member_id' => $memberId,
    ]);
    redirect('staff/report_pdf.php?' . $query);
}

$exportQuery = http_build_query([
    'type' => $reportType,
    'from' => $from,
    'to' => $to,
    'status' => $statusFilter,
    'member_id' => $memberId,
    'export' => 'pdf',
]);

$pageTitle = 'Reports & PDF Export';
$pageSubtitle = 'Generate membership, payment, fitness, and summary reports as PDF (FR-18).';
$activeNav = 'reports';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="panel">
  <form method="get" action="<?= e(url('staff/report_pdf.php')) ?>" data-date-range>
    <div class="filter-bar">
      <div class="field">
        <label for="type">Report Type</label>
        <select id="type" name="type">
          <option value="summary" <?= $reportType === 'summary' ? 'selected' : '' ?>>Gym Summary</option>
          <option value="memberships" <?= $reportType === 'memberships' ? 'selected' : '' ?>>Memberships</option>
          <option value="payments" <?= $reportType === 'payments' ? 'selected' : '' ?>>Payments</option>
          <option value="fitness" <?= $reportType === 'fitness' ? 'selected' : '' ?>>Fitness Activity</option>
        </select>
      </div>

      <div class="field">
        <label for="from">From Date</label>
        <input type="date" id="from" name="from" value="<?= e($from) ?>" required />
      </div>

      <div class="field">
        <label for="to">To Date</label>
        <input type="date" id="to" name="to" value="<?= e($to) ?>" required />
      </div>

      <?php if ($reportType === 'memberships'): ?>
        <div class="field">
          <label for="status">Status (optional)</label>
          <select id="status" name="status">
            <option value="">All statuses</option>
            <?php foreach (['pending', 'active', 'expired', 'cancelled', 'rejected'] as $st): ?>
              <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php elseif ($reportType === 'payments'): ?>
        <div class="field">
          <label for="status">Status (optional)</label>
          <select id="status" name="status">
            <option value="">All statuses</option>
            <?php foreach (['pending', 'verified', 'rejected'] as $st): ?>
              <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php elseif ($reportType === 'fitness'): ?>
        <div class="field">
          <label for="member_id">Member (optional)</label>
          <select id="member_id" name="member_id">
            <option value="0">All members</option>
            <?php foreach ($allMembers as $mb): ?>
              <option value="<?= (int) $mb['user_id'] ?>" <?= $memberId === (int) $mb['user_id'] ? 'selected' : '' ?>><?= e($mb['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="field" style="justify-content: flex-end;">
        <button type="submit" class="btn btn-primary">Generate Preview</button>
      </div>
    </div>
  </form>
</section>

<?php if (!empty($metaStats)): ?>
  <section class="stats-grid">
    <?php foreach ($metaStats as $label => $val): ?>
      <article class="stat-card">
        <p><?= e($label) ?></p>
        <h3><?= e($val) ?></h3>
        <small><?= e(format_date($from)) ?> - <?= e(format_date($to)) ?></small>
      </article>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<section class="panel">
  <div class="panel-header">
    <div>
      <h2><?= e($reportTitle) ?></h2>
      <p>Period: <?= e(format_date($from)) ?> to <?= e(format_date($to)) ?> &bull; <?= count($tableRows) ?> row<?= count($tableRows) === 1 ? '' : 's' ?></p>
    </div>
    <div class="actions-row">
      <a class="btn btn-primary btn-sm" href="<?= e(url('staff/report_pdf.php?' . $exportQuery)) ?>">Export PDF</a>
      <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Print / Save as PDF</button>
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <?php foreach ($headers as $h): ?>
            <th><?= e($h) ?></th>
          <?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($tableRows)): ?>
          <tr><td colspan="<?= count($headers) ?>" class="empty-cell">No records found for this report filter.</td></tr>
        <?php else: ?>
          <?php foreach ($tableRows as $row): ?>
            <tr>
              <?php foreach ($row as $cell): ?>
                <td><?= e($cell) ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
