<?php

declare(strict_types=1);

use App\Core\Response;

$isAuthenticated = is_array($auth ?? null) && (($auth['mfa_verified'] ?? false) === true);
?>
<?php if ($isAuthenticated): ?>
        </main>
    </div>
</div>
<?php else: ?>
</main>
<?php endif; ?>
<script src="/assets/vendor/bootstrap/bootstrap.bundle.min.js" defer></script>
<?php if (!empty($vendorScripts) && is_array($vendorScripts)): ?>
    <?php foreach ($vendorScripts as $vendorScript): ?>
        <script src="<?= Response::e((string) $vendorScript) ?>" defer></script>
    <?php endforeach; ?>
<?php endif; ?>
<script type="module" src="/assets/js/app.js"></script>
<?php if (!empty($pageScripts) && is_array($pageScripts)): ?>
    <?php foreach ($pageScripts as $scriptPath): ?>
        <script type="module" src="<?= Response::e((string) $scriptPath) ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
