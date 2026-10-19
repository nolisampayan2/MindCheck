const editProfileForm = document.getElementById("editProfileForm");
const profileReviewDialog = document.getElementById("profileReviewDialog");
const profileNoChangesStatus = document.getElementById("profileNoChangesStatus");

if (editProfileForm && profileReviewDialog && profileNoChangesStatus) {
    const reviewList = document.getElementById("profileReviewList");
    const imageReviewNote = document.getElementById("profileImageReviewNote");
    const emailWarning = document.getElementById("profileEmailReviewWarning");
    const cancelButton = profileReviewDialog.querySelector("[data-profile-review-cancel]");
    const confirmButton = profileReviewDialog.querySelector("[data-profile-review-confirm]");
    const profileImageInput = document.getElementById("profile_image");
    let confirmedSubmission = false;
    let lastSubmitter = null;

    const reviewFields = [
        { id: "full_name", label: "Full Name", normalize: value => value.trim() },
        { id: "gender", label: "Gender", normalize: value => value },
        { id: "birth_year", label: "Birth Year", normalize: value => value.trim() },
        { id: "student_id", label: "Student ID", normalize: value => value.trim() },
        { id: "email", label: "Email", normalize: value => value.trim() },
        { id: "contact_number", label: "Contact Number", normalize: value => value.trim() }
    ].map(field => {
        const control = document.getElementById(field.id);

        return {
            ...field,
            control,
            originalValue: field.normalize(control?.value ?? "")
        };
    });

    const displayValue = value => value === "" ? "Not provided" : value;

    const addReviewItem = change => {
        const wrapper = document.createElement("div");
        const label = document.createElement("dt");
        const values = document.createElement("dd");
        const oldValue = document.createElement("span");
        const arrow = document.createElement("span");
        const newValue = document.createElement("span");

        wrapper.className = "profile-review-item";
        label.textContent = change.label;
        oldValue.className = "profile-review-value profile-review-value--old";
        oldValue.textContent = displayValue(change.oldValue);
        arrow.className = "profile-review-arrow";
        arrow.setAttribute("aria-hidden", "true");
        arrow.textContent = "→";
        newValue.className = "profile-review-value profile-review-value--new";
        newValue.textContent = displayValue(change.newValue);

        values.append(oldValue, arrow, newValue);
        wrapper.append(label, values);
        reviewList.append(wrapper);
    };

    const closeOnBackdrop = (dialog, event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    };

    editProfileForm.addEventListener("submit", event => {
        if (confirmedSubmission) {
            return;
        }

        event.preventDefault();
        lastSubmitter = event.submitter;
        reviewList.replaceChildren();

        const changes = reviewFields.flatMap(field => {
            const currentValue = field.normalize(field.control?.value ?? "");

            return currentValue === field.originalValue
                ? []
                : [{
                    label: field.label,
                    oldValue: field.originalValue,
                    newValue: currentValue,
                    id: field.id
                }];
        });
        const hasNewProfileImage = (profileImageInput?.files?.length ?? 0) > 0;

        if (changes.length === 0 && !hasNewProfileImage) {
            profileNoChangesStatus.hidden = false;
            profileNoChangesStatus.scrollIntoView({
                behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches
                    ? "auto"
                    : "smooth",
                block: "center"
            });
            profileNoChangesStatus.focus({ preventScroll: true });
            return;
        }

        profileNoChangesStatus.hidden = true;
        changes.forEach(addReviewItem);
        imageReviewNote.hidden = !hasNewProfileImage;
        emailWarning.hidden = !changes.some(change => change.id === "email");
        profileReviewDialog.showModal();
    });

    cancelButton.addEventListener("click", () => profileReviewDialog.close());

    confirmButton.addEventListener("click", () => {
        confirmedSubmission = true;
        profileReviewDialog.close();
        editProfileForm.requestSubmit();
    });

    profileReviewDialog.addEventListener("click", event => {
        closeOnBackdrop(profileReviewDialog, event);
    });

    editProfileForm.addEventListener("input", () => {
        profileNoChangesStatus.hidden = true;
    });

    editProfileForm.addEventListener("change", () => {
        profileNoChangesStatus.hidden = true;
    });

    profileReviewDialog.addEventListener("close", () => {
        if (!confirmedSubmission) {
            lastSubmitter?.focus();
        }
    });
}
