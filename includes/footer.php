<?php
// AI sample-data feature: expose the endpoint + a CSRF token to
// assets/ai-sample-data.js, which adds a "Fill sample data with AI"
// button to data-entry forms. $appBase is set by includes/header.php
// and already accounts for pages inside phase2/.
if (empty($_SESSION['fc_sample_csrf'])) {
    $_SESSION['fc_sample_csrf'] = bin2hex(random_bytes(32));
}
$fcSampleBase = $appBase ?? '';
if (!isset($appBase)) {
    $fcSampleBase = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
    if (basename($fcSampleBase) === 'phase2') {
        $fcSampleBase = rtrim(dirname($fcSampleBase), '/');
    }
    if ($fcSampleBase === '/' || $fcSampleBase === '.') {
        $fcSampleBase = '';
    }
}
?>
</section><footer class="footer">FinControl Enterprise · Demo environment · Use fictional data only</footer></main>
<script>
window.FC_SAMPLE_DATA = <?= json_encode([
    // Clean URL (no .php), like the Ask FinCon endpoints: the project's
    // .htaccess 301-redirects .php URLs, which would break a POST fetch.
    'endpoint' => $fcSampleBase . '/ai_sample_data',
    'csrf'     => $_SESSION['fc_sample_csrf'],
], JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="<?= h($fcSampleBase) ?>/assets/ai-sample-data.js" defer></script>
</body></html>
