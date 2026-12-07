<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Cache-Control: no-store, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; font-src 'self' https://fonts.gstatic.com https://www-media.stanford.edu; style-src 'self' https://fonts.googleapis.com 'sha256-b3g3aphfKq7FaplOooTurxRzXpvmW/JZuDH1HmTLLZM='; form-action 'self' https://login.stanford.edu https://rcpedia.stanford.edu; frame-ancestors 'none'; base-uri 'none'");
require __DIR__ . '/policy.php';
require __DIR__ . '/layout.php';
function auditEvent(
    string $event,
    string $reason,
    ?string $sunetid = null,
    ?string $report = null
): void {
    $entry = json_encode([
        'time_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        'event'    => $event,
        'reason'   => $reason,
        'sunetid'  => $sunetid,
        'report'   => $report,
    ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

    if ($entry === false || file_put_contents(
        __DIR__ . '/logs/report-access.jsonl',
        $entry . PHP_EOL,
        FILE_APPEND | LOCK_EX
    ) === false) {
        error_log('Could not write the report access log.');
    }
}
function failPage(int $code, string $message): never {
    $route = defined('TEST_ROUTE') ? TEST_ROUTE : 'home';
    $sunetid = null;

    if ($route !== 'acs' && liveSession($_SESSION ?? [], time())) {
        $candidate = $_SESSION['identity']['uid'] ?? null;
        if (is_string($candidate)) {
            $sunetid = $candidate;
        }
    }

    if ($code >= 500) {
        $event = 'application_error';
    } elseif ($route === 'acs') {
        $event = 'login_failed';
    } elseif ($code === 403) {
        $event = 'access_denied';
    } else {
        $event = 'request_rejected';
    }

    auditEvent($event, $route . '_http_' . $code, $sunetid);

    // Choose a visitor-friendly explanation.
    $title = 'We couldn’t complete your request';
    $explanation = 'Please return to Yen Wrapped and try again. '
        . 'If the problem continues, contact the DARC team.';

    if ($code >= 500) {
        $explanation = 'Yen Wrapped is temporarily unavailable. '
            . 'Please try again later. If the problem continues, '
            . 'contact the DARC team.';
    } elseif (
        str_contains($message, 'This form expired') ||
        str_contains($message, 'No pending login') ||
        str_contains($message, 'Stanford session has expired')
    ) {
        $explanation = 'Your sign-in attempt has expired. '
            . 'Please return to Yen Wrapped and sign in again.';
    } elseif (str_contains($message, 'SUNet ID')) {
        $explanation = 'We couldn’t identify your Stanford account. '
            . 'Please contact the DARC team for help.';
    } elseif (
        str_contains($message, 'SAML validation failed') ||
        str_contains($message, 'Invalid SAML response')
    ) {
        $explanation = 'We couldn’t verify your Stanford sign-in. '
            . 'Please try again. If the problem continues, '
            . 'contact the DARC team.';
    }

    // Preserve an existing error reference without exposing technical details.
    $reference = null;
    if (preg_match('/Reference:\s*([a-f0-9]{12})\b/i', $message, $match)) {
        $reference = $match[1];
    }

    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');

    /*
     * Some errors happen before configuration or the session is ready.
     * Use the configured URL only after validating its origin.
     */
    // Set only after config.php's base_url passes validation, so one codebase
    // serves QA and prod. Before that, links stay relative to this directory.
    global $validBase;
    $expectedBase = $validBase ?? null;
    $readyForLayout = $expectedBase !== null
        && function_exists('siteHead')
        && function_exists('pageEnd')
        && is_file(__DIR__ . '/footer.php');

    if ($readyForLayout) {
        siteHead($title);
    } else {
        // Minimal fallback for errors during application setup.
        echo '<!doctype html><html lang="en"><head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width,initial-scale=1">
          <title>' . escaped($title) . ' · Yen Wrapped</title>
          <link rel="stylesheet" href="' .
              escaped(($expectedBase ?? '.') . '/wrapped-shell.css?v=11') . '">
          </head><body>';
    }

    echo '<main id="rc-content" class="wrapped-login" tabindex="-1">
      <section class="wrapped-login-box" aria-labelledby="wrapped-heading">
        <div class="wrapped-login-copy">
          <p class="wrapped-login-label">RCPEDIA · YEN WRAPPED</p>
          <h1 id="wrapped-heading">' . escaped($title) . '</h1>
          <p>' . escaped($explanation) . '</p>';

    if ($reference !== null) {
        echo '<p>Reference: <code>' . escaped($reference) . '</code></p>
              <p>Include this reference when contacting DARC.</p>';
    }

    echo '</div>
        <div class="wrapped-login-action">
          <h2>Let’s get you back on track.</h2>
          <p>Return to Yen Wrapped to try again.</p>
          <a class="wrapped-login-button" href="' .
              escaped(($expectedBase ?? '.') . '/index.php') . '">
            Return to Yen Wrapped <span aria-hidden="true">›</span>
          </a>
          <p class="wrapped-login-note">
            Need help? <a class="wrapped-error-contact"
              href="mailto:gsb_darcresearch@stanford.edu">Contact DARC</a>
          </p>
        </div>
      </section>';

    if ($readyForLayout) {
        pageEnd();
    } else {
        echo '</main></body></html>';
    }

    exit;
}
set_exception_handler(function (Throwable $e): void {
    $ref = bin2hex(random_bytes(6));
    // No SAML payloads, attributes, or exception messages in logs.
    error_log('Yen Wrapped error ' . $ref . ' (' . get_class($e) . ')');
    failPage(500, 'The site could not complete this request. Check installation and configuration. Reference: ' . $ref);
});
if (!is_file(__DIR__ . '/config.php') || !is_file(__DIR__ . '/vendor/autoload.php')) {
    failPage(503, 'Setup is incomplete. Install dependencies and create the private config.php using the README.');
}
$config = require __DIR__ . '/config.php';
require __DIR__ . '/vendor/autoload.php';
$base = rtrim($config['base_url'], '/');
$parts = parse_url($base);
if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['port'])) {
    throw new RuntimeException('Invalid canonical URL');
}
$validBase = $base;
// No trust in client-supplied forwarding headers. SAML URLs use a fixed origin.
if (strtolower($_SERVER['HTTP_HOST'] ?? '') !== strtolower($parts['host'])) {
    failPage(400, 'Use the configured HTTPS hostname.');
}
$cookiePath = ($parts['path'] ?? '') . '/';
if (!is_dir($config['session_dir']) || !is_writable($config['session_dir'])) {
    throw new RuntimeException('Private session directory unavailable');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.gc_maxlifetime', '1800');
session_save_path($config['session_dir']);
session_name('YEN_WRAPPED');
session_set_cookie_params(['lifetime'=>0, 'path'=>$cookiePath, 'secure'=>true, 'httponly'=>true, 'samesite'=>'None']);
// SameSite=None is necessary for Stanford's cross-site SAML POST callback.
if (!session_start()) { throw new RuntimeException('Session failed'); }
if (isset($_SESSION['identity']) && !liveSession($_SESSION, time())) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function csrfPost(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        failPage(403, 'This form expired. Return to the home page and try again.');
    }
}
function toPage(string $file): never {
    global $base;
    header('Location: ' . $base . '/' . $file, true, 303);
    exit;
}
function samlSettings(): array {
    global $config, $base;
    $read = function (string $file): string {
        $value = file_get_contents($file);
        if ($value === false || $value === '') { throw new RuntimeException('Missing certificate or key'); }
        return $value;
    };
    $certs = array_map($read, $config['idp_cert_files']);
    if (!$certs) { throw new RuntimeException('Missing trusted IdP certificate'); }
    return [
        'strict' => true, 'debug' => false, 'baseurl' => $base . '/',
        'sp' => [
            'entityId' => $config['entity_id'],
            'assertionConsumerService' => ['url'=>$base . '/acs.php', 'binding'=>'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST'],
            'x509cert'=>$read($config['sp_cert_file']), 'privateKey'=>$read($config['sp_key_file']),
        ],
        'idp' => [
            'entityId'=>$config['idp_entity_id'],
            'singleSignOnService'=>['url'=>$config['idp_sso_url'], 'binding'=>'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect'],
            'x509certMulti'=>['signing'=>$certs],
        ],
        'security' => [
            'authnRequestsSigned'=>true, 'wantAssertionsEncrypted'=>true,
            'wantAssertionsSigned'=>true, 'wantNameId'=>false,
            'requestedAuthnContext'=>false, 'wantXMLValidation'=>true,
            'destinationStrictlyMatches'=>true, 'rejectUnsolicitedResponsesWithInResponseTo'=>true,
            'signatureAlgorithm'=>'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
            'digestAlgorithm'=>'http://www.w3.org/2001/04/xmlenc#sha256',
        ],
    ];
}
function logoutForm(): void {
    echo '<form method="post" action="logout.php"><input type="hidden" name="csrf" value="' . escaped($_SESSION['csrf']) . '"><button class="secondary">Sign out</button></form><p class="note">Signing out here does not sign you out of other Stanford services.</p>';
}
$route = defined('TEST_ROUTE') ? TEST_ROUTE : 'home';
if ($route === 'metadata') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') { failPage(405, 'GET required.'); }
    $settings = new OneLogin\Saml2\Settings(samlSettings(), true);
    $xml = $settings->getSPMetadata(
        true,
        time() + 365 * 24 * 60 * 60
    );
    if ($settings->validateMetadata($xml)) { throw new RuntimeException('Invalid SP metadata'); }
    header('Content-Type: application/samlmetadata+xml; charset=utf-8');
    echo $xml;
    exit;
}
function startLogin(): never {
    global $base;
    unset($_SESSION['identity'], $_SESSION['expires'], $_SESSION['pending']);
    session_regenerate_id(true);
    $auth = new OneLogin\Saml2\Auth(samlSettings());
    $url = $auth->login($base . '/protected.php', [], false, false, true, false);
    $_SESSION['pending'] = ['id'=>$auth->getLastRequestID(), 'created'=>time()];
    session_write_close();
    header('Location: ' . $url, true, 303);
    exit;
}
if ($route === 'login') {
    csrfPost();
    startLogin();
}
if ($route === 'acs') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { failPage(405, 'Stanford must POST a SAML response here. Start from the home page.'); }
    $pending = $_SESSION['pending'] ?? [];
    unset($_SESSION['pending']); // Consume once under PHP's session lock, even on failure.
    if (!pendingRequestValid($pending, time())) { failPage(400, 'No pending login, or login expired. Enable cookies and start again from the home page.'); }
    if (!is_string($_POST['SAMLResponse'] ?? null) || strlen($_POST['SAMLResponse']) > 2000000) { failPage(400, 'Invalid SAML response.'); }
    $auth = new OneLogin\Saml2\Auth(samlSettings());
    $auth->processResponse($pending['id']);
    if ($auth->getErrors() || !$auth->isAuthenticated()) { failPage(403, 'SAML validation failed. Verify SPDB registration, URLs, certificates and server clock.'); }
    $attributes = $auth->getAttributes();
    $uid = attributeValues($attributes, ['urn:oid:0.9.2342.19200300.100.1.1', 'uid']);
    $groups = attributeValues($attributes, ['urn:oid:1.3.6.1.4.1.5923.1.1.1.7', 'eduPersonEntitlement']);
    $expires = time() + min(900, max(60, (int)$config['session_seconds']));
    $idpExpires = $auth->getSessionExpiration();
    if ($idpExpires !== null) { $expires = min($expires, (int)$idpExpires); }
    if ($expires <= time()) { failPage(403, 'The Stanford session has expired. Start login again.'); }
    session_regenerate_id(true);
    $_SESSION = ['identity'=>['uid'=>$uid[0] ?? '(uid not released)', 'groups'=>$groups], 'expires'=>$expires, 'csrf'=>bin2hex(random_bytes(32))];
    // RelayState is deliberately not used as a redirect destination.
    toPage('protected.php');
}
if ($route === 'logout') {
    csrfPost();
    $_SESSION = [];
    setcookie(session_name(), '', ['expires'=>time()-3600, 'path'=>$cookiePath, 'secure'=>true, 'httponly'=>true, 'samesite'=>'None']);
    session_destroy();
    toPage('index.php');
}
if ($route === 'protected') {
    if (!liveSession($_SESSION, time())) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            auditEvent('login_started', 'direct_link');
            startLogin();
        }
        auditEvent('access_denied', 'no_valid_session');
        toPage('index.php');
    }
    $identity = $_SESSION['identity'];
    // allowed_uids: named people with a report who aren't in the workgroup
    // (for example, no Yen account). Their identity still comes from the SAML login.
    $allowed = workgroupAllowed($identity['groups'], $config['required_workgroup'])
        || in_array($identity['uid'] ?? '', $config['allowed_uids'] ?? [], true);
    if (!$allowed) {
        auditEvent(
            'access_denied',
            'required_workgroup_missing',
            $identity['uid']
        );
        http_response_code(403);
        siteHead('Yen Wrapped');

        // Signed in with Stanford, but not in the group that has Yen accounts.
        echo '<main id="rc-content" class="wrapped-login" tabindex="-1">
        <section class="wrapped-login-box" aria-labelledby="wrapped-heading">
            <div class="wrapped-login-copy">
            <p class="wrapped-login-label">RCPEDIA · YEN WRAPPED</p>
            <h1 id="wrapped-heading">Thanks for stopping by!</h1>
            <p>You signed in with Stanford, but Yen Wrapped reports are only
                available to people with a Yen account, and we couldn\'t find one
                for you.</p>
            <p>If you\'d like a Yen account, or think you should already have one,
                <a href="mailto:gsb_darcresearch@stanford.edu">the DARC team</a> is
                happy to help.</p>
            </div>
            <div class="wrapped-login-action">
            <p>You can sign out below or use the navigation above to explore RCpedia.</p>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf" value="' . escaped($_SESSION['csrf']) . '">
                <button class="wrapped-login-button" type="submit">
                Sign out <span aria-hidden="true">›</span>
                </button>
            </form>
            </div>
        </section>';
        if (in_array($identity['uid'] ?? '', $config['debug_uids'] ?? [], true)) {
            echo '<pre>';
            echo 'Signed in as: ' . escaped($identity['uid']) . "\n";
            echo 'Required group: ' . escaped($config['required_workgroup']) . "\n";
            echo "Received groups:\n";

            foreach ($identity['groups'] as $group) {
                echo escaped($group) . "\n";
            }

            if (empty($identity['groups'])) {
                echo "(none)\n";
            }

            echo '</pre>';
        }
        // pageEnd() closes main and displays the shared site footer.
        pageEnd();
        exit;
    }
        // Use only the identity obtained from the validated SAML login.
    $sunetid = $identity['uid'] ?? '';

    // Reject missing or unexpected identifiers; never accept filesystem paths.
    if (!is_string($sunetid) ||
        !preg_match('/\A[a-z][a-z0-9]*\z/D', $sunetid)) {
        failPage(403, 'A valid SUNet ID was not provided.');
    }

    $reportsDir = realpath(__DIR__ . '/reports');
    if ($reportsDir === false) {
        failPage(503, 'Reports are unavailable.');
    }

    $report = realpath($reportsDir . '/' . $sunetid . '.html');

    // Require a readable file directly inside the private reports directory.
    if ($report === false ||
        dirname($report) !== $reportsDir ||
        !is_file($report) ||
        !is_readable($report)) {
        auditEvent(
            'request_rejected',
            'report_not_available',
            $sunetid
        );

        http_response_code(404);
        siteHead('Your report is not available');
        $season = require __DIR__ . '/season.php';

        echo '<main id="rc-content" class="wrapped-login" tabindex="-1">
        <section class="wrapped-login-box" aria-labelledby="wrapped-heading">
            <div class="wrapped-login-copy">
            <p class="wrapped-login-label">RCPEDIA · YEN WRAPPED</p>
            <h1 id="wrapped-heading">There\'s no Wrapped report for you this year.</h1>
            <p>You signed in successfully. Reports are made for everyone who
                used the Yens on at least ' . (int) $season['min_active_days'] . ' days, or ran at least ' .
                (int) $season['min_core_hours'] . ' core-hours of jobs, between ' .
                escaped($season['period_long']) . '. Your account didn\'t reach
                either cutoff, so there\'s no report for it.</p>
            <p>If you think that\'s wrong, please contact
                <a href="mailto:gsb_darcresearch@stanford.edu">the DARC team</a>.</p>
            </div>
            <div class="wrapped-login-action">
            <h2>Thanks for checking in.</h2>
            <p>You can sign out below or use the navigation above
                to explore RCpedia.</p>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf" value="' .
                    escaped($_SESSION['csrf']) . '">
                <button class="wrapped-login-button" type="submit">
                Sign out <span aria-hidden="true">›</span>
                </button>
            </form>
            <p class="wrapped-login-note">
                Signing out here does not sign you out of other Stanford         services.
            </p>
            </div>
        </section>';

        pageEnd();
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    // Generated reports are email-style HTML: inline style attributes and
    // charts as data: URIs. Relax only those two directives, on this route
    // only; scripts stay blocked. No style hash here: with a hash present,
    // browsers ignore 'unsafe-inline'.
    header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; font-src 'self' https://fonts.gstatic.com https://www-media.stanford.edu; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; form-action 'self' https://login.stanford.edu https://rcpedia.stanford.edu; frame-ancestors 'none'; base-uri 'none'");
    $reportRendered = renderPrivateReport($report);

    if ($reportRendered) {
        auditEvent(
            'report_served',
            'authorized',
            $sunetid,
            basename($report)
        );
    } else {
        auditEvent(
            'application_error',
            'report_render_failed',
            $sunetid,
            basename($report)
        );
        failPage(500, 'Your report could not be displayed. Please contact DARC.');
    }

    exit;
} else {
    siteHead('Yen Wrapped');
    $season = require __DIR__ . '/season.php';

    echo '<main id="rc-content" class="wrapped-landing" tabindex="-1">
      <section class="wrapped-season-hero" aria-labelledby="wrapped-heading">
        <div class="wrapped-snow" aria-hidden="true"></div>
        <div class="wrapped-season-inner">
          <p class="wrapped-season-label"><span aria-hidden="true">❄</span> Yen Wrapped · ' .
              escaped($season['period_short']) . '</p>
          <h1 id="wrapped-heading">Thanks for computing with us!</h1>
          <p class="wrapped-season-lede">A year of compute on the Yens, wrapped up for you:
             your Slurm jobs, GPUs, tools, storage and the people you worked with.
             Sign in with your SUNet ID to open yours.</p>
          <div class="wrapped-season-action">';

    if (liveSession($_SESSION, time())) {
        echo '<a class="wrapped-season-button" href="protected.php">
                See my Wrapped <span aria-hidden="true">🎁</span>
              </a>';
    } else {
        echo '<form method="post" action="login.php">
                <input type="hidden" name="csrf" value="' .
                    escaped($_SESSION['csrf']) . '">
                <button class="wrapped-season-button" type="submit">
                  See my Wrapped <span aria-hidden="true">🎁</span>
                </button>
              </form>';
    }

    echo '  </div>
          <p class="wrapped-season-note">Available through ' .
              escaped($season['available_until']) . '.</p>
        </div>
      </section>

      <section class="wrapped-info" aria-label="About Yen Wrapped">
        <div class="wrapped-info-who">
          <h2>Who gets a report</h2>
          <p>Everyone who used the Yens on at least ' . (int) $season['min_active_days'] .
          ' days, or ran at least ' . (int) $season['min_core_hours'] .
          ' core-hours of Slurm jobs, between ' . escaped($season['period_long']) .
          '.</p>
        </div>';

    if (!empty($season['this_year'])) {
        $y = $season['this_year'];
        $short = function (int $n): string {
            if ($n >= 10000000) { return number_format((int) round($n / 1000000)) . 'M'; }
            if ($n >= 1000000) { return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M'; }
            if ($n >= 10000) { return number_format((int) round($n / 1000)) . 'K'; }
            return number_format($n);
        };
        $tiles = [
            [$short((int) $y['researchers']), 'researchers on the Yens'],
            [$short((int) $y['jobs']), 'Slurm jobs'],
            [$short((int) $y['core_hours']), 'CPU core-hours'],
            [$short((int) $y['gpu_hours']), 'GPU-hours'],
        ];
        echo '<h2 class="wrapped-year-heading">The Yens this year</h2>
          <ul class="wrapped-year-tiles">';
        foreach ($tiles as [$value, $label]) {
            echo '<li><span class="wrapped-year-value">' . escaped($value) .
                '</span><span class="wrapped-year-label">' . escaped($label) . '</span></li>';
        }
        echo '</ul>';
    }

    echo '</section>';

    // pageEnd() closes main and displays the shared site footer.
}
pageEnd();
