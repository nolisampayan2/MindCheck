<?php

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once "../database/connection.php";

$user_id = $_SESSION["user_id"];


// ==========================
// HANDLE AVATAR UPLOAD
// ==========================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        isset($_FILES["profile_image"]) &&
        $_FILES["profile_image"]["error"] === 0
    ) {

        $file = $_FILES["profile_image"];

        $file_name = $file["name"];
        $file_tmp = $file["tmp_name"];
        $file_size = $file["size"];

        $file_extension = strtolower(
            pathinfo($file_name, PATHINFO_EXTENSION)
        );


        // ==========================
        // ALLOWED FILE TYPES
        // ==========================

        $allowed_extensions = [
            "jpg",
            "jpeg",
            "png",
            "webp"
        ];

        if (!in_array($file_extension, $allowed_extensions)) {

            die("Invalid image type.");

        }


        // ==========================
        // FILE SIZE LIMIT
        // ==========================

        if ($file_size > 5 * 1024 * 1024) {

            die("Image is too large. Maximum size is 5MB.");

        }


        // ==========================
        // CREATE UNIQUE FILE NAME
        // ==========================

        $new_file_name =
            "avatar_" . $user_id . "_" . time() . "." . $file_extension;


        // ==========================
        // UPLOAD LOCATION
        // ==========================

        $upload_dir = __DIR__ . "/../assets/uploads/";

        $upload_path = $upload_dir . $new_file_name;


        // ==========================
        // MOVE IMAGE
        // ==========================

        if (move_uploaded_file($file_tmp, $upload_path)) {


            // ==========================
            // SAVE PATH IN DATABASE
            // ==========================

            $image_path =
                "assets/uploads/" . $new_file_name;


            $stmt = $conn->prepare(
                "UPDATE users
                 SET profile_image = ?
                 WHERE user_id = ?"
            );

            $stmt->bind_param(
                "si",
                $image_path,
                $user_id
            );


            if ($stmt->execute()) {

                echo "<script>
                        alert('Profile picture updated successfully! 🌱');
                        window.location.href = 'profile.php';
                      </script>";

                exit;

            } else {

                echo "Database update failed.";

            }

            $stmt->close();

        } else {

            echo "Failed to upload image.";

        }

    }

}


// ==========================
// GET USER DATA
// ==========================

$stmt = $conn->prepare(
    "SELECT full_name, profile_image
     FROM users
     WHERE user_id = ?"
);

$stmt->bind_param("i", $user_id);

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

    <link rel="stylesheet" href="../assets/css/profile.css">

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


            <!-- USER NAME -->

            <h2>
                <?php echo htmlspecialchars($user["full_name"]); ?>
            </h2>


            <p class="profile-role">
                Choose your profile picture
            </p>


            <!-- UPLOAD FORM -->

            <form
                action="edit_profile.php"
                method="POST"
                enctype="multipart/form-data">


                <input
                    type="file"
                    name="profile_image"
                    accept=".jpg,.jpeg,.png,.webp"
                    required>


                <br><br>


                <button type="submit">
                    Save Profile Picture
                </button>


            </form>


        </section>

    </main>

</body>

</html>