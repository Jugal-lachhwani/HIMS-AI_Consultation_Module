<?php
require __DIR__ . '/../../includes/core/icons.php';
require __DIR__ . '/../../includes/core/auth.php';
require_login();
require __DIR__ . '/../../includes/core/db.php';

$doctor = current_doctor($pdo);

$patientId = (int) ($_GET['patient_id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM patients WHERE id = ? AND created_by_doctor_id = ?');
$stmt->execute([$patientId, doctor_id()]);
$patient = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$patient) {
    header('Location: /patients/select.php');
    exit;
}

$visitsStmt = $pdo->prepare('
    SELECT v.id, v.visit_no, v.visit_datetime, d.full_name AS doctor_name, c.status AS consult_status
    FROM visits v
    JOIN doctors d ON d.id = v.doctor_id
    LEFT JOIN consultations c ON c.visit_id = v.id
    WHERE v.patient_id = ? AND v.doctor_id = ?
    ORDER BY v.visit_datetime DESC
');
$visitsStmt->execute([$patientId, doctor_id()]);
$visits = $visitsStmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Patient Timeline — ' . $patient['name'] . ' — HIMS Voice AI';
$shell_subtitle = 'Patient Timeline';
require __DIR__ . '/../../includes/layout/app-shell-head.php';
?>

<div class="max-w-none mx-auto space-y-4">

  <div class="card p-4 flex items-center justify-between gap-4 flex-wrap">
    <div class="flex items-center gap-3">
      <span class="w-10 h-10 rounded-full bg-[var(--surface-2)] text-[var(--primary)] flex items-center justify-center">
        <?= icon('user', 'w-5 h-5') ?>
      </span>
      <div class="leading-tight">
        <p class="font-semibold text-sm"><?= htmlspecialchars($patient['name']) ?></p>
        <p class="text-[11px] text-[var(--text-muted)]"><?= (int) $patient['age'] ?> yrs · <?= htmlspecialchars($patient['gender']) ?> · <?= htmlspecialchars($patient['uhid']) ?></p>
      </div>
    </div>
    <a href="/patients/select.php?q=<?= urlencode($patient['uhid']) ?>" class="action-btn action-btn-primary">
      <?= icon('mic', 'w-4.5 h-4.5') ?> <span>Start a consultation</span>
    </a>
  </div>

  <div class="space-y-3">
    <h2 class="font-semibold text-sm px-1">Visit history</h2>
    <?php if (!$visits): ?>
      <div class="card p-4"><p class="text-[13px] text-[var(--text-muted)]">No visits yet.</p></div>
    <?php endif; ?>
    <?php foreach ($visits as $v): ?>
      <div class="card p-4">
        <div class="flex items-center justify-between gap-2 mb-1">
          <p class="text-sm font-medium">OPD visit · Dr. <?= htmlspecialchars($v['doctor_name']) ?></p>
          <span class="text-[11px] text-[var(--text-muted)]"><?= htmlspecialchars($v['visit_datetime']) ?></span>
        </div>
        <p class="text-[12px] text-[var(--text-muted)] mb-2"><?= htmlspecialchars($v['visit_no']) ?> · <?= htmlspecialchars($v['consult_status'] ?? 'no consultation saved') ?></p>
        <a href="/consultation/print.php?visit_id=<?= (int) $v['id'] ?>" target="_blank" class="btn-secondary px-3 py-1.5 text-[11px]">View</a>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<?php require __DIR__ . '/../../includes/layout/app-shell-foot.php'; ?>
