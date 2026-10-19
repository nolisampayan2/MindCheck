<?php

require_once __DIR__ . "/includes/auth_bootstrap.php";
require_once __DIR__ . "/includes/avatar_storage.php";
require_once __DIR__ . "/includes/contact_number.php";
require_once __DIR__ . "/../includes/mindcheck_toast.php";

$user_id = $_SESSION["user_id"];
$allowed_genders = ["Male", "Female", "Non-binary", "Prefer not to say"];
$current_year = (int) date("Y");
$minimum_birth_year = $current_year - 100;
$maximum_birth_year = $current_year - 10;

if (!isset($_SESSION["edit_profile_csrf_token"]) || !is_string($_SESSION["edit_profile_csrf_token"])) {
    $_SESSION["edit_profile_csrf_token"] = bin2hex(random_bytes(32));
}

$edit_profile_csrf_token = $_SESSION["edit_profile_csrf_token"];

// ==========================
// GET USER DATA
// ==========================

$stmt = $conn->prepare(
    "SELECT
        full_name,
        student_id,
        email,
        contact_number,
        created_at,
        profile_image,
        gender,
        birth_year
     FROM users
     WHERE user_id = ?"
);

$stmt->bind_param(
    "i",
    $user_id
);

$stmt->execute();

$result = $stmt->get_result();

$user = $result->fetch_assoc();

$stmt->close();

$profile_success_category = null;
$profile_error_message = null;
$allowed_profile_success_categories = [
    "picture",
    "full_name",
    "email",
    "contact_number",
    "student_id",
    "gender",
    "birth_year",
    "details",
    "picture_and_details",
    "generic"
];

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    $stored_success_category = $_SESSION["edit_profile_success_category"] ?? null;
    unset($_SESSION["edit_profile_success_category"]);

    if (is_string($stored_success_category)
        && in_array($stored_success_category, $allowed_profile_success_categories, true)) {
        $profile_success_category = $stored_success_category;
    }
}


// ==========================
// HANDLE PROFILE UPDATE
// ==========================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {

    $submitted_csrf_token = $_POST["csrf_token"] ?? null;

    if (
        !is_string($submitted_csrf_token) ||
        !hash_equals($edit_profile_csrf_token, $submitted_csrf_token)
    ) {
        http_response_code(403);
        throw new InvalidArgumentException(
            "The profile update request could not be completed. Refresh the page and try again."
        );
    }

    $full_name = trim($_POST["full_name"] ?? "");
    $student_id = trim($_POST["student_id"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $contact_number_input = is_string($_POST["contact_number"] ?? null)
        ? $_POST["contact_number"]
        : null;
    $current_password = is_string($_POST["current_password"] ?? null)
        ? $_POST["current_password"]
        : "";
    $gender_input = is_string($_POST["gender"] ?? null)
        ? trim($_POST["gender"])
        : "";
    $birth_year_input = is_string($_POST["birth_year"] ?? null)
        ? trim($_POST["birth_year"])
        : "";

    $gender = null;
    $birth_year = null;
    $contact_number_result = normalizeStudentContactNumber($contact_number_input);
    if (!$contact_number_result["valid"]) {
        throw new InvalidArgumentException(
            "Enter a valid Philippine mobile number in 09XXXXXXXXX or +639XXXXXXXXX format."
        );
    }
    $contact_number = $contact_number_result["value"];

    // ==========================
    // BASIC VALIDATION
    // ==========================

    if ($full_name === "") {
        throw new InvalidArgumentException("Full name cannot be empty.");
    }

    if ($student_id === "") {
        throw new InvalidArgumentException("Student ID cannot be empty.");
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException("Please enter a valid email address.");
    }

    if ($gender_input !== "") {
        if (!in_array($gender_input, $allowed_genders, true)) {
            throw new InvalidArgumentException("Please select a valid gender option.");
        }

        $gender = $gender_input;
    }

    if ($birth_year_input !== "") {
        if (preg_match('/^\d{4}$/D', $birth_year_input) !== 1) {
            throw new InvalidArgumentException("Birth year must contain exactly four digits.");
        }

        $birth_year = (int) $birth_year_input;

        if ($birth_year < $minimum_birth_year || $birth_year > $maximum_birth_year) {
            throw new InvalidArgumentException(
                "Birth year must be between {$minimum_birth_year} and {$maximum_birth_year}."
            );
        }
    }

    // ==========================
    // PROFILE IMAGE
    // ==========================

    $image_path = null;
    $new_uploaded_file = null;

    if (
        isset($_FILES["profile_image"]) &&
        $_FILES["profile_image"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES["profile_image"]["error"] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException(
                "The profile picture could not be processed. Please try another image."
            );
        }

        try {
            $prepared_avatar = prepareStudentAvatar((string) $_FILES["profile_image"]["tmp_name"]);
            $image_path = $prepared_avatar["reference"];
            $new_uploaded_file = $prepared_avatar["path"];
        } catch (Throwable $exception) {
            error_log('MindCheck avatar upload failed.');
            throw new InvalidArgumentException(
                "The profile picture could not be processed. Please try another image."
            );
        }
    }


    $transaction_active = false;
    $email_changed = false;
    $new_auth_version = null;
    $email_to_store = $email;

    try {
        if (!$conn->begin_transaction()) {
            throw new RuntimeException("Profile update failed.");
        }
        $transaction_active = true;

        $stmt = $conn->prepare(
            "SELECT user_id, full_name, student_id, email, contact_number, password,
                    auth_version, profile_image, gender, birth_year
             FROM users
             WHERE user_id = ?
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $locked_user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!is_array($locked_user)) {
            throw new RuntimeException("Unable to find your account.");
        }

        $normalized_email = strtolower(trim($email));
        $normalized_current_email = strtolower(trim((string) $locked_user["email"]));
        $email_changed = $normalized_email !== $normalized_current_email;
        $email_to_store = $email_changed ? $email : (string) $locked_user["email"];
        $current_contact_number = is_string($locked_user["contact_number"] ?? null)
            ? $locked_user["contact_number"]
            : null;
        $contact_number_changed = $contact_number !== $current_contact_number;

        if (($email_changed || $contact_number_changed) && $current_password === "") {
            throw new InvalidArgumentException(
                "Enter your current password to change your email address or contact number."
            );
        }

        if (
            ($email_changed || $contact_number_changed) &&
            (!is_string($locked_user["password"] ?? null) ||
                !password_verify($current_password, $locked_user["password"]))
        ) {
            throw new InvalidArgumentException("Your current password is incorrect.");
        }

        // Keep the existing friendly duplicate checks. The unique constraints
        // remain authoritative for races at update time.
        $stmt = $conn->prepare(
            "SELECT user_id
             FROM users
             WHERE email = ?
             AND user_id != ?
             LIMIT 1"
        );
        $stmt->bind_param("si", $email_to_store, $user_id);
        $stmt->execute();
        $email_in_use = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($email_in_use) {
            throw new InvalidArgumentException(
                "That email address is already being used by another account."
            );
        }

        $stmt = $conn->prepare(
            "SELECT user_id
             FROM users
             WHERE student_id = ?
             AND user_id != ?
             LIMIT 1"
        );
        $stmt->bind_param("si", $student_id, $user_id);
        $stmt->execute();
        $student_id_in_use = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($student_id_in_use) {
            throw new InvalidArgumentException(
                "That Student ID is already being used by another account."
            );
        }

        $auth_version_update = $email_changed
            ? ", auth_version = auth_version + 1"
            : "";

        if ($image_path !== null) {
            $stmt = $conn->prepare(
                "UPDATE users
                 SET full_name = ?, student_id = ?, email = ?, contact_number = ?,
                     profile_image = ?, gender = ?, birth_year = ?
                     {$auth_version_update}
                 WHERE user_id = ?"
            );
            $stmt->bind_param(
                "ssssssii",
                $full_name,
                $student_id,
                $email_to_store,
                $contact_number,
                $image_path,
                $gender,
                $birth_year,
                $user_id
            );
        } else {
            $stmt = $conn->prepare(
                "UPDATE users
                 SET full_name = ?, student_id = ?, email = ?, contact_number = ?,
                     gender = ?, birth_year = ?
                     {$auth_version_update}
                 WHERE user_id = ?"
            );
            $stmt->bind_param(
                "sssssii",
                $full_name,
                $student_id,
                $email_to_store,
                $contact_number,
                $gender,
                $birth_year,
                $user_id
            );
        }

        if (!$stmt->execute()) {
            $update_errno = $stmt->errno;
            $update_error = $stmt->error;
            $stmt->close();

            if ($update_errno === 1062) {
                $duplicate_message = stripos($update_error, "email") !== false
                    ? "That email address is already being used by another account."
                    : "That Student ID is already being used by another account.";
                throw new InvalidArgumentException($duplicate_message);
            }

            throw new RuntimeException("Profile update failed.");
        }
        $stmt->close();

        if ($email_changed) {
            $stmt = $conn->prepare(
                "DELETE FROM remember_tokens
                 WHERE user_id = ?"
            );
            $stmt->bind_param("i", $user_id);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException("Profile update failed.");
            }
            $stmt->close();

            $stmt = $conn->prepare(
                "SELECT auth_version
                 FROM users
                 WHERE user_id = ?
                 LIMIT 1"
            );
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $auth_version_row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $new_auth_version = is_array($auth_version_row)
                ? filter_var($auth_version_row["auth_version"] ?? null, FILTER_VALIDATE_INT, [
                    "options" => ["min_range" => 1],
                ])
                : false;

            if ($new_auth_version === false) {
                throw new RuntimeException("Profile update failed.");
            }
        }

        if (!$conn->commit()) {
            throw new RuntimeException("Profile update failed.");
        }
        $transaction_active = false;
    } catch (Throwable $exception) {
        if ($transaction_active) {
            $conn->rollback();
        }

        if ($new_uploaded_file !== null && file_exists($new_uploaded_file)) {
            unlink($new_uploaded_file);
        }

        throw $exception;
    }

    if ($image_path !== null && is_string($locked_user["profile_image"] ?? null)) {
        try {
            deleteStudentAvatar($locked_user["profile_image"]);
        } catch (Throwable $exception) {
            error_log('MindCheck previous avatar cleanup failed.');
        }
    }

    if ($email_changed) {
        clearRememberTokenCookie();
        regenerateMindcheckSessionId();
        $_SESSION["user_id"] = (int) $user_id;
        $_SESSION["full_name"] = $full_name;
        $_SESSION["email"] = $email_to_store;
        $_SESSION["auth_version"] = (int) $new_auth_version;
    }

    $updated_profile_fields = [];

    if ($full_name !== (string) ($locked_user["full_name"] ?? "")) {
        $updated_profile_fields[] = "full_name";
    }
    if ($student_id !== (string) ($locked_user["student_id"] ?? "")) {
        $updated_profile_fields[] = "student_id";
    }
    if ($email_changed) {
        $updated_profile_fields[] = "email";
    }
    if ($contact_number_changed) {
        $updated_profile_fields[] = "contact_number";
    }
    if ($gender !== ($locked_user["gender"] ?? null)) {
        $updated_profile_fields[] = "gender";
    }
    if ($birth_year !== (isset($locked_user["birth_year"])
        ? (int) $locked_user["birth_year"]
        : null)) {
        $updated_profile_fields[] = "birth_year";
    }

    $updated_picture = $image_path !== null;

    if ($updated_picture && count($updated_profile_fields) > 0) {
        $success_category = "picture_and_details";
    } elseif ($updated_picture) {
        $success_category = "picture";
    } elseif (count($updated_profile_fields) > 1) {
        $success_category = "details";
    } elseif (count($updated_profile_fields) === 1) {
        $success_category = $updated_profile_fields[0];
    } else {
        $success_category = "generic";
    }

    $_SESSION["edit_profile_success_category"] = $success_category;
    header("Location: edit_profile.php", true, 303);
    exit;
    } catch (InvalidArgumentException $exception) {
        $profile_error_message = $exception->getMessage();
    } catch (Throwable $exception) {
        error_log("MindCheck profile update failed.");
        $profile_error_message =
            "We couldn't update your profile right now. Please try again.";
    }

    if ($profile_error_message !== null) {
        if (isset($full_name) && is_string($full_name)) {
            $user["full_name"] = $full_name;
        }
        if (isset($student_id) && is_string($student_id)) {
            $user["student_id"] = $student_id;
        }
        if (isset($email) && is_string($email)) {
            $user["email"] = $email;
        }
        if (isset($contact_number_input) && is_string($contact_number_input)) {
            $user["contact_number"] = $contact_number_input;
        }
        if (isset($gender_input) && is_string($gender_input)) {
            $user["gender"] = $gender_input === "" ? null : $gender_input;
        }
        if (isset($birth_year_input) && is_string($birth_year_input)) {
            $user["birth_year"] = $birth_year_input === "" ? null : $birth_year_input;
        }
    }
}

$profile_success_message = match ($profile_success_category) {
    "picture" => "Profile picture updated successfully.",
    "full_name" => "Full name updated successfully.",
    "email" => "Email updated successfully.",
    "contact_number" => "Contact number updated successfully.",
    "student_id" => "Student ID updated successfully.",
    "gender" => "Gender updated successfully.",
    "birth_year" => "Birth year updated successfully.",
    "details" => "Your profile details have been updated successfully.",
    "picture_and_details" => "Your profile picture and profile details have been updated successfully.",
    "generic" => "Profile updated successfully.",
    default => null
};

$profile_notifications = [];
if ($profile_error_message !== null) {
    $profile_notifications[] = [
        "type" => "error",
        "message" => $profile_error_message,
    ];
} elseif ($profile_success_message !== null) {
    $profile_notifications[] = [
        "type" => "success",
        "message" => $profile_success_message,
    ];
}


?>

<!DOCTYPE html>
<html lang="en">

<head>
<link rel="icon" href="../assets/favicon/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="../assets/favicon/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="../assets/favicon/favicon-16x16.png">
<link rel="apple-touch-icon" sizes="180x180" href="../assets/favicon/apple-touch-icon.png">
<link rel="manifest" href="../assets/favicon/site.webmanifest">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Profile | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/student-feedback.css">
    <link rel="stylesheet" href="../assets/css/edit_profile.css">
    <link rel="stylesheet" href="../assets/css/student-navbar.css">
    <link rel="stylesheet" href="../assets/css/mindcheck-toast.css">

</head>

<body>

<?php
$profile_image = $user["profile_image"];
$studentNavActive = "profile";
$studentNavAuthBase = "";
$studentNavRootBase = "../";
require __DIR__ . "/includes/student_navbar.php";
?>

    <main class="profile-container">


        <p class="section-tag">
            🌿 Personalize your space
        </p>


        <h1>
            Edit Profile
        </h1>


        <section class="profile-card">

    <!-- PROFILE AVATAR -->

    <div class="profile-avatar">

        <?php if (!empty($user["profile_image"])): ?>

            <img
                src="avatar.php"
                alt="Profile Avatar">

        <?php else: ?>

            🌱

        <?php endif; ?>

    </div>


    <h2>
        <?php echo htmlspecialchars($user["full_name"]); ?>
    </h2>

    <p class="profile-role">
        Personalize your MindCheck profile
    </p>


    <!-- PROFILE FORM -->

    <form
        id="editProfileForm"
        action="edit_profile.php"
        method="POST"
        enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($edit_profile_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">


        <!-- ==========================
             PROFILE IMAGE
        ========================== -->

        <div class="profile-form-group">

            <label for="profile_image">
                Profile Picture
            </label>

            <input
                type="file"
                id="profile_image"
                name="profile_image"
                accept=".jpg,.jpeg,.png,.webp">

            <small>
                JPG, PNG, or WEBP. Maximum 5MB.
            </small>

        </div>

        <div class="profile-form-group">

            <label for="gender">
                Gender <span class="optional-label">Optional</span>
            </label>

            <select id="gender" name="gender">
                <option value="">Select an option</option>
                <?php foreach ($allowed_genders as $gender_option): ?>
                    <option
                        value="<?php echo htmlspecialchars($gender_option, ENT_QUOTES, 'UTF-8'); ?>"
                        <?php echo ($user["gender"] ?? "") === $gender_option ? "selected" : ""; ?>>
                        <?php echo htmlspecialchars($gender_option, ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <small>
                Optional. You can change or clear this later.
            </small>

        </div>

        <div class="profile-form-group">

            <label for="birth_year">
                Birth Year <span class="optional-label">Optional</span>
            </label>

            <input
                type="text"
                id="birth_year"
                name="birth_year"
                value="<?php echo htmlspecialchars((string) ($user["birth_year"] ?? ""), ENT_QUOTES, 'UTF-8'); ?>"
                inputmode="numeric"
                pattern="[0-9]{4}"
                maxlength="4"
                placeholder="<?php echo $minimum_birth_year; ?>–<?php echo $maximum_birth_year; ?>">

            <small>
                Enter a year from <?php echo $minimum_birth_year; ?> to <?php echo $maximum_birth_year; ?>, or leave blank.
            </small>

        </div>


        <!-- ==========================
             FULL NAME
        ========================== -->

        <div class="profile-form-group">

            <label for="full_name">
                Full Name
            </label>

            <input
                type="text"
                id="full_name"
                name="full_name"
                value="<?php echo htmlspecialchars($user["full_name"]); ?>"
                maxlength="100"
                required>

        </div>


        <!-- ==========================
             STUDENT ID
        ========================== -->

        <div class="profile-form-group">

            <label for="student_id">
                Student ID
            </label>

            <input
                type="text"
                id="student_id"
                name="student_id"
                value="<?php echo htmlspecialchars($user["student_id"]); ?>"
                maxlength="30"
                required>

        </div>


        <div class="profile-form-group">

            <label for="contact_number">
                Contact Number <span class="optional-label">Optional</span>
            </label>

            <input
                type="text"
                id="contact_number"
                name="contact_number"
                value="<?php echo htmlspecialchars((string) ($user["contact_number"] ?? ""), ENT_QUOTES, 'UTF-8'); ?>"
                inputmode="tel"
                autocomplete="tel"
                maxlength="13"
                pattern="(?:09[0-9]{9}|\+639[0-9]{9})"
                placeholder="09XXXXXXXXX or +639XXXXXXXXX"
                aria-describedby="contact-number-help">

            <small id="contact-number-help">
                Optional. Enter 09XXXXXXXXX or +639XXXXXXXXX. Clear this field to remove your number.
            </small>

        </div>


        <!-- ==========================
             EMAIL
        ========================== -->

        <div class="profile-form-group">

            <label for="email">
                Email
            </label>

            <input
                type="email"
                id="email"
                name="email"
                value="<?php echo htmlspecialchars($user["email"]); ?>"
                maxlength="100"
                required>

            <small>
                Make sure you enter an email address you can access.
            </small>

        </div>

        <div class="profile-form-group">

            <label for="current_password">
                Current Password
            </label>

            <input
                type="password"
                id="current_password"
                name="current_password"
                autocomplete="current-password">

            <small>
                Required when changing your email address or contact number.
            </small>

        </div>


        <!-- ==========================
             BUTTONS
        ========================== -->

        <p
            id="profileNoChangesStatus"
            class="profile-no-changes-status"
            role="status"
            aria-live="polite"
            tabindex="-1"
            hidden>
            No changes to save. Everything is already up to date.
        </p>

        <div class="profile-actions">

            <a
                href="profile.php"
                class="cancel-profile-btn">
                Cancel
            </a>
 <a
        href="account_security/security.php"
        class="security-profile-btn">
        🔐 Account Security
    </a>
            <button
                type="submit"
                class="edit-profile-btn">
                Save Changes
            </button>

        </div>

    </form>

</section>

    </main>

    <dialog
        id="profileReviewDialog"
        class="student-feedback-dialog profile-review-dialog"
        aria-labelledby="profileReviewTitle"
        aria-describedby="profileReviewDescription">
        <div class="student-feedback-dialog__content profile-review-dialog__content">
            <p class="student-feedback-dialog__eyebrow profile-review-dialog__eyebrow">Before you save</p>
            <h2 id="profileReviewTitle">Review your changes</h2>
            <p id="profileReviewDescription" class="profile-review-dialog__description">
                Check that your updated profile details look right.
            </p>

            <dl id="profileReviewList" class="profile-review-list"></dl>

            <p id="profileImageReviewNote" class="profile-review-image-note" hidden>
                A new profile picture is selected and will be uploaded.
            </p>

            <p id="profileEmailReviewWarning" class="profile-review-warning" hidden>
                Make sure you entered an email address you can access.
            </p>
        </div>

        <div class="student-feedback-dialog__actions">
            <button type="button" class="student-feedback-button student-feedback-button--cancel" data-profile-review-cancel>
                Cancel
            </button>
            <button type="button" class="student-feedback-button student-feedback-button--primary" data-profile-review-confirm>
                Confirm Changes
            </button>
        </div>
    </dialog>

    <?php renderMindCheckToasts($profile_notifications); ?>

    <script src="../assets/js/student-navbar.js"></script>
    <script src="../assets/js/edit_profile.js"></script>
    <script src="../assets/js/mindcheck-toast.js"></script>

</body>

</html>
