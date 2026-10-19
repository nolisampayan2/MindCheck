<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_authorization.php';
require_once __DIR__ . '/admin_journals.php';

const ADMIN_CONTACT_ACCESS_ACTION = 'student.contact_information_viewed';

const ADMIN_CONTACT_ACCESS_SUCCESS = 'success';
const ADMIN_CONTACT_ACCESS_INVALID_REQUEST = 'invalid_request';
const ADMIN_CONTACT_ACCESS_FORBIDDEN = 'forbidden';
const ADMIN_CONTACT_ACCESS_NOT_ELIGIBLE = 'not_eligible';
const ADMIN_CONTACT_ACCESS_AUDIT_FAILURE = 'audit_failure';
const ADMIN_CONTACT_ACCESS_DATABASE_FAILURE = 'database_failure';

/** @return array{success:false,code:string} */
function adminContactAccessFailure(string $code): array
{
    return ['success' => false, 'code' => $code];
}

/**
 * Writes metadata only. The caller owns the active transaction.
 */
function recordAdminContactAccessEvent(
    mysqli $conn,
    int $actorAdminId,
    string $actorRole,
    int $targetUserId,
    int $journalId,
    ?int $reviewId
): bool {
    if ($actorAdminId < 1
        || $actorRole !== ADMIN_ROLE_SUPER_ADMIN
        || $targetUserId < 1
        || $journalId < 1
        || ($reviewId !== null && $reviewId < 1)) {
        return false;
    }

    $statement = $conn->prepare(
        'INSERT INTO admin_contact_access_events
            (actor_admin_id, actor_role, target_user_id, journal_id,
             review_id, action)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    if ($statement === false) {
        return false;
    }

    $action = ADMIN_CONTACT_ACCESS_ACTION;
    $statement->bind_param(
        'isiiis',
        $actorAdminId,
        $actorRole,
        $targetUserId,
        $journalId,
        $reviewId,
        $action
    );
    $inserted = $statement->execute() && $statement->affected_rows === 1;
    $statement->close();
    return $inserted;
}

/**
 * Returns contact details only after a metadata-only audit event commits.
 *
 * The actor identity and authentication version come exclusively from the
 * trusted Admin session established by admin_auth_bootstrap.php. Optional
 * callables are failure-injection seams for isolated QA; production callers
 * must omit them.
 *
 * @return array{success:bool,code:string,email?:string,contact_number?:?string}
 */
function fetchAuditedStudentContactForEligibleFollowUp(
    mysqli $conn,
    int $journalId,
    ?callable $auditWriter = null,
    ?callable $transactionCommitter = null
): array {
    if ($journalId < 1) {
        return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_INVALID_REQUEST);
    }

    $actorAdminId = $_SESSION['admin_id'] ?? null;
    $sessionAuthVersion = $_SESSION['admin_auth_version'] ?? null;
    if (!is_int($actorAdminId)
        || $actorAdminId < 1
        || !is_int($sessionAuthVersion)
        || $sessionAuthVersion < 1) {
        return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_FORBIDDEN);
    }

    $transactionStarted = false;
    try {
        if (!$conn->begin_transaction()) {
            return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_DATABASE_FAILURE);
        }
        $transactionStarted = true;

        $actorStatement = $conn->prepare(
            "SELECT role, account_status, auth_version
             FROM admin_accounts
             WHERE admin_id = ?
             LIMIT 1
             FOR UPDATE"
        );
        if ($actorStatement === false) {
            throw new RuntimeException('Actor revalidation could not be prepared.');
        }
        $actorStatement->bind_param('i', $actorAdminId);
        $actorStatement->execute();
        $actor = $actorStatement->get_result()->fetch_assoc();
        $actorStatement->close();

        $databaseAuthVersion = is_array($actor)
            ? filter_var($actor['auth_version'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ])
            : false;
        if (!is_array($actor)
            || ($actor['account_status'] ?? null) !== 'active'
            || ($actor['role'] ?? null) !== ADMIN_ROLE_SUPER_ADMIN
            || $databaseAuthVersion === false
            || (int)$databaseAuthVersion !== $sessionAuthVersion) {
            $conn->rollback();
            return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_FORBIDDEN);
        }
        $actorRole = ADMIN_ROLE_SUPER_ADMIN;

        $journalStatement = $conn->prepare(
            "SELECT
                journal.id,
                journal.user_id,
                journal.entry_type,
                journal.journal_text,
                student.email,
                student.contact_number,
                safety.screening_id AS safety_screening_id,
                safety.journal_id AS safety_journal_id,
                safety.screening_status AS safety_screening_status,
                safety.classification AS safety_classification,
                safety.text_hash AS safety_text_hash,
                safety.screened_at AS safety_screened_at,
                safety.model AS safety_model,
                safety.prompt_version AS safety_prompt_version,
                safety.error_code AS safety_error_code,
                review.review_id AS human_review_id,
                review.status AS human_review_status,
                review.version AS human_review_version,
                review.created_at AS human_review_created_at,
                review.updated_at AS human_review_updated_at,
                review_creator.full_name AS human_review_created_by_name,
                review_updater.full_name AS human_review_updated_by_name
             FROM journal_entries AS journal
             INNER JOIN users AS student
                ON student.user_id = journal.user_id
             LEFT JOIN journal_safety_current_generations AS current_generation
                ON current_generation.journal_id = journal.id
             LEFT JOIN journal_safety_screenings AS safety
                ON safety.journal_id = current_generation.journal_id
               AND safety.screening_id = current_generation.screening_id
             LEFT JOIN journal_safety_human_reviews AS review
                ON review.screening_id = safety.screening_id
             LEFT JOIN admin_accounts AS review_creator
                ON review_creator.admin_id = review.created_by_admin_id
             LEFT JOIN admin_accounts AS review_updater
                ON review_updater.admin_id = review.updated_by_admin_id
             WHERE journal.id = ?
             LIMIT 1
             FOR UPDATE"
        );
        if ($journalStatement === false) {
            throw new RuntimeException('Contact relationship lookup could not be prepared.');
        }
        $journalStatement->bind_param('i', $journalId);
        $journalStatement->execute();
        $journal = $journalStatement->get_result()->fetch_assoc();
        $journalStatement->close();

        if (!is_array($journal) || ($journal['entry_type'] ?? null) !== 'text') {
            $conn->rollback();
            return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_NOT_ELIGIBLE);
        }

        $safety = adminJournalSafetyState($journal);
        $humanFollowUp = adminJournalHumanFollowUpState($journal, $safety);
        if (($humanFollowUp['available'] ?? false) !== true
            || !in_array(
                $humanFollowUp['state'] ?? null,
            ['needs_follow_up', 'ongoing'],
                true
            )) {
            $conn->rollback();
            return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_NOT_ELIGIBLE);
        }

        $targetUserId = filter_var($journal['user_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $email = $journal['email'] ?? null;
        $contactNumber = $journal['contact_number'] ?? null;
        $reviewId = $humanFollowUp['review_id'] ?? null;
        if ($targetUserId === false
            || !is_string($email)
            || trim($email) === ''
            || ($contactNumber !== null && !is_string($contactNumber))
            || ($reviewId !== null && (!is_int($reviewId) || $reviewId < 1))) {
            $conn->rollback();
            return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_NOT_ELIGIBLE);
        }

        $writeAudit = $auditWriter ?? 'recordAdminContactAccessEvent';
        if ($writeAudit(
            $conn,
            $actorAdminId,
            $actorRole,
            (int)$targetUserId,
            $journalId,
            $reviewId
        ) !== true) {
            $conn->rollback();
            return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_AUDIT_FAILURE);
        }

        $commitTransaction = $transactionCommitter
            ?? static fn(mysqli $connection): bool => $connection->commit();
        if ($commitTransaction($conn) !== true) {
            $conn->rollback();
            return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_AUDIT_FAILURE);
        }
        $transactionStarted = false;

        return [
            'success' => true,
            'code' => ADMIN_CONTACT_ACCESS_SUCCESS,
            'email' => $email,
            'contact_number' => $contactNumber,
        ];
    } catch (Throwable) {
        if ($transactionStarted) {
            $conn->rollback();
        }
        return adminContactAccessFailure(ADMIN_CONTACT_ACCESS_DATABASE_FAILURE);
    }
}
