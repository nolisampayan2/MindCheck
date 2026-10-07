<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth_bootstrap.php';
require_once __DIR__ . '/includes/admin_csrf.php';
require_once __DIR__ . '/includes/admin_quotes.php';

$csrfToken = adminCsrfToken();
$quoteId = null; $quote = null; $title = ''; $quoteText = ''; $errors = [];
if (array_key_exists('id', $_GET)) {
    $quoteId = parseAdminQuoteId($_GET['id']);
    $quote = $quoteId === null ? null : findAdminQuote($conn, $quoteId);
    if ($quote === null) { http_response_code(404); exit('The quote could not be found.'); }
    $title = $quote['title']; $quoteText = $quote['quote_text'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidAdminCsrf($_POST['csrf_token'] ?? null);
    $mode = is_string($_POST['mode'] ?? null) ? $_POST['mode'] : '';
    if (!in_array($mode, ['create','edit'], true)) { http_response_code(400); exit('The quote request could not be completed.'); }
    if ($mode === 'edit') {
        $quoteId = parseAdminQuoteId($_POST['quote_id'] ?? null);
        $quote = $quoteId === null ? null : findAdminQuote($conn, $quoteId);
        if ($quote === null) { http_response_code(404); exit('The quote could not be found.'); }
    } else {
        $quoteId = null; $quote = null;
    }
    $validation = validateAdminQuoteInput($_POST['title'] ?? null, $_POST['quote_text'] ?? null);
    $title = $validation['title']; $quoteText = $validation['quote_text']; $errors = $validation['errors'];
    if ($errors === []) {
        $result = $mode === 'create'
            ? createAdminQuote($conn, $title, $quoteText)
            : updateAdminQuote($conn, (int)$quoteId, $title, $quoteText);
        if ($result['success']) {
            $message = $mode === 'create' ? 'quote_created' : (($result['changed'] ?? true) ? 'quote_updated' : 'quote_unchanged');
            header('Location: ' . adminUrl('content.php') . '?message=' . $message . '#motivational-quotes', true, 303);
            exit;
        }
        $errors[] = 'The quote could not be saved.';
        http_response_code(422);
    } else {
        http_response_code(422);
    }
}

$isEditing = $quoteId !== null;
$appBasePath = adminApplicationBasePath(); $adminName = (string)$_SESSION['admin_name'];
$adminInitial = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="color-scheme" content="light">
<title><?= $isEditing ? 'Edit' : 'Create' ?> Quote | MindCheck Admin</title>
<link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/dashboard.css', ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($appBasePath . '/assets/css/admin/content.css', ENT_QUOTES, 'UTF-8') ?>">
</head><body class="admin-content-page">
<a class="skip-link" href="#main-content">Skip to quote form</a>
<div class="admin-shell"><div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>
<?php $adminSidebarActive = 'content'; require __DIR__ . '/includes/admin_sidebar.php'; ?>
<div class="admin-workspace">
<header class="admin-header"><button class="menu-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false"><span class="menu-lines" aria-hidden="true"></span><span class="sr-only">Open navigation</span></button><div class="header-title"><p>Administration</p><strong><?= $isEditing ? 'Edit Quote' : 'Create Quote' ?></strong></div><div class="admin-identity"><span class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span><span class="admin-details"><strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong><small>Administrator</small></span><form method="POST" action="<?= htmlspecialchars(adminUrl('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="logout-button" type="submit">Log out</button></form></div></header>
<main class="dashboard-main content-form-main" id="main-content">
<section class="welcome-panel content-form-hero" aria-labelledby="content-form-heading"><div><p class="eyebrow">Motivational quote catalog</p><h1 id="content-form-heading"><?= $isEditing ? 'Edit supportive quote' : 'Create supportive quote' ?></h1><p>Keep each thought brief, supportive, and appropriate for all students.</p></div><div class="content-form-hero-mark" aria-hidden="true"><?= $isEditing ? '&#9998;' : '+' ?></div></section>
<section class="dashboard-card content-form-card" aria-labelledby="quote-details-heading">
<div class="content-form-heading"><div><p class="eyebrow"><?= $isEditing ? 'Update quote' : 'New quote' ?></p><h2 id="quote-details-heading">Quote details</h2></div><?php if ($isEditing): ?><span class="content-status content-status--<?= htmlspecialchars($quote['status'], ENT_QUOTES, 'UTF-8') ?>">Current status: <?= htmlspecialchars(ucfirst($quote['status']), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?></div>
<?php if ($errors !== []): ?><div class="content-form-alert" role="alert"><strong>The quote could not be saved.</strong><ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form class="content-editor" method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="mode" value="<?= $isEditing ? 'edit' : 'create' ?>"><?php if ($isEditing): ?><input type="hidden" name="quote_id" value="<?= (int)$quoteId ?>"><?php endif; ?>
<div class="content-field"><div class="content-label-row"><label for="quote-title">Title</label><small>Maximum <?= ADMIN_QUOTE_TITLE_MAX_LENGTH ?> characters</small></div><input id="quote-title" name="title" maxlength="<?= ADMIN_QUOTE_TITLE_MAX_LENGTH ?>" required value="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>" placeholder="A brief encouraging thought"></div>
<div class="content-field"><div class="content-label-row"><label for="quote-text">Supporting Text</label><small>Plain text &middot; Maximum <?= ADMIN_QUOTE_TEXT_MAX_LENGTH ?> characters</small></div><textarea id="quote-text" name="quote_text" maxlength="<?= ADMIN_QUOTE_TEXT_MAX_LENGTH ?>" rows="4" required placeholder="Write the student-visible supportive message."><?= htmlspecialchars($quoteText, ENT_QUOTES, 'UTF-8') ?></textarea></div>
<div class="content-form-actions"><button class="content-save-button" type="submit"><?= $isEditing ? 'Save Changes' : 'Create Active Quote' ?></button><a class="content-cancel-button" href="<?= htmlspecialchars(adminUrl('content.php') . '#motivational-quotes', ENT_QUOTES, 'UTF-8') ?>">Cancel</a></div>
</form></section></main></div></div>
<script src="<?= htmlspecialchars($appBasePath . '/assets/js/admin/dashboard.js', ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body></html>
