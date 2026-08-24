<?php
declare(strict_types=1);

/**
 * @param list<array{type?:string, message:string}> $toasts
 */
function renderMindCheckToasts(array $toasts): void
{
    $allowedTypes = ['success', 'error', 'warning', 'info'];
    $icons = [
        'success' => '✓',
        'error' => '!',
        'warning' => '⚠',
        'info' => 'i',
    ];

    $validToasts = [];
    foreach ($toasts as $toast) {
        $message = is_string($toast['message'] ?? null)
            ? trim($toast['message'])
            : '';
        if ($message === '') {
            continue;
        }

        $type = is_string($toast['type'] ?? null) ? $toast['type'] : 'info';
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'info';
        }

        $validToasts[] = ['type' => $type, 'message' => $message];
    }

    if ($validToasts === []) {
        return;
    }
    ?>
    <section class="mindcheck-toast-region" aria-label="Notifications" data-mindcheck-toast-region>
        <?php foreach ($validToasts as $toast): ?>
            <div
                class="mindcheck-toast mindcheck-toast--<?= htmlspecialchars($toast['type'], ENT_QUOTES, 'UTF-8') ?>"
                role="<?= $toast['type'] === 'error' ? 'alert' : 'status' ?>"
                aria-atomic="true"
                data-mindcheck-toast
                <?= $toast['type'] === 'success' ? 'data-toast-auto-dismiss="7000"' : '' ?>>
                <span class="mindcheck-toast__icon" aria-hidden="true">
                    <?= htmlspecialchars($icons[$toast['type']], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <p class="mindcheck-toast__message">
                    <?= htmlspecialchars($toast['message'], ENT_QUOTES, 'UTF-8') ?>
                </p>
                <button
                    type="button"
                    class="mindcheck-toast__close"
                    aria-label="Dismiss notification"
                    data-toast-close>×</button>
            </div>
        <?php endforeach; ?>
    </section>
    <?php
}
