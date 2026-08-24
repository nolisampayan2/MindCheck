<dialog
    class="student-feedback-dialog"
    data-admin-confirmation-dialog
    aria-labelledby="admin-confirmation-title"
    aria-describedby="admin-confirmation-description">
    <div class="student-feedback-dialog__content">
        <span class="student-feedback-dialog__icon" aria-hidden="true">!</span>
        <div>
            <p class="student-feedback-dialog__eyebrow">Confirm action</p>
            <h2 id="admin-confirmation-title" data-admin-confirmation-title>Confirm this action?</h2>
            <p id="admin-confirmation-description" data-admin-confirmation-description>
                Review the effect of this administrative action before continuing.
            </p>
        </div>
    </div>
    <div class="student-feedback-dialog__actions">
        <button
            type="button"
            class="student-feedback-button student-feedback-button--cancel"
            data-admin-confirmation-cancel
            autofocus>
            Cancel
        </button>
        <button
            type="button"
            class="student-feedback-button student-feedback-button--danger"
            data-admin-confirmation-submit>
            Confirm action
        </button>
    </div>
</dialog>
