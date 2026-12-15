<?php /** Shown when the code is live but the database update hasn't been run yet. */
$title = 'Office Cab'; require __DIR__ . '/_top.php'; ?>
  <div class="cab-card cab-empty">
    <span class="material-symbols-outlined">build</span>
    <h2>One step left to switch this on</h2>
    <p>The database update for the cab driver app hasn't been run on the server yet. Run <code>php hostinger_migrate.php</code>, then refresh this page.</p>
  </div>
</main>
</body>
</html>
