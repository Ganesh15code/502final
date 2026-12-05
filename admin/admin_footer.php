<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();
require_admin();
?>
    </main>
    <footer class="site-footer">
        <div class="site-footer__inner">
            <p>&copy; <?= e((string) date('Y')) ?> Everest Crate Admin</p>
            <p>Restricted administration area.</p>
        </div>
    </footer>
</body>
</html>
