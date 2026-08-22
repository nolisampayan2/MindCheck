<?php

require_once __DIR__ . "/includes/auth_bootstrap.php";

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
// HANDLE PROFILE UPDATE
// ==========================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submitted_csrf_token = $_POST["csrf_token"] ?? null;

    if (
        !is_string($submitted_csrf_token) ||
        !hash_equals($edit_profile_csrf_token, $submitted_csrf_token)
    ) {
        http_response_code(403);
        exit("The profile update request could not be completed.");
    }

    $full_name = trim($_POST["full_name"] ?? "");
    $student_id = trim($_POST["student_id"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $gender_input = is_string($_POST["gender"] ?? null)
        ? trim($_POST["gender"])
        : "";
    $birth_year_input = is_string($_POST["birth_year"] ?? null)
        ? trim($_POST["birth_year"])
        : "";

    $gender = null;
    $birth_year = null;

    // ==========================
    // BASIC VALIDATION
    // ==========================

    if ($full_name === "") {
        die("Full name cannot be empty.");
    }

    if ($student_id === "") {
        die("Student ID cannot be empty.");
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        die("Please enter a valid email address.");
    }

    if ($gender_input !== "") {
        if (!in_array($gender_input, $allowed_genders, true)) {
            die("Please select a valid gender option.");
        }

        $gender = $gender_input;
    }

    if ($birth_year_input !== "") {
        if (preg_match('/^\d{4}$/D', $birth_year_input) !== 1) {
            die("Birth year must contain exactly four digits.");
        }

        $birth_year = (int) $birth_year_input;

        if ($birth_year < $minimum_birth_year || $birth_year > $maximum_birth_year) {
            die("Birth year must be between {$minimum_birth_year} and {$maximum_birth_year}.");
        }
    }


    // ==========================
    // CHECK EMAIL DUPLICATE
    // ==========================

    $stmt = $conn->prepare(
        "SELECT user_id
         FROM users
         WHERE email = ?
         AND user_id != ?
         LIMIT 1"
    );

    $stmt->bind_param(
        "si",
        $email,
        $user_id
    );

    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows > 0) {

        $stmt->close();

        die("That email address is already being used by another account.");

    }

    $stmt->close();


    // ==========================
    // CHECK STUDENT ID DUPLICATE
    // ==========================

    $stmt = $conn->prepare(
        "SELECT user_id
         FROM users
         WHERE student_id = ?
         AND user_id != ?
         LIMIT 1"
    );

    $stmt->bind_param(
        "si",
        $student_id,
        $user_id
    );

    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows > 0) {

        $stmt->close();

        die("That Student ID is already being used by another account.");

    }

    $stmt->close();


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
            die("There was a problem uploading the image.");
        }

        $file = $_FILES["profile_image"];

        $file_tmp = $file["tmp_name"];
        $file_size = $file["size"];

        // ==========================
        // FILE SIZE LIMIT
        // ==========================

        if ($file_size > 5 * 1024 * 1024) {
            die("Image is too large. Maximum size is 5MB.");
        }


        // ==========================
        // CHECK IMAGE TYPE
        // ==========================

        $allowed_types = [
            "image/jpeg" => "jpg",
            "image/png"  => "png",
            "image/webp" => "webp"
        ];

        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        $mime_type = finfo_file(
            $finfo,
            $file_tmp
        );

        finfo_close($finfo);


        if (!isset($allowed_types[$mime_type])) {
            die("Invalid image type. Please use JPG, PNG, or WEBP.");
        }


        // ==========================
        // CREATE UNIQUE FILE NAME
        // ==========================

        $extension = $allowed_types[$mime_type];

        $new_file_name =
            "avatar_" .
            $user_id .
            "_" .
            time() .
            "." .
            $extension;


        // ==========================
        // UPLOAD LOCATION
        // ==========================

        $upload_dir =
            __DIR__ . "/../assets/uploads/";

        $upload_path =
            $upload_dir . $new_file_name;


        // ==========================
        // MOVE IMAGE
        // ==========================

        if (!move_uploaded_file($file_tmp, $upload_path)) {
            die("Failed to upload the image.");
        }


        $image_path =
            "assets/uploads/" . $new_file_name;

        $new_uploaded_file = $upload_path;
    }


    // ==========================
    // UPDATE PROFILE
    // ==========================

    if ($image_path !== null) {

        $stmt = $conn->prepare(
            "UPDATE users
             SET full_name = ?,
                 student_id = ?,
                 email = ?,
                 profile_image = ?,
                 gender = ?,
                 birth_year = ?
             WHERE user_id = ?"
        );

        $stmt->bind_param(
            "sssssii",
            $full_name,
            $student_id,
            $email,
            $image_path,
            $gender,
            $birth_year,
            $user_id
        );

    } else {

        $stmt = $conn->prepare(
            "UPDATE users
             SET full_name = ?,
                 student_id = ?,
                 email = ?,
                 gender = ?,
                 birth_year = ?
             WHERE user_id = ?"
        );

        $stmt->bind_param(
            "ssssii",
            $full_name,
            $student_id,
            $email,
            $gender,
            $birth_year,
            $user_id
        );
    }


    // ==========================
    // SAVE
    // ==========================

    if ($stmt->execute()) {

        $stmt->close();

        echo "<script>
                alert('Profile updated successfully! 🌱');
                window.location.href = 'profile.php';
              </script>";

        exit;

    } else {

        // Remove newly uploaded file if database update failed
        if ($new_uploaded_file !== null && file_exists($new_uploaded_file)) {
            unlink($new_uploaded_file);
        }

        $stmt->close();

        die("Profile update failed.");
    }
}


// ==========================
// GET USER DATA
// ==========================

$stmt = $conn->prepare(
    "SELECT
        full_name,
        student_id,
        email,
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

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Profile | MindCheck</title>

    <link rel="stylesheet" href="../assets/css/edit_profile.css">
    <link rel="stylesheet" href="../assets/css/student-navbar.css">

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
                src="../<?php echo htmlspecialchars($user["profile_image"]); ?>"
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


        <!-- ==========================
             BUTTONS
        ========================== -->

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

    <script src="../assets/js/student-navbar.js"></script>

</body>

</html>
