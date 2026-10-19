<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_bootstrap.php';

header('Location: journal.php', true, 302);
exit;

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
    <link rel="stylesheet" href="../../assets/css/student-feedback.css">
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
                    <p class="tool-availability">Create with mouse, touch, pen, or keyboard</p>
                </div>
                <div class="primary-tool-strip" role="toolbar" aria-label="Creative journal tools">
                    <div class="drawing-tool-group" role="group" aria-label="Drawing tool">
                        <button type="button" id="drawingPen" aria-label="Pen tool" aria-pressed="true">✏️ <span>Pen</span></button>
                        <button type="button" id="drawingHighlighter" aria-label="Highlighter tool" aria-pressed="false">🖍️ <span>Highlighter</span></button>
                        <button type="button" id="drawingEraser" aria-label="Eraser tool" aria-pressed="false">◻️ <span>Eraser</span></button>
                        <button type="button" id="drawingShapes" aria-label="Shapes tool" aria-pressed="false">◯ <span>Shapes</span></button>
                        <button type="button" id="drawingText" aria-label="Text tool" aria-pressed="false">T <span>Text</span></button>
                        <button type="button" id="drawingStickers" aria-label="Stickers tool" aria-pressed="false">☆ <span>Stickers</span></button>
                    </div>

                    <div class="history-tool-group" role="group" aria-label="Drawing history">
                        <button type="button" id="drawingUndo" disabled aria-label="Undo last drawing action" title="Undo (Ctrl or Command + Z)">↶ <span>Undo</span></button>
                        <button type="button" id="drawingRedo" disabled aria-label="Redo last undone action" title="Redo (Ctrl or Command + Shift + Z)">↷ <span>Redo</span></button>
                        <button type="button" id="drawingClear" disabled aria-label="Clear canvas; this can be undone">⌫ <span>Clear</span></button>
                    </div>
                </div>

                <div class="contextual-settings" role="group" aria-label="Drawing settings">
                    <p class="contextual-settings-label">Tool settings</p>
                    <div class="contextual-settings-controls">
                        <div class="shape-settings" id="drawingShapeSettings" role="group" aria-labelledby="drawingShapeLabel" hidden>
                            <span class="setting-label" id="drawingShapeLabel">Shape</span>
                            <div class="shape-presets">
                                <button type="button" class="shape-preset" data-shape="line" aria-pressed="true">Line</button>
                                <button type="button" class="shape-preset" data-shape="rectangle" aria-pressed="false">Rectangle</button>
                                <button type="button" class="shape-preset" data-shape="ellipse" aria-pressed="false">Circle / Ellipse</button>
                            </div>
                        </div>
                        <div class="text-settings" id="drawingTextSettings" role="group" aria-labelledby="drawingTextSettingsLabel" hidden>
                            <div class="text-settings-heading">
                                <span class="setting-label" id="drawingTextSettingsLabel">Text caption</span>
                                <span class="text-placement-status" id="drawingTextPlacementStatus">Tap the canvas to choose where your caption begins.</span>
                            </div>
                            <div class="text-size-settings" role="group" aria-labelledby="drawingTextSizeLabel">
                                <span class="setting-label" id="drawingTextSizeLabel">Text size</span>
                                <div class="text-size-presets">
                                    <button type="button" class="text-size-preset" data-text-size="28" aria-pressed="false">Small</button>
                                    <button type="button" class="text-size-preset" data-text-size="40" aria-pressed="true">Medium</button>
                                    <button type="button" class="text-size-preset" data-text-size="56" aria-pressed="false">Large</button>
                                    <button type="button" class="text-size-preset" data-text-size="72" aria-label="Extra Large text" aria-pressed="false">XL</button>
                                </div>
                            </div>
                            <div class="text-entry" id="drawingTextEntry" hidden>
                                <label for="drawingTextInput">Caption</label>
                                <textarea
                                    id="drawingTextInput"
                                    rows="2"
                                    maxlength="150"
                                    aria-describedby="drawingTextHelp drawingTextCount drawingTextError"
                                ></textarea>
                                <div class="text-entry-meta">
                                    <span id="drawingTextHelp">Plain text, up to 150 characters.</span>
                                    <span id="drawingTextCount" aria-live="polite">0 / 150</span>
                                </div>
                                <p class="text-entry-error" id="drawingTextError" role="alert"></p>
                                <div class="text-entry-actions">
                                    <button type="button" id="drawingTextCancel">Cancel</button>
                                    <button type="button" id="drawingTextConfirm">Add caption</button>
                                </div>
                            </div>
                        </div>
                        <div class="sticker-settings" id="drawingStickerSettings" role="group" aria-labelledby="drawingStickerSettingsLabel" hidden>
                            <div class="sticker-picker-row">
                                <span class="setting-label" id="drawingStickerSettingsLabel">Sticker</span>
                                <div class="sticker-presets" role="group" aria-label="Sticker choices">
                                    <button type="button" class="sticker-preset" data-sticker="heart" aria-label="Heart sticker" aria-pressed="true">Heart</button>
                                    <button type="button" class="sticker-preset" data-sticker="star" aria-label="Star sticker" aria-pressed="false">Star</button>
                                    <button type="button" class="sticker-preset" data-sticker="flower" aria-label="Flower sticker" aria-pressed="false">Flower</button>
                                    <button type="button" class="sticker-preset" data-sticker="leaf" aria-label="Leaf sticker" aria-pressed="false">Leaf</button>
                                    <button type="button" class="sticker-preset" data-sticker="cloud" aria-label="Cloud sticker" aria-pressed="false">Cloud</button>
                                    <button type="button" class="sticker-preset" data-sticker="sun" aria-label="Sun sticker" aria-pressed="false">Sun</button>
                                    <button type="button" class="sticker-preset" data-sticker="sparkles" aria-label="Sparkles sticker" aria-pressed="false">Sparkles</button>
                                    <button type="button" class="sticker-preset" data-sticker="smiley" aria-label="Smiley sticker" aria-pressed="false">Smiley</button>
                                </div>
                            </div>
                            <div class="sticker-size-row" role="group" aria-labelledby="drawingStickerSizeLabel">
                                <span class="setting-label" id="drawingStickerSizeLabel">Sticker size</span>
                                <div class="sticker-size-presets">
                                    <button type="button" class="sticker-size-preset" data-sticker-size="72" aria-pressed="false">Small</button>
                                    <button type="button" class="sticker-size-preset" data-sticker-size="120" aria-pressed="true">Medium</button>
                                    <button type="button" class="sticker-size-preset" data-sticker-size="180" aria-pressed="false">Large</button>
                                </div>
                            </div>
                            <p class="sticker-placement-hint">Choose a sticker, then tap the canvas to place it.</p>
                        </div>
                        <div class="setting-row color-setting-row" role="group" aria-labelledby="drawingColorLabel">
                            <span class="setting-label" id="drawingColorLabel">Color</span>
                            <div class="color-palette" role="group" aria-label="Preset drawing colors">
                                <button type="button" class="color-swatch" data-color="#6f4e37" aria-label="Brown" aria-pressed="true" style="--swatch-color: #6f4e37"></button>
                                <button type="button" class="color-swatch" data-color="#c94c4c" aria-label="Red" aria-pressed="false" style="--swatch-color: #c94c4c"></button>
                                <button type="button" class="color-swatch" data-color="#d97732" aria-label="Orange" aria-pressed="false" style="--swatch-color: #d97732"></button>
                                <button type="button" class="color-swatch" data-color="#4f7d52" aria-label="Green" aria-pressed="false" style="--swatch-color: #4f7d52"></button>
                                <button type="button" class="color-swatch" data-color="#397ea3" aria-label="Blue" aria-pressed="false" style="--swatch-color: #397ea3"></button>
                                <button type="button" class="color-swatch" data-color="#7656a8" aria-label="Purple" aria-pressed="false" style="--swatch-color: #7656a8"></button>
                                <button type="button" class="color-swatch" data-color="#30334a" aria-label="Charcoal" aria-pressed="false" style="--swatch-color: #30334a"></button>
                                <button type="button" class="color-swatch" data-color="#f1eff7" aria-label="Cream" aria-pressed="false" style="--swatch-color: #f1eff7"></button>
                            </div>
                            <label class="custom-color-control" id="customColorControl">
                                <input type="color" id="drawingColor" value="#6f4e37" aria-label="More drawing colors">
                                <span>More colors</span>
                            </label>
                            <output class="setting-value color-value" id="drawingColorValue" for="drawingColor">#6F4E37</output>
                        </div>

                        <div class="setting-row size-setting-row" id="drawingStrokeSizeSettings" role="group" aria-labelledby="drawingSizeLabel">
                            <span class="setting-label" id="drawingSizeLabel">Brush size</span>
                            <div class="size-presets" role="group" aria-label="Brush size presets">
                                <button type="button" class="size-preset" data-size="4" aria-pressed="false">Fine</button>
                                <button type="button" class="size-preset" data-size="8" aria-pressed="false">Small</button>
                                <button type="button" class="size-preset" data-size="12" aria-pressed="true">Medium</button>
                                <button type="button" class="size-preset" data-size="24" aria-pressed="false">Large</button>
                                <button type="button" class="size-preset" data-size="48" aria-label="Extra Large" aria-pressed="false">XL</button>
                            </div>
                            <label class="brush-control">
                                <span>Fine tune</span>
                                <input type="range" id="drawingBrushSize" min="4" max="64" value="12" aria-label="Fine tune brush size" aria-describedby="drawingBrushSizeValue">
                            </label>
                            <output class="setting-value size-value" id="drawingBrushSizeValue" for="drawingBrushSize">12 px</output>
                        </div>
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
                <canvas
                    id="creativeCanvasPreview"
                    width="1200"
                    height="1600"
                    aria-hidden="true"
                ></canvas>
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

    <dialog
        class="student-feedback-dialog"
        id="clearCanvasDialog"
        aria-labelledby="clear-canvas-dialog-title"
        aria-describedby="clear-canvas-dialog-description">
        <div class="student-feedback-dialog__content">
            <span class="student-feedback-dialog__icon" aria-hidden="true">⌫</span>
            <div>
                <p class="student-feedback-dialog__eyebrow">Clear canvas</p>
                <h2 id="clear-canvas-dialog-title">Clear the entire canvas?</h2>
                <p id="clear-canvas-dialog-description">
                    Your artwork will be cleared, but you can undo this action afterward.
                </p>
            </div>
        </div>
        <div class="student-feedback-dialog__actions">
            <button
                type="button"
                class="student-feedback-button student-feedback-button--cancel"
                id="clearCanvasCancel"
                autofocus>
                Keep drawing
            </button>
            <button
                type="button"
                class="student-feedback-button student-feedback-button--danger"
                id="clearCanvasConfirm">
                Clear canvas
            </button>
        </div>
    </dialog>

    <dialog
        class="student-feedback-dialog"
        id="unsavedDrawingDialog"
        aria-labelledby="unsaved-drawing-dialog-title"
        aria-describedby="unsaved-drawing-dialog-description">
        <div class="student-feedback-dialog__content">
            <span class="student-feedback-dialog__icon" aria-hidden="true">🎨</span>
            <div>
                <p class="student-feedback-dialog__eyebrow">Unsaved artwork</p>
                <h2 id="unsaved-drawing-dialog-title">Leave without saving?</h2>
                <p id="unsaved-drawing-dialog-description">
                    Your creative journal has unsaved changes. Leaving now will discard them.
                </p>
            </div>
        </div>
        <div class="student-feedback-dialog__actions">
            <button
                type="button"
                class="student-feedback-button student-feedback-button--cancel"
                id="unsavedDrawingCancel"
                autofocus>
                Stay and keep drawing
            </button>
            <button
                type="button"
                class="student-feedback-button student-feedback-button--danger"
                id="unsavedDrawingConfirm">
                Leave without saving
            </button>
        </div>
    </dialog>
    <script src="../../assets/js/student-navbar.js"></script>
</body>
</html>
