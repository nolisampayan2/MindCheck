<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_password_recovery.php';
require_once dirname(__DIR__, 2) . '/auth/includes/resend_mailer.php';

const ADMIN_EMAIL_RECOVERY_GENERIC_NOTICE =
    'If an active administrator account matches that email, a verification code will be sent if the request is eligible.';
const ADMIN_EMAIL_RECOVERY_MINIMUM_RESPONSE_MILLISECONDS = 900;
const ADMIN_EMAIL_RECOVERY_MAXIMUM_RESPONSE_MILLISECONDS = 1400;

/** @return array{started_at_nanoseconds:int,target_milliseconds:int} */
function beginAdminEmailRecoveryRequestTimingWindow(): array
{
    return [
        'started_at_nanoseconds' => hrtime(true),
        'target_milliseconds' => random_int(
            ADMIN_EMAIL_RECOVERY_MINIMUM_RESPONSE_MILLISECONDS,
            ADMIN_EMAIL_RECOVERY_MAXIMUM_RESPONSE_MILLISECONDS
        ),
    ];
}

/** @param array{started_at_nanoseconds:int,target_milliseconds:int} $window */
function completeAdminEmailRecoveryRequestTimingWindow(array $window): void
{
    $elapsedNanoseconds = max(0, hrtime(true) - $window['started_at_nanoseconds']);
    $remainingNanoseconds = ($window['target_milliseconds'] * 1_000_000) - $elapsedNanoseconds;
    if ($remainingNanoseconds > 0) {
        usleep((int) ceil($remainingNanoseconds / 1_000));
    }
}

/**
 * Creates the request state for every syntactically valid email. Only an
 * active Admin account receives delivery; every accepted request receives a
 * session-bound selector so the public transition stays enumeration-safe.
 *
 * @param callable(string,list<string>,string,int,int):array{status:int,body:string,error_no:int}|null $httpTransport
 * @return array{accepted:bool,delivered:bool}
 */
function requestAdminEmailPasswordRecovery(
    mysqli $conn,
    mixed $emailInput,
    array $server,
    ?callable $httpTransport = null
): array {
    if (!resendRecoveryEmailEnabled()) {
        return ['accepted' => false, 'delivered' => false];
    }

    cleanupAdminPasswordRecoveryRequests($conn);
    unset(
        $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_ATTEMPT_KEY],
        $_SESSION[ADMIN_PASSWORD_RECOVERY_SESSION_AUTH_KEY]
    );

    $attempt = createAdminPasswordRecoveryAttempt($conn, $emailInput, $server);
    $recipient = $attempt['recipient'];
    $delivered = false;

    if (is_string($recipient)) {
        $delivery = sendAdminPasswordRecoveryCodeWithResend(
            $recipient,
            $attempt['code'],
            MINDCHECK_RECOVERY_CODE_EXPIRATION_MINUTES,
            generateResendRecoveryIdempotencyIdentifier(),
            $httpTransport
        );
        $delivered = $delivery['delivered'];

        if (!$delivered) {
            $expire = $conn->prepare(
                'UPDATE admin_password_recovery_requests
                 SET expires_at = LEAST(expires_at, NOW())
                 WHERE recovery_id = ? AND verified_at IS NULL AND consumed_at IS NULL'
            );
            $expire->bind_param('i', $attempt['recovery_id']);
            $expire->execute();
            $expire->close();
        }
    }

    // Unknown and disabled rows have no admin_id; delivery failures are
    // expired above. Their selector can reach the neutral verify screen but
    // can never authorize reset.
    storeAdminPasswordRecoveryAttemptSelector($attempt['selector']);

    if (function_exists('sodium_memzero')) {
        sodium_memzero($attempt['code']);
        sodium_memzero($attempt['selector']);
    }
    unset($attempt['code'], $attempt['selector']);

    return ['accepted' => true, 'delivered' => $delivered];
}
