document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-current-year]').forEach(element => {
        element.textContent = new Date().getFullYear();
    });

    const animatedElements = document.querySelectorAll('[data-animation]');

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add(entry.target.dataset.animation);
                    observer.unobserve(entry.target);
                }
            });
        }, {
            threshold: 0.1,
            rootMargin: '50px'
        });

        animatedElements.forEach(element => {
            element.classList.add('animate');
            observer.observe(element);
        });
    } else {
        animatedElements.forEach(element => {
            element.classList.add(element.dataset.animation);
        });
    }

    const header = document.querySelector('header');
    const applyHeaderSolid = () => {
        if (!header) return;
        header.classList.toggle('header--solid', window.scrollY > 40);
    };
    applyHeaderSolid();
    window.addEventListener('scroll', applyHeaderSolid, { passive: true });

    const hero = document.querySelector('.hero');
    const slides = hero ? hero.querySelectorAll('.slide') : [];
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let slideIndex = 0;
    let slideTimer;

    const stopSlideshow = () => window.clearInterval(slideTimer);
    const startSlideshow = () => {
        if (slides.length <= 1 || reduceMotion || document.hidden) return;
        stopSlideshow();
        slideTimer = window.setInterval(() => {
            slides[slideIndex].classList.remove('is-active');
            slideIndex = (slideIndex + 1) % slides.length;
            slides[slideIndex].classList.add('is-active');
        }, 4500);
    };

    if (slides.length > 1 && !reduceMotion) {
        startSlideshow();
        hero.addEventListener('mouseenter', stopSlideshow);
        hero.addEventListener('mouseleave', startSlideshow);
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) stopSlideshow();
            else startSlideshow();
        });
    }

    const toggle = document.querySelector('.nav-toggle');
    const nav = document.getElementById('primary-navigation');
    if (toggle && nav) {
        const setNavOpen = (isOpen, restoreFocus) => {
            nav.classList.toggle('active', isOpen);
            document.body.classList.toggle('nav-open', isOpen);
            toggle.setAttribute('aria-expanded', String(isOpen));
            toggle.setAttribute('aria-label', isOpen ? 'Close navigation menu' : 'Open navigation menu');
            if (restoreFocus) toggle.focus();
        };

        toggle.addEventListener('click', () => {
            setNavOpen(toggle.getAttribute('aria-expanded') !== 'true');
        });
        nav.querySelectorAll('a').forEach(link => {
            link.addEventListener('click', () => setNavOpen(false));
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
                setNavOpen(false, true);
            }
        });

        const desktopNav = window.matchMedia('(min-width: 761px)');
        const closeOnDesktop = event => {
            if (event.matches) setNavOpen(false);
        };
        if (desktopNav.addEventListener) {
            desktopNav.addEventListener('change', closeOnDesktop);
        } else {
            desktopNav.addListener(closeOnDesktop);
        }
    }

    // ============================================================
    // Toast notification system
    // ============================================================
    const ICONS = {
        success: '&#10003;',
        error: '&#10007;',
        warning: '&#9888;',
        info: '&#128205;'
    };

    function showToast(message, type = 'info', duration = 5000) {
        const container = document.querySelector('.toast-container');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `toast toast--${type}`;
        toast.setAttribute('role', 'alert');
        toast.innerHTML = `
            <span class="toast-icon" aria-hidden="true">${ICONS[type] || ICONS.info}</span>
            <div class="toast-body">
                <p class="toast-message">${message}</p>
            </div>
        `;

        container.appendChild(toast);

        // Force reflow to trigger animation
        toast.offsetHeight;

        const removeToast = () => {
            toast.classList.add('toast--exit');
            toast.addEventListener('animationend', () => {
                if (toast.parentNode === container) {
                    container.removeChild(toast);
                }
            }, { once: true });
        };

        const timer = setTimeout(removeToast, duration);

        // Hover to pause dismissal
        toast.addEventListener('mouseenter', () => clearTimeout(timer));
        toast.addEventListener('mouseleave', () => {
            const remaining = Math.max(1500, duration / 2);
            const newTimer = setTimeout(removeToast, remaining);
            toast.addEventListener('mouseenter', () => clearTimeout(newTimer), { once: true });
        }, { once: true });
    }

    // Expose globally
    window.showToast = showToast;

    // ============================================================
    // Button loading state helper
    // ============================================================
    function setButtonLoading(button, isLoading, loadingText) {
        if (!button) return;
        if (isLoading) {
            button.classList.add('btn--loading');
            button.setAttribute('aria-busy', 'true');
            const originalText = button.dataset.originalText;
            if (originalText === undefined) {
                button.dataset.originalText = button.innerHTML;
                button.innerHTML = `<span class="btn-loading-text">${loadingText || 'Processing...'}</span>`;
            }
            button.disabled = true;
        } else {
            button.classList.remove('btn--loading');
            button.setAttribute('aria-busy', 'false');
            if (button.dataset.originalText !== undefined) {
                button.innerHTML = button.dataset.originalText;
                delete button.dataset.originalText;
            }
            button.disabled = false;
        }
    }
    window.setButtonLoading = setButtonLoading;

    // ============================================================
    // Copy-to-clipboard with toast feedback
    // ============================================================
    document.addEventListener('click', event => {
        const copyBtn = event.target.closest('[data-copy]');
        if (!copyBtn) return;
        event.preventDefault();

        const text = copyBtn.getAttribute('data-copy');
        if (!text) return;

        navigator.clipboard.writeText(text).then(() => {
            const originalHTML = copyBtn.innerHTML;
            copyBtn.innerHTML = '&#10003; Copied!';
            copyBtn.classList.add('btn--copied');
            showToast('Copied to clipboard', 'success', 2500);
            setTimeout(() => {
                copyBtn.innerHTML = originalHTML;
                copyBtn.classList.remove('btn--copied');
            }, 2000);
        }).catch(() => {
            showToast('Unable to copy to clipboard', 'error', 3500);
        });
    });

    // ============================================================
    // Form inline validation + loading on submit
    // ============================================================
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!form.tagName || form.tagName.toLowerCase() !== 'form') return;

        const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
        const loadingText = submitBtn ? (submitBtn.dataset.loadingText || 'Processing...') : 'Processing...';

        // Mark required fields that are empty
        let hasError = false;
        form.querySelectorAll('input[required], select[required], textarea[required]').forEach(field => {
            const fieldGroup = field.closest('.form-group') || field;
            if (!field.value.trim()) {
                fieldGroup.classList.add('form-field--error');
                // Remove existing inline error
                const existing = fieldGroup.querySelector('.inline-error');
                if (existing) existing.remove();
                const errorMsg = document.createElement('span');
                errorMsg.className = 'inline-error';
                errorMsg.textContent = 'This field is required.';
                fieldGroup.appendChild(errorMsg);
                field.setAttribute('aria-invalid', 'true');
                hasError = true;
            } else {
                fieldGroup.classList.remove('form-field--error');
                const existing = fieldGroup.querySelector('.inline-error');
                if (existing) existing.remove();
                field.removeAttribute('aria-invalid');
            }
        });

        if (hasError) {
            event.preventDefault();
            const firstError = form.querySelector('.form-field--error input, .form-field--error select, .form-field--error textarea');
            if (firstError) firstError.focus();
            return;
        }

        // Show loading state on submit
        if (submitBtn) {
            setButtonLoading(submitBtn, true, loadingText);
        }
    }, { capture: true });

    // Clear inline errors on user input
    document.addEventListener('input', event => {
        const field = event.target;
        if (!field.matches('input[required], select[required], textarea[required]')) return;
        const fieldGroup = field.closest('.form-group') || field;
        fieldGroup.classList.remove('form-field--error');
        const existing = fieldGroup.querySelector('.inline-error');
        if (existing) existing.remove();
        field.removeAttribute('aria-invalid');
    });

    // ============================================================
    // AJAX availability check for booking form
    // ============================================================
    const roomSelect = document.getElementById('room_type_id');
    const checkInInput = document.getElementById('check_in');
    const checkOutInput = document.getElementById('check_out');

    if (roomSelect && checkInInput && checkOutInput) {
        let availabilityTimer;
        const summaryTotal = document.getElementById('summaryTotalAmount');

        function checkAvailability() {
            const typeId = parseInt(roomSelect.value, 10);
            const checkIn = checkInInput.value;
            const checkOut = checkOutInput.value;

            if (!typeId || !checkIn || !checkOut) return;

            clearTimeout(availabilityTimer);
            availabilityTimer = setTimeout(() => {
                fetch(`api/check-availability.php?room_type_id=${typeId}&check_in=${encodeURIComponent(checkIn)}&check_out=${encodeURIComponent(checkOut)}`, {
                    credentials: 'same-origin'
                })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            if (summaryTotal) {
                                summaryTotal.textContent = data.formatted_total || summaryTotal.textContent;
                                summaryTotal.style.color = data.available ? 'var(--primary)' : '#A31B1B';
                            }
                            if (!data.available) {
                                showToast(`No rooms available for ${data.room_type_name} on the selected dates.`, 'warning', 4000);
                            }
                        } else {
                            showToast(data.message || 'Unable to check availability.', 'error', 4000);
                        }
                    })
                    .catch(() => {
                        showToast('Availability check failed. Please try again.', 'error', 4000);
                    });
            }, 400);
        }

        roomSelect.addEventListener('change', checkAvailability);
        checkInInput.addEventListener('change', checkAvailability);
        checkOutInput.addEventListener('change', checkAvailability);
    }

    // ============================================================
    // Admin Sidebar Toggle
    // ============================================================
    const adminSidebar = document.getElementById('adminSidebar');
    const adminSidebarOverlay = document.getElementById('adminSidebarOverlay');
    const mobileSidebarToggle = document.getElementById('mobileSidebarToggle');

    // Show mobile toggle button on mobile
    function checkMobileToggle() {
        if (!mobileSidebarToggle) return;
        if (window.matchMedia('(max-width: 768px)').matches) {
            mobileSidebarToggle.style.display = 'inline-flex';
        } else {
            mobileSidebarToggle.style.display = 'none';
        }
    }

    checkMobileToggle();
    window.addEventListener('resize', checkMobileToggle);
});
