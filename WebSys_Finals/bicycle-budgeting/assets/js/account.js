(function () {
    function init() {
        var pictureInput = document.getElementById('profile_picture');
        var picturePreview = document.getElementById('profilePicturePreview');
        var picturePlaceholder = document.getElementById('profilePicturePlaceholder');
        var pictureFeedback = document.getElementById('profilePictureFeedback');

        if (pictureInput && picturePreview && picturePlaceholder && pictureFeedback) {
            pictureInput.addEventListener('change', function () {
                var file = pictureInput.files && pictureInput.files.length ? pictureInput.files[0] : null;
                pictureFeedback.textContent = '';

                if (!file) {
                    return;
                }

                if (file.type !== 'image/jpeg' && file.type !== 'image/png') {
                    pictureInput.value = '';
                    pictureFeedback.textContent = 'Choose a JPG or PNG image.';
                    return;
                }

                if (file.size > 2 * 1024 * 1024) {
                    pictureInput.value = '';
                    pictureFeedback.textContent = 'The image must not exceed 2 MB.';
                    return;
                }

                var reader = new FileReader();
                reader.onload = function () {
                    if (!pictureInput.files || pictureInput.files[0] !== file) {
                        return;
                    }
                    if (typeof reader.result !== 'string') {
                        pictureFeedback.textContent = 'The image preview could not be loaded.';
                        return;
                    }

                    var imageCheck = new Image();
                    imageCheck.onload = function () {
                        if (!pictureInput.files || pictureInput.files[0] !== file) {
                            return;
                        }
                        picturePreview.src = reader.result;
                        picturePreview.hidden = false;
                        picturePlaceholder.hidden = true;
                        pictureFeedback.textContent = 'Preview updated. Save to apply this picture.';
                    };
                    imageCheck.onerror = function () {
                        if (!pictureInput.files || pictureInput.files[0] !== file) {
                            return;
                        }
                        pictureInput.value = '';
                        pictureFeedback.textContent = 'The selected file is not a valid JPG or PNG image.';
                    };
                    imageCheck.src = reader.result;
                };
                reader.onerror = function () {
                    if (!pictureInput.files || pictureInput.files[0] !== file) {
                        return;
                    }
                    pictureInput.value = '';
                    pictureFeedback.textContent = 'The image preview could not be loaded. Please try another file.';
                };
                reader.readAsDataURL(file);
            });
        }

        var passwordToggles = document.querySelectorAll('[data-password-toggle]');
        Array.prototype.forEach.call(passwordToggles, function (toggle) {
            toggle.addEventListener('click', function () {
                var inputId = toggle.getAttribute('data-password-toggle');
                var input = document.getElementById(inputId);
                if (!input) {
                    return;
                }

                var shouldShow = input.type === 'password';
                input.type = shouldShow ? 'text' : 'password';
                toggle.textContent = shouldShow ? 'Hide' : 'Show';
                toggle.setAttribute('aria-pressed', shouldShow ? 'true' : 'false');
                toggle.setAttribute('aria-label', (shouldShow ? 'Hide ' : 'Show ') + toggle.getAttribute('data-password-label'));
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
