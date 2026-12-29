// 1. Mobile navigation menu
var navToggle = document.getElementById('navToggle');
var navLinks = document.getElementById('navLinks');

if (navToggle && navLinks) {
    navToggle.onclick = function () {
        navLinks.classList.toggle('open');
    };
}

// 2. Light / Dark theme button
var themeBtn = document.getElementById('themeToggle');
var moonIcon = document.getElementById('moonIcon');
var sunIcon = document.getElementById('sunIcon');

function showThemeIcon() {
    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    if (moonIcon && sunIcon) {
        if (isDark) {
            moonIcon.style.display = 'none';
            sunIcon.style.display = 'inline';
        } else {
            moonIcon.style.display = 'inline';
            sunIcon.style.display = 'none';
        }
    }
    if (themeBtn) {
        themeBtn.title = isDark ? 'Switch to light mode' : 'Switch to dark mode';
    }
}

showThemeIcon();

if (themeBtn) {
    themeBtn.onclick = function () {
        var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        if (isDark) {
            document.documentElement.removeAttribute('data-theme');
            localStorage.setItem('hidase_theme', 'light');
        } else {
            document.documentElement.setAttribute('data-theme', 'dark');
            localStorage.setItem('hidase_theme', 'dark');
        }
        showThemeIcon();
    };
}

// 3. Booking price calculator (on car details page)
var startInput = document.getElementById('start_date');
var endInput = document.getElementById('end_date');
var rateInput = document.getElementById('daily_rate');
var totalText = document.getElementById('estimated_total');

function updateTotal() {
    if (!startInput || !endInput || !rateInput || !totalText) {
        return;
    }

    if (startInput.value !== '' && endInput.value !== '') {
        var startDate = new Date(startInput.value);
        var endDate = new Date(endInput.value);
        var rate = parseFloat(rateInput.value);

        if (endDate > startDate && rate > 0) {
            var diffMs = endDate - startDate;
            var days = Math.round(diffMs / 86400000);
            var total = days * rate;
            var label = days === 1 ? ' day)' : ' days)';
            totalText.textContent = 'ETB ' + total.toFixed(2) + ' (' + days + label;
            return;
        }
    }

    totalText.textContent = 'ETB 0.00';
}

if (startInput && endInput) {
    startInput.onchange = function () {
        if (startInput.value !== '') {
            endInput.min = startInput.value;
        }
        updateTotal();
    };
    endInput.onchange = updateTotal;
    updateTotal();
}

// 4. Show or hide damage form fields on return inspection
var damageCheck = document.getElementById('has_damage');
var damageFields = document.getElementById('damage_fields');

if (damageCheck && damageFields) {
    damageCheck.onchange = function () {
        if (damageCheck.checked) {
            damageFields.style.display = 'block';
        } else {
            damageFields.style.display = 'none';
        }
    };
}

// 5. Show or hide password checkbox (on login pages)
var showPasswordCheck = document.getElementById('show_password');
var passwordInput = document.getElementById('password');

if (showPasswordCheck && passwordInput) {
    showPasswordCheck.onchange = function () {
        if (showPasswordCheck.checked) {
            passwordInput.type = 'text';
        } else {
            passwordInput.type = 'password';
        }
    };
}

// 6. Live image preview when picking or resetting a car photo
var imageInput = document.getElementById('image_input');
var imagePreview = document.getElementById('image_preview');
var previewNote = document.getElementById('preview_note');
var resetImageCheck = document.getElementById('reset_image');

if (imageInput && imagePreview) {
    imageInput.onchange = function () {
        if (imageInput.files && imageInput.files[0]) {
            if (resetImageCheck) {
                resetImageCheck.checked = false;
            }
            imagePreview.src = URL.createObjectURL(imageInput.files[0]);
            if (previewNote) {
                previewNote.textContent = 'New preview: ' + imageInput.files[0].name;
            }
        }
    };
}

if (resetImageCheck && imagePreview) {
    resetImageCheck.onchange = function () {
        if (resetImageCheck.checked) {
            if (imageInput) {
                imageInput.value = '';
            }
            imagePreview.src = imagePreview.getAttribute('data-placeholder');
            if (previewNote) {
                previewNote.textContent = 'Will reset to default placeholder image';
            }
        } else {
            imagePreview.src = imagePreview.getAttribute('data-original');
            if (previewNote) {
                previewNote.textContent = 'Current photo';
            }
        }
    };
}

// 7. Simple confirmation popup for buttons with data-confirm
var confirmButtons = document.querySelectorAll('[data-confirm]');
for (var i = 0; i < confirmButtons.length; i++) {
    confirmButtons[i].onclick = function () {
        var message = this.getAttribute('data-confirm');
        return confirm(message);
    };
}
