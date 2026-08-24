<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_bootstrap.php';

if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (
    !isset($_SESSION['creative_journal_submission_nonce'])
    || !is_string($_SESSION['creative_journal_submission_nonce'])
) {
    $_SESSION['creative_journal_submission_nonce'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];
$creativeSubmissionNonce = $_SESSION['creative_journal_submission_nonce'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<link rel="icon" href="../../assets/favicon/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="../../assets/favicon/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../../assets/favicon/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../../assets/favicon/apple-touch-icon.png">
<link rel="manifest" href="../../assets/favicon/site.webmanifest">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Express Yourself | MindCheck</title>
    <link rel="stylesheet" href="../../assets/css/drawing_journal.css">
    <link rel="stylesheet" href="../../assets/css/student-navbar.css">
    <script src="../../assets/js/drawing_journal.js" defer></script>
</head>
<body>
    <?php
    $studentNavActive = "journal";
    $studentNavAuthBase = "../";
    $studentNavRootBase = "../../";
    require __DIR__ . "/../includes/student_navbar.php";
    ?>

    <div class="creative-context-nav">
        <a href="journal.php" class="back-to-prompts">← Journal prompts</a>
    </div>

    <main class="creative-container">
        <header class="creative-intro">
            <p class="section-tag">A private space for visual reflection</p>
            <h1><span aria-hidden="true">🎨</span> <span class="creative-title-text">Express Yourself</span></h1>
            <p>Draw, doodle, or explore an idea in your own way. Your artwork is yours to interpret.</p>
        </header>

        <section class="workspace-shell" aria-labelledby="workspace-title">
            <h2 id="workspace-title" class="visually-hidden">Creative journal workspace</h2>

            <input class="paper-choice-input" type="radio" name="paper" id="paper-plain" checked>
            <input class="paper-choice-input" type="radio" name="paper" id="paper-calm">
            <input class="paper-choice-input" type="radio" name="paper" id="paper-ocean">
            <input class="paper-choice-input" type="radio" name="paper" id="paper-blossom">
            <input class="paper-choice-input" type="radio" name="paper" id="paper-dark">
            <input class="paper-choice-input" type="radio" name="paper" id="paper-sunny">

            <input class="paper-choice-input" type="radio" name="paper_style" id="style-blank" checked>
            <input class="paper-choice-input" type="radio" name="paper_style" id="style-lined">
            <input class="paper-choice-input" type="radio" name="paper_style" id="style-dotted">
            <input class="paper-choice-input" type="radio" name="paper_style" id="style-grid">

            <details class="page-panel">
                <summary>
                    <span class="page-panel-title">Page</span>
                    <span class="page-panel-selection" id="pagePanelSelection">Plain · Blank</span>
                </summary>
                <div class="workspace-controls">
                    <fieldset class="paper-picker">
                        <legend>Theme</legend>
                        <div class="paper-options">
                            <label for="paper-plain">Plain</label>
                            <label for="paper-calm">🌿 Calm</label>
                            <label for="paper-ocean">🌊 Ocean</label>
                            <label for="paper-blossom">🌸 Blossom</label>
                            <label for="paper-dark">🌙 Dark</label>
                            <label for="paper-sunny">☀️ Sunny</label>
                        </div>
                    </fieldset>

                    <fieldset class="paper-picker paper-style-picker">
                        <legend>Page style</legend>
                        <div class="paper-options paper-style-options">
                            <label for="style-blank">Blank</label>
                            <label for="style-lined">Lined</label>
                            <label for="style-dotted">Dotted</label>
                            <label for="style-grid">Grid</label>
                        </div>
                    </fieldset>
                </div>
            </details>

            <div class="tool-panel" aria-label="Drawing tools">
                <div class="tool-heading">
                    <p class="tool-panel-title">Drawing tools</p>
                    <p class="tool-availability">Draw with mouse, touch, or pen</p>
                </div>
                <div class="primary-tool-strip" role="toolbar" aria-label="Creative journal tools">
                    <div class="drawing-tool-group" role="group" aria-label="Drawing tool">
                        <button type="button" id="drawingPen" aria-label="Pen tool" aria-pressed="true">✏️ <span>Pen</span></button>
                        <button type="button" id="drawingEraser" aria-label="Eraser tool" aria-pressed="false">◻️ <span>Eraser</span></button>
                    </div>

                    <div class="history-tool-group" role="group" aria-label="Drawing history">
                        <button type="button" id="drawingUndo" disabled aria-label="Undo last drawing action" title="Undo (Ctrl or Command + Z)">↶ <span>Undo</span></button>
                        <button type="button" id="drawingRedo" disabled aria-label="Redo last undone action" title="Redo (Ctrl or Command + Shift + Z)">↷ <span>Redo</span></button>
                        <button type="button" id="drawingClear" disabled aria-label="Clear canvas; this can be undone">⌫ <span>Clear</span></button>
                    </div>
                </div>

                <div class="contextual-settings" role="group" aria-label="Pen and eraser settings">
                    <p class="contextual-settings-label">Tool settings</p>
                    <div class="contextual-settings-controls">
                        <label class="field-control color-control">
                            <span>Color</span>
                            <input type="color" id="drawingColor" value="#6f4e37" aria-label="Drawing color">
                        </label>

                        <label class="field-control brush-control">
                            <span>Size</span>
                            <input type="range" id="drawingBrushSize" min="4" max="64" value="12" aria-label="Brush size">
                        </label>
                    </div>
                </div>
            </div>

            <div class="creative-paper">
                <div class="paper-decoration" aria-hidden="true"></div>
                <canvas
                    id="creativeCanvas"
                    width="1200"
                    height="1600"
                    aria-label="Creative journal drawing canvas"
                >
                    Your browser does not support the drawing canvas.
                </canvas>
            </div>

            <div class="workspace-footer">
                <p class="privacy-note">🔒 Your creative journal is private.</p>
                <div class="workspace-actions">
                    <a href="journal.php" class="cancel-creative">Back to prompts</a>
                    <button type="button" class="finish-creative" id="finishCreativeJournal" disabled>
                        Finish Creative Journal
                    </button>
                </div>
                <p class="save-note" id="creativeSaveStatus" role="status">Add a drawing to enable saving.</p>
            </div>
        </section>

        <form
            id="creativeSaveForm"
            action="save_drawing.php"
            method="post"
            enctype="multipart/form-data"
            hidden
        >
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="submission_nonce" value="<?= htmlspecialchars($creativeSubmissionNonce, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="background_key" id="creativeBackgroundKey" value="plain">
            <input type="file" name="drawing_png" id="creativeDrawingFile" accept="image/png" tabindex="-1">
        </form>
    </main>
    <script src="../../assets/js/student-navbar.js"></script>
</body>
</html>
