<?php
declare(strict_types=1);

require_once __DIR__ . '/password_recovery.php';
require_once __DIR__ . '/resend_mailer.php';

const EMAIL_RECOVERY_GENERIC_NOTICE =
    'If an account matches that email, a verification code will be sent.';
const EMAIL_RECOVERY_MINIMUM_RESPONSE_MILLISECONDS = 900;
const EMAIL_RECOVERY_MAXIMUM_RESPONSE_MILLISECONDS = 1400;

/** @return array{started_at_nanoseconds:int,target_milliseconds:int} */
function beginEmailRecoveryRequestTimingWindow(): array
{
    return [
        'started_at_nanoseconds' => hrtime(true),
        'target_milliseconds' => random_int(
            EMAIL_RECOVERY_MINIMUM_RESPONSE_MILLISECONDS,
            EMAIL_RECOVERY_MAXIMUM_RESPONSE_MILLISECONDS
        ),
    ];
}

/** @param array{started_at_nanoseconds:int,target_milliseconds:int} $window */
function completeEmailRecoveryRequestTimingWindow(array $window): void
{
    $elapsedNanoseconds = max(0, hrtime(true) - $window['started_at_nanoseconds']);
    $targetNanoseconds = $window['target_milliseconds'] * 1_000_000;
    $remainingNanoseconds = $targetNanoseconds - $elapsedNanoseconds;

    if ($remainingNanoseconds > 0) {
        usleep((int) ceil($remainingNanoseconds / 1_000));
    }
}

/**
 * Provider-neutral page integration boundary. The optional transport exists
 * solely for controlled/offline verification and is never supplied by a form.
 *
 * @param callable(string,list<string>,string,int,int):array{status:int,body:string,error_no:int}|null $httpTransport
 * @return array{accepted:bool,throttled:bool}
 */
function requestEmailPasswordRecovery(
    mysqli $conn,
    mixed $emailInput,
    array $server,
    ?callable $httpTransport = null
): array {
    if (!resendRecoveryEmailEnabled()) {
        return ['accepted' => false, 'throttled' => false];
    }

    $attempt = createPasswordRecoveryAttempt($conn, $emailInput, $server);
    $recoveryId = $attempt['recovery_id'];
    $recipient = $attempt['recipient'];

    if (is_string($recipient)) {
        $code = $attempt['code'];
        $delivery = sendPasswordRecoveryCodeWithResend(
            $recipient,
            $code,
            MINDCHECK_RECOVERY_CODE_EXPIRATION_MINUTES,
            generateResendRecoveryIdempotencyIdentifier(),
            $httpTransport
        );

        if (function_exists('sodium_memzero')) {
            sodium_memzero($code);
        }
        unset($attempt['code'], $code);

        if (!$delivery['delivered']) {
            expirePasswordRecoveryAttemptAfterDeliveryFailure($conn, $recoveryId);
        }
    } else {
        unset($attempt['code']);
    }

    return ['accepted' => true, 'throttled' => false];
}
