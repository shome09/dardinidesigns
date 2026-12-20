<?php
/** Render the actual order page template with synthetic notes and no services. */
$source = file_get_contents((getenv('DARDINI_ADMIN_TEST_ROOT') ?: dirname(__DIR__)) . '/sale-order.php');
$temporary = tempnam(sys_get_temp_dir(), 'order-notes-');
$cases = [
    ['Stock levels reduced: Test stone (2&rarr;0)', 'Stock levels reduced: Test stone (2→0)'],
    ['Stock (2&#8594;0), refund (0&#x2192;2)', 'Stock (2→0), refund (0→2)'],
    ['Renée &amp; Co &quot;stone&quot; &#039;test&#039;', 'Renée & Co "stone" \'test\''],
    ['<p>Stock <strong>reduced</strong>: 2&rarr;0</p>', 'Stock reduced: 2→0'],
    ['&lt;script&gt;alert(1)&lt;/script&gt; &lt;img src=x onerror=alert(1)&gt;', '<script>alert(1)</script> <img src=x onerror=alert(1)>'],
    ["First line\nSecond line", "First line\nSecond line"],
    ['Already decoded → & literal text', 'Already decoded → & literal text'],
];
try {
    file_put_contents($temporary, '<?php ' . <<<'SETUP'
require_once $argv[1] . '/sale-dashboard-helpers.php';
$_SESSION = ['sale_admin_csrf' => 'fixture'];
$order_id = 123;
$order = ['id' => 123, 'number' => '123', 'status' => 'processing', 'total' => '0.00'];
$message = null;
$load_error = '';
$address_labels = $refunds = $products = $customers = [];
$notes = [['note' => $argv[2], 'customer_note' => false, 'date_created' => '2026-12-16T00:00:00']];
SETUP
        . '?>' . substr($source, strpos($source, '<!DOCTYPE html>')));
    foreach ($cases as [$note, $expected]) {
        $process = proc_open([PHP_BINARY, $temporary, getenv('DARDINI_ADMIN_TEST_ROOT') ?: dirname(__DIR__), $note], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $html = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || $errors !== '') throw new RuntimeException('Template failed: ' . $errors);
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = (new DOMXPath($document))->query('//div[@class="note"]/div')->item(0);
        if (!$body || $body->textContent !== $expected || $body->getElementsByTagName('script')->length || $body->getElementsByTagName('img')->length) {
            throw new RuntimeException('Order note decoding/escaping failed for: ' . $note);
        }
    }
    echo "Order note named/numeric entities, Unicode, markup safety and line breaks passed.\n";
} finally {
    unlink($temporary);
}
