<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../database/connection.php";

$user_id = $_SESSION["user_id"];


// ==========================
// HANDLE PROFILE UPDATE
// ==========================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $student_id = trim($_POST["student_id"] ?? "");
    $email = trim($_POST["email"] ?? "");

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
                 profile_image = ?
             WHERE user_id = ?"
        );

        $stmt->bind_param(
            "ssssi",
            $full_name,
            $student_id,
            $email,
            $image_path,
            $user_id
        );

    } else {

        $stmt = $conn->prepare(
            "UPDATE users
             SET full_name = ?,
                 student_id = ?,
                 email = ?
             WHERE user_id = ?"
        );

        $stmt->bind_param(
            "sssi",
            $full_name,
            $student_id,
            $email,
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
        profile_image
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

</head>

<body>

    <main class="profile-container">

        <a href="profile.php" class="back-dashboard">
            ← Back to Profile
        </a>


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

</body>

</html>