(function () {
    function initializePasswordToggles() {
        var toggles = document.querySelectorAll('[data-password-toggle]');

        Array.prototype.forEach.call(toggles, function (toggle) {
            var input = document.getElementById(toggle.getAttribute('data-password-toggle'));
            if (!input) {
                return;
            }

            var label = toggle.getAttribute('data-password-label') || 'password';

            function setVisible(visible) {
                input.type = visible ? 'text' : 'password';
                toggle.classList.toggle('is-visible', visible);
                toggle.setAttribute('aria-pressed', visible ? 'true' : 'false');
                toggle.setAttribute('aria-label', visible ? 'Release to hide ' + label : 'Hold to show ' + label);
            }

            toggle.addEventListener('pointerdown', function (event) {
                if (event.button !== 0) {
                    return;
                }
                event.preventDefault();
                setVisible(true);
                if (typeof toggle.setPointerCapture === 'function') {
                    toggle.setPointerCapture(event.pointerId);
                }
            });
            toggle.addEventListener('pointerup', function () { setVisible(false); });
            toggle.addEventListener('pointercancel', function () { setVisible(false); });
            toggle.addEventListener('lostpointercapture', function () { setVisible(false); });
            toggle.addEventListener('pointerleave', function (event) {
                if (typeof toggle.hasPointerCapture !== 'function' || !toggle.hasPointerCapture(event.pointerId)) {
                    setVisible(false);
                }
            });
            toggle.addEventListener('keydown', function (event) {
                if (event.key === ' ' || event.key === 'Enter') {
                    event.preventDefault();
                    setVisible(true);
                }
            });
            toggle.addEventListener('keyup', function (event) {
                if (event.key === ' ' || event.key === 'Enter') {
                    setVisible(false);
                }
            });
            toggle.addEventListener('blur', function () { setVisible(false); });
            setVisible(false);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializePasswordToggles);
    } else {
        initializePasswordToggles();
    }
})();
