<?php
require __DIR__ . '/../../includes/core/icons.php';
require __DIR__ . '/../../includes/core/auth.php';
require __DIR__ . '/../../includes/core/db.php';
require_admin($pdo);

$doctor = current_doctor($pdo);

$doctors = $pdo->query('SELECT id, full_name, email, role FROM doctors ORDER BY created_at')->fetchAll(PDO::FETCH_ASSOC);
$adminCount = count(array_filter($doctors, fn($d) => $d['role'] === 'admin'));

$page_title = 'Doctors & Access — HIMS Voice AI';
$shell_subtitle = 'Doctors & access · admin';
require __DIR__ . '/../../includes/layout/app-shell-head.php';
?>

<div class="max-w-4xl mx-auto">

  <!-- Doctors & access -->
  <div class="card p-4">
    <h2 class="font-semibold text-sm mb-1">Doctors &amp; access</h2>
    <p class="text-[11px] text-[var(--text-muted)] mb-3">Admins can change who has admin access — everyone else is a regular doctor.</p>
    <div class="overflow-x-auto">
      <table class="w-full text-[12.5px]">
        <thead>
          <tr class="text-left text-[10px] uppercase tracking-wide text-[var(--text-muted)] border-b border-[var(--border)]">
            <th class="py-1.5 pr-2">Name</th>
            <th class="py-1.5 pr-2">Email</th>
            <th class="py-1.5 pr-2">Role</th>
            <th class="py-1.5 pr-2"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($doctors as $d): ?>
            <tr class="border-b border-[var(--border)] last:border-0">
              <td class="py-1.5 pr-2"><?= htmlspecialchars($d['full_name']) ?><?= (int) $d['id'] === (int) $doctor['id'] ? ' <span class="text-[var(--text-muted)]">(you)</span>' : '' ?></td>
              <td class="py-1.5 pr-2 text-[var(--text-muted)]"><?= htmlspecialchars($d['email']) ?></td>
              <td class="py-1.5 pr-2"><span class="state-badge <?= $d['role'] === 'admin' ? 'state-completed' : 'state-ready' ?>"><?= htmlspecialchars($d['role']) ?></span></td>
              <td class="py-1.5 pr-2 text-right">
                <?php if ($d['role'] === 'admin' && $adminCount <= 1): ?>
                  <span class="text-[var(--text-muted)] text-[11px]" title="At least one admin must remain">only admin</span>
                <?php else: ?>
                  <button type="button" class="text-[var(--primary)] cursor-pointer text-[12px]" data-toggle-role="<?= (int) $d['id'] ?>" data-new-role="<?= $d['role'] === 'admin' ? 'doctor' : 'admin' ?>">
                    <?= $d['role'] === 'admin' ? 'Remove admin' : 'Make admin' ?>
                  </button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
  window.__adminCsrf = <?= json_encode(csrf_token()) ?>;
</script>

<?php
$extra_scripts = ['/assets/js/doctors-admin.js'];
require __DIR__ . '/../../includes/layout/app-shell-foot.php';
?>
