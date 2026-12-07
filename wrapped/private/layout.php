<?php
declare(strict_types=1);

// Shared navigation for login, denied-access, and every private report.
function siteHeader(): void {
    global $base;
    $home = escaped($base . '/index.php');
    $report = escaped($base . '/protected.php');
    $logo = escaped($base . '/gsb-logo-color.webp');
    echo <<<HTML
<a class="rc-skip" href="#rc-content">Skip to content</a>
<header class="rc-header">
  <div class="rc-university"><div class="rc-width"><a href="https://www.stanford.edu/">Stanford University</a></div></div>
  <div class="rc-masthead rc-width">
    <a class="rc-logo" href="https://rcpedia.stanford.edu/" aria-label="RCpedia home"><img src="$logo" alt="Stanford Graduate School of Business" width="150" height="45"></a>
    <div class="rc-heading"><a class="rc-title" href="https://rcpedia.stanford.edu/">Research Computing Resources</a><a class="rc-hub" href="https://gsbresearchhub.stanford.edu/">Research Hub</a></div>
    <form class="rc-search" role="search" method="get" action="https://rcpedia.stanford.edu/">
      <button type="submit" aria-label="Search RCpedia"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M15 15L21 21" fill="none" stroke="currentColor" stroke-width="2"/></svg></button>
      <input type="search" name="q" aria-label="Search RCpedia documentation" placeholder="Search" required>
    </form>
  </div>
  <nav class="rc-nav" aria-label="Main navigation"><div class="rc-width rc-links">
    <a href="https://rcpedia.stanford.edu/status/">Status</a>
    <a href="https://rcpedia.stanford.edu/_getting_started/yen-servers/">Getting Started</a>
    <a href="https://rcpedia.stanford.edu/_policies/darc/">Policies</a>
    <a href="https://rcpedia.stanford.edu/_user_guide/">User Guide</a>
    <a href="https://rcpedia.stanford.edu/blog/">Blog</a>
    <a href="$home" aria-current="page">Wrapped</a></div></nav>
</header>
<div class="rc-context rc-width"><div></div>
HTML;
    if (liveSession($_SESSION ?? [], time())) {
        echo '<form class="rc-signout" method="post" action="' . escaped($base . '/logout.php') . '"><input type="hidden" name="csrf" value="' . escaped($_SESSION['csrf']) . '"><button type="submit">Sign out</button></form>';
    }
    echo '</div>';
}

function siteFooter(): void {
    global $base;
    require __DIR__ . '/footer.php';
}

function siteHead(string $title, string $reportStyles = ''): void {
    global $base;
    $assetBase = isset($base) ? $base : '.';
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . escaped($title) . ' · RCpedia</title>';
    // Styles come only from administrator-uploaded private report files.
    // The existing CSP hash remains the allowlist for inline report CSS.
    echo $reportStyles;
    echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Source+Sans+3:wght@400;500;600;700&amp;family=Source+Sans+Pro:wght@400;600;700&amp;display=swap">';
    echo '<link rel="stylesheet" href="' . escaped($assetBase . '/wrapped-shell.css?v=8') . '"></head><body>';
    siteHeader();
}

function pageStart(string $title): void {
    siteHead($title);
    echo '<main id="rc-content" class="rc-landing" tabindex="-1"><p class="eyebrow">RCPEDIA · YEN WRAPPED</p><h1>' . escaped($title) . '</h1>';
}

function pageEnd(): void {
    echo '</main>';
    siteFooter();
    echo '</body></html>';
}

function renderPrivateReport(string $report): bool {
    $html = file_get_contents($report);
    if ($html === false) { return false; }
    // Reports are trusted, generated HTML, never user-uploaded content or PHP.
    // Extract the existing document body instead of nesting HTML documents.
    if (!preg_match('~<body\b[^>]*>(.*)</body\s*>~is', $html, $body)) {
        return false;
    }
    preg_match_all('~<style\b[^>]*>.*?</style\s*>~is', $html, $styles);
    $title = 'Your year on the Yens';
    if (preg_match('~<title\b[^>]*>(.*?)</title\s*>~is', $html, $match)) {
        $title = html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    siteHead($title, implode("\n", $styles[0]));
    echo '<div id="rc-content" class="wrapped-report" tabindex="-1">' . $body[1] . '</div>';
    siteFooter();
    echo '</body></html>';
    return true;
}