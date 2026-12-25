<?php

/** Direct Teams notifications. Construction has no network or database effects. */
final class AdminErrorReporter
{
    private static ?self $instance = null;
    private array $configuration;
    private string $environment;
    private string $prefix;
    private string $requestId;
    private bool $sending = false;
    private array $seen = [];
    private array $exceptionMessages = [];
    private array $ignoredMessages = [];

    /** Optional transport supports isolated tests; return true for accepted delivery. */
    public function __construct(private string $root, private ?Closure $transport = null)
    {
        $this->root = rtrim($root, '/');
        $this->configuration = is_file($root . '/.env') ? (@parse_ini_file($root . '/.env', false, INI_SCANNER_RAW) ?: []) : [];
        $this->environment = strtolower(trim((string) ($this->configuration['ADMIN_ENV'] ?? '')));
        $this->prefix = ['local' => 'LOCAL', 'sandbox' => 'SBX', 'production' => 'PROD'][$this->environment] ?? '';
        $this->requestId = bin2hex(random_bytes(8));
    }

    public function inScope(): bool
    {
        $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: ($_SERVER['SCRIPT_FILENAME'] ?? '');
        return str_starts_with($script, $this->root . '/')
            && !preg_match('~^' . preg_quote($this->root, '~') . '/(?:tests|lib)/~', $script);
    }

    public function enabled(): bool
    {
        return $this->prefix !== '' && trim((string) ($this->configuration[$this->prefix . '_TEAMS_ERROR_WEBHOOK_URL'] ?? '')) !== '';
    }

    /** Strip secrets and incidental customer details before logging or transmission. */
    private function redact(string $message): string
    {
        $message = preg_replace('/[\{\[]\s*".*$/s', '[structured payload omitted]', $message);
        $message = preg_replace('/<(?:!DOCTYPE|html|body|script)\b.*$/is', '[HTML payload omitted]', $message);
        foreach ($this->configuration as $key => $value) {
            if (preg_match('/PASS|SECRET|TOKEN|CONSUMER_KEY|WEBHOOK/i', $key) && is_string($value) && strlen($value) >= 4) {
                $message = str_replace($value, '[redacted]', $message);
            }
        }
        $message = preg_replace('~https?://[^\s<>"\x27]+~i', '[URL redacted]', $message);
        $message = preg_replace('/\b(?:Bearer|Basic)\s+\S+/i', '[authorization redacted]', $message);
        $message = preg_replace('/\b(?:password|passwd|secret|token|api[_-]?key|authorization|cookie)\b["\x27]?\s*[:=]\s*(?:"[^"]*"|\x27[^\x27]*\x27|[^\s,;]+)/i', '[credential redacted]', $message);
        $message = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email redacted]', $message);
        if (preg_match('/SQLSTATE|\b(?:SELECT|INSERT INTO|UPDATE|DELETE FROM)\s/i', $message)) return 'Database operation failed; details remain in server logs.';
        $message = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $message);
        return mb_substr($message, 0, 1500, 'UTF-8');
    }

    private function file(string $file): string
    {
        if (str_starts_with($file, $this->root . '/')) return 'admin/' . substr($file, strlen($this->root) + 1);
        $path = parse_url($file, PHP_URL_PATH);
        if (is_string($path) && str_starts_with($path, '/admin/')) return ltrim($path, '/');
        return 'external/' . basename(str_replace('\\', '/', $file));
    }

    /** Locked hashes only; no messages, credentials or identities are stored here. */
    private function reserve(string $fingerprint): bool
    {
        $directory = (string) ($this->configuration[$this->prefix . '_TEAMS_ERROR_STATE_DIR']
            ?? sys_get_temp_dir() . '/dardini-admin-errors-' . substr(hash('sha256', $this->root . $this->environment), 0, 20));
        if ($directory === '' || !str_starts_with($directory, '/')) return false;
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) return false;
        $resolved = realpath($directory);
        $documentRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $documentRoot = $documentRoot ?: $this->root;
        if ($resolved === false || $resolved === $documentRoot || str_starts_with($resolved, rtrim($documentRoot, '/') . '/')) return false;
        $state = @fopen($directory . '/state.json', 'c+');
        if ($state === false) return false;
        try {
            @chmod($directory . '/state.json', 0600);
            if (!@flock($state, LOCK_EX | LOCK_NB)) return false;
            $saved = json_decode(@stream_get_contents($state), true);
            $now = time();
            $recent = array_filter(is_array($saved['recent'] ?? null) ? $saved['recent'] : [], static fn($when) => is_int($when) && $when > $now - 300);
            $minute = (int) floor($now / 60);
            $count = ($saved['minute'] ?? null) === $minute ? (int) ($saved['count'] ?? 0) : 0;
            if (isset($recent[$fingerprint]) || $count >= 10) return false;
            $recent[$fingerprint] = $now;
            $encoded = json_encode(['recent' => $recent, 'minute' => $minute, 'count' => $count + 1]);
            @rewind($state);
            if (!@ftruncate($state, 0) || @fwrite($state, $encoded) !== strlen($encoded) || !@fflush($state)) return false;
            return true;
        } finally {
            @flock($state, LOCK_UN);
            @fclose($state);
        }
    }

    /** Reporting never throws or changes the application's response. */
    public function report(string $message, string $file, int $line, string $severity = 'Application error'): void
    {
        if ($this->sending || !$this->inScope() || !$this->enabled()) return;
        if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'report-client-error.php' && $severity !== 'Browser error') return;
        $this->sending = true;
        try {
            $user = !empty($_SESSION['admin_logged_in'])
                ? trim((string) ($_SESSION['admin_name'] ?? '') . ' | ' . (string) ($_SESSION['admin_email'] ?? ''))
                : (session_status() === PHP_SESSION_ACTIVE ? 'Unauthenticated' : 'Identity unavailable');
            $facts = ['User' => mb_substr($user, 0, 255), 'File' => $this->file($file) . ':' . max(0, $line),
                'Error' => $this->redact($message), 'Severity' => $severity, 'Environment' => ucfirst($this->environment),
                'Time' => admin_error_timestamp(new DateTimeImmutable('now')), 'Request' => $this->requestId];
            $fingerprint = hash('sha256', json_encode(array_slice($facts, 0, 5)));
            if (isset($this->seen[$fingerprint])) return;
            $this->seen[$fingerprint] = true;
            @error_log('Admin error report: ' . json_encode($facts, JSON_INVALID_UTF8_SUBSTITUTE));
            if (!$this->reserve($fingerprint)) return;
            $url = (string) $this->configuration[$this->prefix . '_TEAMS_ERROR_WEBHOOK_URL'];
            $parts = parse_url($url);
            if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                @error_log('Admin error reporter: invalid HTTPS workflow URL.');
                return;
            }
            $payload = ['type' => 'message', 'attachments' => [['contentType' => 'application/vnd.microsoft.card.adaptive',
                'content' => ['$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json', 'type' => 'AdaptiveCard', 'version' => '1.2',
                    'body' => [['type' => 'TextBlock', 'text' => 'Admin error · ' . ucfirst($this->environment), 'weight' => 'Bolder'],
                        ['type' => 'FactSet', 'facts' => array_map(static fn($title, $value) => ['title' => $title, 'value' => $value], array_keys($facts), array_values($facts))]]]]]];
            if ($this->transport !== null) {
                $accepted = ($this->transport)($url, $payload);
            } else {
                $curl = curl_init($url);
                if ($curl === false) return;
                try {
                    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE),
                        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_CONNECTTIMEOUT_MS => 1000, CURLOPT_TIMEOUT_MS => 2000, CURLOPT_FOLLOWLOCATION => false,
                        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
                    $response = curl_exec($curl);
                    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                    $accepted = $response !== false && $status >= 200 && $status < 300;
                } finally { curl_close($curl); }
            }
            if (!$accepted) @error_log('Admin error reporter: Teams delivery failed; no request retry was attempted.');
        } catch (Throwable $failure) {
            @error_log('Admin error reporter: notification failed (' . get_class($failure) . ').');
        } finally { $this->sending = false; }
    }

    public function exception(Throwable $error, bool $handled = true): void
    {
        if ($handled && ($error instanceof InvalidArgumentException || str_starts_with($error->getMessage(), 'Publication has started. Retry Add to WooCommerce'))) {
            $this->exceptionMessages[] = $error->getMessage();
            $this->ignoredMessages[] = $error->getMessage();
            return;
        }
        if ($handled && in_array($error->getMessage(), $this->ignoredMessages, true)) return;
        if ($handled && is_a($error, 'WCAdminApiException') && in_array($error->getCode(), [400, 404, 409], true)) return;
        $this->exceptionMessages[] = $error->getMessage();
        $message = $error instanceof PDOException || $error instanceof mysqli_sql_exception
            ? get_class($error) . ': database operation failed (code ' . $error->getCode() . ')' : get_class($error) . ': ' . $error->getMessage();
        $this->report($message, $error->getFile(), $error->getLine());
    }

    /** Capture technical log-only failures, avoiding echoes of a reported catch. */
    public function log(string $message, string $file, int $line): void
    {
        if (!preg_match('/\b(error|failed|failure|unavailable|mismatch|not found|not writable|unable to)\b/i', $message)) return;
        foreach ($this->exceptionMessages as $reported) {
            if ($reported !== '' && str_contains($message, $reported)) return;
        }
        $this->report($message, $file, $line);
    }

    /** Register early; callers may also configure this file as auto_prepend_file. */
    public static function boot(?Closure $transport = null): void
    {
        if (self::$instance !== null) return;
        try { self::$instance = new self(dirname(__DIR__), $transport); }
        catch (Throwable $failure) { @error_log('Admin error reporter: initialisation failed.'); return; }
        if (!self::$instance->inScope() || !self::$instance->enabled()) return;
        $previous = null;
        $previous = set_error_handler(static function ($level, $message, $file, $line) use (&$previous) {
            if ((error_reporting() & $level) && ($level & (E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE | E_USER_ERROR | E_RECOVERABLE_ERROR))) {
                self::$instance?->report($message, $file, $line, 'PHP error ' . $level);
            }
            return $previous !== null ? $previous($level, $message, $file, $line) : false;
        });
        $previousException = set_exception_handler(static function ($error) use (&$previousException) {
            self::$instance?->exception($error, false);
            if ($previousException !== null) { $previousException($error); return; }
            @error_log('Unhandled ' . get_class($error) . ' at ' . $error->getFile() . ':' . $error->getLine());
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo 'An unexpected error occurred.';
            exit(1);
        });
        register_shutdown_function(static function () {
            $last = error_get_last();
            if ($last !== null && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                self::$instance?->report($last['message'], $last['file'], $last['line'], 'PHP fatal');
            }
        });
    }

    public static function current(): ?self { return self::$instance; }
}

/** Report caught technical failures without affecting their existing handling. */
function admin_report_exception(Throwable $error): void
{
    AdminErrorReporter::current()?->exception($error);
}

/** Preserve the original log entry while reporting technical log-only failures. */
function admin_error_log(string $message): bool
{
    $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
    AdminErrorReporter::current()?->log($message, $trace['file'] ?? '', $trace['line'] ?? 0);
    return error_log($message);
}

/** Persist before session_write_close(); only reuse persisted tokens after closing. */
function admin_error_browser_token(): ?string
{
    $reporter = AdminErrorReporter::current();
    if ($reporter === null || !$reporter->inScope() || !$reporter->enabled() || empty($_SESSION['admin_logged_in'])) return null;
    try {
        $token = $_SESSION['admin_error_csrf'] ?? null;
        if (is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)) return $token;
        if (session_status() !== PHP_SESSION_ACTIVE) return null;
        return $_SESSION['admin_error_csrf'] = bin2hex(random_bytes(32));
    } catch (Throwable $failure) { @error_log('Admin error reporter: browser bootstrap failed.'); }
    return null;
}

/** Place before other page scripts; never exposes the webhook to the browser. */
function admin_error_reporter_script(): void
{
    $token = admin_error_browser_token();
    if ($token !== null) echo '<script src="/admin/js/error-reporter.js" data-csrf="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '"></script>';
}

AdminErrorReporter::boot();

/** Format alert time independently of the application timezone. */
function admin_error_timestamp(DateTimeImmutable $time): string {
    return $time->setTimezone(new DateTimeZone('America/Los_Angeles'))->format('Y-m-d H:i:s T');
}
