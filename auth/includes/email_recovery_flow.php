<?php
declare(strict_types=1);

require_once __DIR__ . '/password_recovery.php';
require_once __DIR__ . '/resend_mailer.php';

const EMAIL_RECOVERY_GENERIC_NOTICE =
    'If an account matches that email, a verification code will be sent.';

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

