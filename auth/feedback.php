<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth_bootstrap.php';

const STUDENT_FEEDBACK_MAX_CHARACTERS = 1000;
const STUDENT_FEEDBACK_CSRF_SESSION_KEY = 'student_feedback_csrf_token';
const STUDENT_FEEDBACK_NONCE_SESSION_KEY = 'student_feedback_submission_nonce';
const STUDENT_FEEDBACK_SUCCESS_SESSION_KEY = 'student_feedback_success';

function studentFeedbackSessionToken(string $key): string
{
    $token = $_SESSION[$key] ?? null;
    if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1) {
        $token = bin2hex(random_bytes(32));
        $_SESSION[$key] = $token;
    }

    return $token;
}

function studentFeedbackRecord(mysqli $conn, int $userId): ?array
{
    $statement = $conn->prepare(
        'SELECT feedback_id, rating, feedback_text, allow_public_display,
                moderation_status, moderated_at, moderated_by_admin_id,
                created_at, updated_at
         FROM student_feedback
         WHERE user_id = ?
         LIMIT 1'
    );
    if ($statement === false) {
        throw new RuntimeException('Unable to prepare feedback lookup.');
    }

    $statement->bind_param('i', $userId);
    if (!$statement->execute()) {
        $statement->close();
        throw new RuntimeException('Unable to load feedback.');
    }

    $record = $statement->get_result()->fetch_assoc();
    $statement->close();

    return is_array($record) ? $record : null;
}

$userId = (int) $_SESSION['user_id'];
$formError = null;
$ratingError = null;
$feedbackTextError = null;
$databaseUnavailable = false;
$successMessage = null;
$currentFeedback = null;
$presentedRating = null;
$presentedFeedbackText = '';
$presentedAllowPublicDisplay = false;

try {
    $currentFeedback = studentFeedbackRecord($conn, $userId);
} catch (Throwable $exception) {
    error_log('MindCheck student feedback lookup failed.');
    $databaseUnavailable = true;
    $formError = 'Your feedback could not be loaded right now. Please try again later.';
}

if (isset($_SESSION[STUDENT_FEEDBACK_SUCCESS_SESSION_KEY])) {
    $storedSuccess = $_SESSION[STUDENT_FEEDBACK_SUCCESS_SESSION_KEY];
    unset($_SESSION[STUDENT_FEEDBACK_SUCCESS_SESSION_KEY]);
    if ($storedSuccess === 'created') {
        $successMessage = 'Thank you for sharing your feedback.';
    } elseif ($storedSuccess === 'updated') {
        $successMessage = 'Your feedback has been updated.';
    }
}

if ($currentFeedback !== null) {
    $presentedRating = (int) $currentFeedback['rating'];
    $presentedFeedbackText = (string) $currentFeedback['feedback_text'];
    $presentedAllowPublicDisplay = (int) $currentFeedback['allow_public_display'] === 1;
}

$csrfToken = studentFeedbackSessionToken(STUDENT_FEEDBACK_CSRF_SESSION_KEY);
$submissionNonce = studentFeedbackSessionToken(STUDENT_FEEDBACK_NONCE_SESSION_KEY);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['csrf_token'] ?? null;
    $submittedNonce = $_POST['submission_nonce'] ?? null;
    $submittedRating = $_POST['rating'] ?? null;
    $submittedFeedbackText = $_POST['feedback_text'] ?? null;
    $presentedAllowPublicDisplay = isset($_POST['allow_public_display'])
        && is_string($_POST['allow_public_display'])
        && $_POST['allow_public_display'] === '1';

    $csrfIsValid = is_string($submittedCsrf)
        && hash_equals($csrfToken, $submittedCsrf);
    $nonceIsValid = is_string($submittedNonce)
        && hash_equals($submissionNonce, $submittedNonce);

    if (!$csrfIsValid) {
        http_response_code(403);
        $formError = 'Your session token was invalid. Please refresh the page and try again.';
    } elseif (!$nonceIsValid) {
        http_response_code(409);
        $formError = 'This feedback submission has already been used. Please try again.';
        $_SESSION[STUDENT_FEEDBACK_NONCE_SESSION_KEY] = bin2hex(random_bytes(32));
        $submissionNonce = $_SESSION[STUDENT_FEEDBACK_NONCE_SESSION_KEY];
    } else {
        if (is_string($submittedRating) && preg_match('/\A[1-5]\z/D', $submittedRating) === 1) {
            $presentedRating = (int) $submittedRating;
        } else {
            $presentedRating = null;
            $ratingError = 'Choose a rating from 1 to 5 stars.';
        }

        if (is_string($submittedFeedbackText)) {
            $presentedFeedbackText = trim($submittedFeedbackText);
            if ($presentedFeedbackText === '') {
                $feedbackTextError = 'Write a short message before submitting your feedback.';
            } elseif (mb_strlen($presentedFeedbackText, 'UTF-8') > STUDENT_FEEDBACK_MAX_CHARACTERS) {
                $feedbackTextError = 'Feedback must be 1,000 characters or fewer.';
            }
        } else {
            $presentedFeedbackText = '';
            $feedbackTextError = 'Enter feedback as text.';
        }

        if ($databaseUnavailable) {
            $formError = 'Your feedback could not be saved right now. Please try again later.';
        } elseif ($ratingError === null && $feedbackTextError === null) {
            $_SESSION[STUDENT_FEEDBACK_NONCE_SESSION_KEY] = bin2hex(random_bytes(32));
            $submissionNonce = $_SESSION[STUDENT_FEEDBACK_NONCE_SESSION_KEY];
            $resultKind = $currentFeedback === null ? 'created' : 'updated';
            $allowPublicDisplay = $presentedAllowPublicDisplay ? 1 : 0;
            $studentModerationStatus = $allowPublicDisplay === 1 ? 'pending' : 'private';

            try {
                $statement = $conn->prepare(
                    'INSERT INTO student_feedback
                        (user_id, rating, feedback_text, allow_public_display,
                         moderation_status, moderated_at, moderated_by_admin_id)
                     VALUES (?, ?, ?, ?, ?, NULL, NULL)
                     ON DUPLICATE KEY UPDATE
                         moderation_status = IF(
                             allow_public_display <> VALUES(allow_public_display)
                             OR rating <> VALUES(rating)
                             OR BINARY feedback_text <> BINARY VALUES(feedback_text),
                             VALUES(moderation_status),
                             moderation_status
                         ),
                         moderated_at = IF(
                             allow_public_display <> VALUES(allow_public_display)
                             OR rating <> VALUES(rating)
                             OR BINARY feedback_text <> BINARY VALUES(feedback_text),
                             NULL,
                             moderated_at
                         ),
                         moderated_by_admin_id = IF(
                             allow_public_display <> VALUES(allow_public_display)
                             OR rating <> VALUES(rating)
                             OR BINARY feedback_text <> BINARY VALUES(feedback_text),
                             NULL,
                             moderated_by_admin_id
                         ),
                         rating = VALUES(rating),
                         feedback_text = VALUES(feedback_text),
                         allow_public_display = VALUES(allow_public_display),
                         updated_at = CURRENT_TIMESTAMP'
                );
                if ($statement === false) {
                    throw new RuntimeException('Unable to prepare feedback save.');
                }

                $statement->bind_param(
                    'iisis',
                    $userId,
                    $presentedRating,
                    $presentedFeedbackText,
                    $allowPublicDisplay,
                    $studentModerationStatus
                );
                if (!$statement->execute()) {
                    $statement->close();
                    throw new RuntimeException('Unable to save feedback.');
                }
                $statement->close();

                $_SESSION[STUDENT_FEEDBACK_SUCCESS_SESSION_KEY] = $resultKind;
                header('Location: feedback.php', true, 303);
                exit;
            } catch (Throwable $exception) {
                error_log('MindCheck student feedback save failed.');
                $formError = 'Your feedback could not be saved right now. Please try again later.';
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Method not allowed.');
}

$isUpdate = $currentFeedback !== null;
$ratingDescriptionId = $ratingError !== null ? 'feedback-rating-help feedback-rating-error' : 'feedback-rating-help';
$textDescriptionId = $feedbackTextError !== null ? 'feedback-text-help feedback-text-error' : 'feedback-text-help';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="../assets/favicon/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="../assets/favicon/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="../assets/favicon/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="../assets/favicon/apple-touch-icon.png">
    <link rel="manifest" href="../assets/favicon/site.webmanifest">
    <title>Feedback | MindCheck</title>
    <link rel="stylesheet" href="../assets/css/student-navbar.css">
    <link rel="stylesheet" href="../assets/css/feedback.css">
</head>
<body class="student-feedback-page">
<?php
$studentNavActive = 'feedback';
$studentNavAuthBase = '';
$studentNavRootBase = '../';
require __DIR__ . '/includes/student_navbar.php';
?>

<main class="feedback-container">
    <header class="feedback-hero">
        <p class="feedback-eyebrow">Help MindCheck grow</p>
        <h1>Share Your Feedback</h1>
        <p>Your experience can help improve MindCheck for students. You can return here whenever you want to update your current review.</p>
    </header>

    <?php if ($successMessage !== null): ?>
        <div class="feedback-message feedback-message--success" role="status">
            <span aria-hidden="true">&#10003;</span>
            <p><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php endif; ?>

    <?php if ($formError !== null): ?>
        <div class="feedback-message feedback-message--error" role="alert" id="feedback-form-error">
            <span aria-hidden="true">!</span>
            <p><?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php endif; ?>

    <section class="feedback-card" aria-labelledby="feedback-form-heading">
        <div class="feedback-card__heading">
            <div>
                <p class="feedback-eyebrow"><?= $isUpdate ? 'Your current review' : 'Your review' ?></p>
                <h2 id="feedback-form-heading"><?= $isUpdate ? 'Update your feedback' : 'Tell us what you think' ?></h2>
            </div>
            <?php if ($isUpdate): ?>
                <span class="feedback-current-badge">Saved feedback</span>
            <?php endif; ?>
        </div>

        <form method="post" class="feedback-form" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="submission_nonce" value="<?= htmlspecialchars($submissionNonce, ENT_QUOTES, 'UTF-8') ?>">

            <fieldset class="feedback-rating"<?= $ratingError !== null ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= $ratingDescriptionId ?>">
                <legend>How would you rate MindCheck?</legend>
                <p id="feedback-rating-help" class="feedback-help">Choose one star for poor through five stars for excellent.</p>
                <div class="feedback-rating__options">
                    <?php for ($ratingValue = 1; $ratingValue <= 5; $ratingValue++): ?>
                        <label class="feedback-rating__option">
                            <input
                                type="radio"
                                name="rating"
                                value="<?= $ratingValue ?>"
                                <?= $presentedRating === $ratingValue ? 'checked' : '' ?>
                                required>
                            <span class="feedback-rating__star" aria-hidden="true">&#9733;</span>
                            <span class="feedback-rating__label"><?= $ratingValue ?> star<?= $ratingValue === 1 ? '' : 's' ?></span>
                        </label>
                    <?php endfor; ?>
                </div>
                <?php if ($ratingError !== null): ?>
                    <p class="feedback-field-error" id="feedback-rating-error" role="alert"><?= htmlspecialchars($ratingError, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </fieldset>

            <div class="feedback-field">
                <label for="feedback-text">Your feedback</label>
                <p id="feedback-text-help" class="feedback-help">Share what works well or what could make your experience better. Maximum 1,000 characters.</p>
                <textarea
                    id="feedback-text"
                    name="feedback_text"
                    rows="8"
                    maxlength="1000"
                    required
                    aria-describedby="<?= $textDescriptionId ?>"
                    <?= $feedbackTextError !== null ? 'aria-invalid="true"' : '' ?>><?= htmlspecialchars($presentedFeedbackText, ENT_QUOTES, 'UTF-8') ?></textarea>
                <?php if ($feedbackTextError !== null): ?>
                    <p class="feedback-field-error" id="feedback-text-error" role="alert"><?= htmlspecialchars($feedbackTextError, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>

            <div class="feedback-consent">
                <label class="feedback-consent__control" for="allow-public-display">
                    <input
                        id="allow-public-display"
                        name="allow_public_display"
                        type="checkbox"
                        value="1"
                        aria-describedby="public-display-help"
                        <?= $presentedAllowPublicDisplay ? 'checked' : '' ?>>
                    <span>Allow my feedback to appear publicly on MindCheck.</span>
                </label>
                <p id="public-display-help">
                    Public display is optional. Reviews appear anonymously as &ldquo;MindCheck Student&rdquo; and require administrator approval. Your journals and account information are never included.
                </p>
            </div>

            <div class="feedback-form__actions">
                <button type="submit" class="feedback-submit"<?= $databaseUnavailable ? ' disabled' : '' ?>>
                    <?= $isUpdate ? 'Update Feedback' : 'Submit Feedback' ?>
                </button>
                <p>Only your current feedback is kept. Submitting again updates this review.</p>
            </div>
        </form>
    </section>

    <footer class="feedback-footer">
        <p>MindCheck &middot; Thank you for helping us create a better student experience.</p>
    </footer>
</main>
<script src="../assets/js/student-navbar.js"></script>
</body>
</html>
