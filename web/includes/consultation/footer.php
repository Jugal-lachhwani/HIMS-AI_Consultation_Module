  </div>
</main>

<?php require __DIR__ . '/bottom-bar.php'; ?>

<script src="/assets/js/clinical-format.js"></script>
<script src="/assets/js/ws-stream-client.js"></script>
<script src="/assets/js/app.js"></script>
<?php if (($consultation_mode ?? '') === 'room'): ?>
<script src="/assets/js/meet-peer.js"></script>
<script src="/assets/js/meet-doctor.js"></script>
<?php endif; ?>
</body>
</html>
