<?php
/**
 * Shared page footer: closes the layout and loads the vanilla JS file.
 */
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit('Direct access is not allowed.');
}
?>
        </main>

        <footer class="app-footer">
            <span>&copy; <?= date('Y') ?> Cricket Tournament Management System</span>
            <span>CSE370 Database Systems Lab &middot; PHP PDO &amp; MySQL</span>
        </footer>
    </div>
</div>
<script src="<?= e(url('assets/js/script.js')) ?>"></script>
</body>
</html>
