import { applyInstantLocaleSwap } from './i18n-instant';
import { initMathFields, paintMathFields } from './math-field';

// Polyfill popover hanya jika dukungan native belum tersedia
if (!Object.hasOwn(HTMLElement.prototype, 'popover')) {
    import('@oddbird/popover-polyfill').catch(() => {});
}

let supportsDisplayTransition;
function canTransitionDisplay() {
    if (supportsDisplayTransition !== undefined) return supportsDisplayTransition;
    if (!window.CSS?.supports?.('transition-behavior', 'allow-discrete') || !document.body) {
        return false;
    }
    const probe = document.createElement('div');
    probe.style.cssText = 'transition: display 1s allow-discrete !important; display: block;';
    document.body.appendChild(probe);
    getComputedStyle(probe).display;
    probe.style.display = 'none';
    supportsDisplayTransition = getComputedStyle(probe).display === 'block';
    probe.remove();
    return supportsDisplayTransition;
}

function supportsTopLayerExit() {
    return window.CSS?.supports?.('overlay', 'auto') && canTransitionDisplay();
}

function showDialogSmoothly(dialog) {
    if (!dialog || typeof dialog.showModal !== 'function') return;
    dialog.removeAttribute('data-closing');
    if (!dialog.open) {
        dialog.showModal();
    }
}

async function closeDialogGracefully(dialog) {
    if (dialog.hasAttribute('data-closing')) return;
    if (supportsTopLayerExit()) {
        dialog.close();
        return;
    }
    dialog.setAttribute('data-closing', '');
    const animations = dialog.getAnimations({ subtree: true });
    if (animations.length > 0) {
        await Promise.race([
            Promise.allSettled(animations.map((a) => a.finished)),
            new Promise((r) => setTimeout(r, 450)),
        ]);
    }
    if (!dialog.hasAttribute('data-closing')) return;
    dialog.removeAttribute('data-closing');
    dialog.close();
}

// Buka/tutup dialog "Tentang" dan overlay lain secara halus
document.addEventListener('click', (event) => {
    const openTrigger = event.target.closest('[data-open-dialog]');
    if (openTrigger) {
        const dialogId = openTrigger.getAttribute('data-open-dialog');
        const dialog = document.getElementById(dialogId);
        if (dialog) {
            const mobileMenu = document.getElementById('landing-mobile-menu') || document.getElementById('kawung-mobile-menu');
            if (mobileMenu?.matches(':popover-open')) {
                mobileMenu.hidePopover?.();
            }
            showDialogSmoothly(dialog);
        }
        return;
    }

    const closeTrigger = event.target.closest('[data-close-dialog]');
    if (closeTrigger) {
        const dialog = closeTrigger.closest('dialog');
        if (dialog) closeDialogGracefully(dialog);
        return;
    }

    // Backdrop click to close native <dialog>
    if (event.target instanceof HTMLDialogElement && event.target.open) {
        const rect = event.target.getBoundingClientRect();
        const clickedInDialog =
            event.clientY >= rect.top &&
            event.clientY <= rect.bottom &&
            event.clientX >= rect.left &&
            event.clientX <= rect.right;
        if (!clickedInDialog) {
            closeDialogGracefully(event.target);
        }
    }
});

// Intercept Escape ('cancel') so fallback browsers also animate dialog closing smoothly
document.addEventListener(
    'cancel',
    (event) => {
        if (event.target instanceof HTMLDialogElement && event.target.open && !supportsTopLayerExit()) {
            event.preventDefault();
            closeDialogGracefully(event.target);
        }
    },
    true,
);

// Auto-scroll area chat tutor setiap kali Livewire memperbarui DOM
function scrollChatFeedToBottom() {
    const feed = document.getElementById('tutor-chat-feed');
    if (!feed) return;
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    feed.scrollTo({
        top: feed.scrollHeight,
        behavior: reduced ? 'auto' : 'smooth',
    });
}

const openMathKeypads = new Set();
const dismissedMathKeypads = new Set();

// Keyboard matematika hanya dibuka otomatis di layar sentuh; di laptop pakai tombol toggle.
const isTouchScreen = () => window.matchMedia('(pointer: coarse)').matches;

// inputmode="none" menahan keyboard bawaan ponsel selama keypad matematika dipakai.
// Momen belajar: bandingkan penguasaan dan langkah aktif sebelum dan sesudah Livewire memperbarui halaman.
let learningState = null;

function readLearningState() {
    const mastery = {};
    document.querySelectorAll('[data-mastery-code]').forEach((track) => {
        mastery[track.dataset.masteryCode] = parseFloat(track.dataset.masteryValue);
    });
    const active = document.querySelector('[data-step-status="active"]');
    return { mastery, activeStep: active ? Number(active.dataset.stepOrder) : null };
}

function markLearningMoments() {
    const next = readLearningState();
    if (learningState) {
        document.querySelectorAll('[data-mastery-code]').forEach((track) => {
            const before = learningState.mastery[track.dataset.masteryCode];
            const after = next.mastery[track.dataset.masteryCode];
            if (before === undefined || !(after > before)) return;
            track.classList.add('mastery-rising');
            if (before < 0.85 && after >= 0.85) track.classList.add('gate-just-crossed');
        });
        if (next.activeStep !== null && learningState.activeStep !== null && next.activeStep > learningState.activeStep) {
            document.querySelector('[data-step-status="active"]')?.classList.add('step-just-unlocked');
        }
    }
    learningState = next;
}

function syncMathInputModes() {
    document.querySelectorAll('[data-math-input]').forEach((input) => {
        if (isTouchScreen() && !dismissedMathKeypads.has(input.dataset.mathInput)) {
            input.setAttribute('inputmode', 'none');
        } else {
            input.removeAttribute('inputmode');
        }
    });
}

// Di ponsel keyboard menempel di bawah layar (CSS), jadi halaman diberi ruang bawah dan input digeser ke atas keyboard.
function syncDockedKeypad({ scroll = true } = {}) {
    const keypad = [...openMathKeypads].map((id) => document.getElementById(id)).find((k) => k && !k.hidden);
    const docked = Boolean(keypad) && getComputedStyle(keypad).position === 'fixed';
    document.body.classList.toggle('math-kbd-open', docked);
    if (!docked) {
        document.body.style.removeProperty('--math-kbd-height');
        return;
    }

    const height = keypad.offsetHeight;
    document.body.style.setProperty('--math-kbd-height', `${height}px`);
    if (!scroll) return;
    const overlap = dockedOverlap(keypad, height);
    if (overlap > 0) {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollBy({ top: overlap, behavior: reduce ? 'auto' : 'smooth' });
        // Scroll halus bisa berhenti lebih awal; ukur ulang lalu koreksi sisanya, kecuali pengguna sudah menggulir sendiri.
        window.clearTimeout(dockCorrectionTimer);
        dockCorrectionTimer = window.setTimeout(() => {
            const rest = dockedOverlap(keypad, height);
            if (!keypad.hidden && rest > 1) window.scrollBy({ top: rest, behavior: 'auto' });
        }, 600);
    }
}

let dockCorrectionTimer = 0;
let learnerScrolledSinceDock = false;
// Hanya gulir buatan pelajar yang dihitung; ketukan atau geser di dalam keyboard tidak.
function noteLearnerScroll(event) {
    if (event.target.closest?.('[data-math-keypad]')) return;
    window.clearTimeout(dockCorrectionTimer);
    learnerScrolledSinceDock = true;
}
for (const type of ['wheel', 'touchmove']) {
    window.addEventListener(type, noteLearnerScroll, { passive: true });
}

// Utamakan tombol di [data-math-dock-anchor] (Periksa, Petunjuk); kalau layar terlalu pendek, cukup input-nya.
function dockedOverlap(keypad, height) {
    const input = document.getElementById(keypad.dataset.targetInput);
    if (!input) return 0;
    const limit = window.innerHeight - height - 16;
    const anchor = keypad.closest('[data-math-wrapper]')?.querySelector('[data-math-dock-anchor]');
    const inputBox = input.getBoundingClientRect();
    let overlap = inputBox.bottom - limit;
    if (anchor) {
        const anchorOverlap = anchor.getBoundingClientRect().bottom - limit;
        if (inputBox.top - anchorOverlap >= 8) overlap = anchorOverlap;
    }
    return overlap;
}

window.addEventListener('resize', () => syncDockedKeypad({ scroll: false }));

function syncMathKeypads() {
    for (const keypadId of [...openMathKeypads]) {
        const keypad = document.getElementById(keypadId);
        const toggle = document.querySelector(`[data-math-toggle="${keypadId}"]`);
        if (!keypad) {
            openMathKeypads.delete(keypadId);
            continue;
        }
        keypad.hidden = false;
        if (toggle) toggle.setAttribute('aria-expanded', 'true');
    }
    syncMathInputModes();
    // Dipanggil tiap Livewire morph: angkat lagi tombol yang tertutup, kecuali pelajar sudah menggulir ke bagian lain.
    syncDockedKeypad({ scroll: !learnerScrolledSinceDock });
}

function setMathKeypadOpen(keypadId, shouldOpen, { markDismissed = false } = {}) {
    const keypad = document.getElementById(keypadId);
    const toggle = document.querySelector(`[data-math-toggle="${keypadId}"]`);

    if (shouldOpen) {
        for (const otherId of [...openMathKeypads]) {
            if (otherId !== keypadId) {
                setMathKeypadOpen(otherId, false);
            }
        }
        if (keypad) keypad.hidden = false;
        if (toggle) toggle.setAttribute('aria-expanded', 'true');
        openMathKeypads.add(keypadId);
        dismissedMathKeypads.delete(keypadId);
        syncMathInputModes();
        learnerScrolledSinceDock = false;
        syncDockedKeypad();
        return;
    }

    if (keypad) keypad.hidden = true;
    if (toggle) toggle.setAttribute('aria-expanded', 'false');
    openMathKeypads.delete(keypadId);
    syncDockedKeypad();
    if (markDismissed) {
        dismissedMathKeypads.add(keypadId);
    } else {
        dismissedMathKeypads.delete(keypadId);
    }
    syncMathInputModes();
}

function insertIntoMathInput(input, rawText) {
    const val = input.value;
    const start = input.selectionStart ?? val.length;
    const end = input.selectionEnd ?? val.length;
    let text = rawText;

    if (text.startsWith(' ') && start > 0 && val[start - 1] === ' ') {
        text = text.slice(1);
    }

    input.value = val.slice(0, start) + text + val.slice(end);
    const nextPos = start + text.length;
    input.setSelectionRange(nextPos, nextPos);
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.focus();
}

let authSwitchTimer = null;
let authSwitchReadyAt = 0;

function beginAuthInputsSwitch() {
    const stage = document.querySelector('[data-auth-inputs]');
    if (!stage) return;
    clearTimeout(authSwitchTimer);
    authSwitchReadyAt = performance.now() + 130;
    stage.classList.add('is-switching');
    authSwitchTimer = setTimeout(() => {
        stage.classList.remove('is-switching');
        authSwitchTimer = null;
    }, 900);
}

function finishAuthInputsSwitch() {
    const stage = document.querySelector('[data-auth-inputs]');
    if (!stage || !stage.classList.contains('is-switching')) return;
    const wait = Math.max(0, authSwitchReadyAt - performance.now());
    clearTimeout(authSwitchTimer);
    authSwitchTimer = setTimeout(() => {
        requestAnimationFrame(() => {
            document.querySelector('[data-auth-inputs]')?.classList.remove('is-switching');
        });
        authSwitchTimer = null;
    }, wait);
}

document.addEventListener('livewire:init', () => {
    if (window.Livewire?.hook) {
        window.Livewire.hook('morphed', () => {
            finishAuthInputsSwitch();
            if (pendingLocaleTarget) {
                syncLangMenus(pendingLocaleTarget);
                // Hanya bila tukar-instan sudah berjalan: teks bahasa lain dari server tidak boleh ditimpa kamus Indonesia.
                if (document.documentElement.dataset.clarvoLang === pendingLocaleTarget) {
                    applyInstantLocaleSwap(pendingLocaleTarget);
                }
            }
            requestAnimationFrame(scrollChatFeedToBottom);
            markLearningMoments();
            syncMathKeypads();
            // Nilai dari server masuk ke input setelah morph, jadi rumus digambar di frame berikutnya.
            requestAnimationFrame(paintMathFields);
            initLandingHeroParallaxFallback();
        });
    }
});

window.addEventListener('open-auth-dialog', () => {
    const mobileMenu = document.getElementById('landing-mobile-menu') || document.getElementById('kawung-mobile-menu');
    if (mobileMenu?.matches(':popover-open')) {
        mobileMenu.hidePopover?.();
    }
    finishAuthInputsSwitch();
    const dialog = document.getElementById('tuntas-auth-dialog');
    showDialogSmoothly(dialog);
});

function applyAuthModeOptimistically(targetMode) {
    const modeSwitch = document.querySelector('[data-auth-mode-switch]');
    if (!modeSwitch || !targetMode) return false;
    const prevMode = modeSwitch.getAttribute('data-active-mode');
    modeSwitch.querySelectorAll('[data-auth-mode-btn]').forEach((btn) => {
        const isTarget = btn.dataset.authModeBtn === targetMode;
        btn.classList.toggle('is-active', isTarget);
        btn.setAttribute('aria-pressed', isTarget ? 'true' : 'false');
    });
    modeSwitch.setAttribute('data-active-mode', targetMode);
    return prevMode !== targetMode;
}

function applyAuthRoleOptimistically(targetRole) {
    const tablist = document.querySelector('[data-auth-role-tablist]');
    if (!tablist || !targetRole) return false;
    const prevRole = tablist.getAttribute('data-active-role');
    tablist.querySelectorAll('[data-auth-role-tab]').forEach((tab) => {
        const isTarget = tab.dataset.authRoleTab === targetRole;
        tab.setAttribute('aria-selected', isTarget ? 'true' : 'false');
        tab.classList.toggle('text-[#0B352D]', isTarget);
        tab.classList.toggle('bg-white', isTarget);
        tab.classList.toggle('text-[#526B65]', !isTarget);
    });
    tablist.setAttribute('data-active-role', targetRole);
    return prevRole !== targetRole;
}

let pendingLocaleTarget = null;

// Kamus tukar-instan hanya punya Indonesia dan Inggris; bahasa lain menunggu teks dari server.
const INSTANT_LANGS = ['id', 'en'];

function syncLangMenus(targetLang) {
    document.querySelectorAll('[data-lang-select]').forEach((menu) => {
        menu.value = targetLang;
    });
}

// Dicatat di <html>, bukan di <select>: Livewire menghapus atribut tambahan pada <select> setiap kali halaman dirender ulang.
document.addEventListener(
    'pointerdown',
    (event) => {
        if (event.target.closest?.('[data-lang-select]')) document.documentElement.dataset.langPointer = '';
    },
    true,
);
document.addEventListener('keydown', () => delete document.documentElement.dataset.langPointer, true);

document.addEventListener('change', (event) => {
    const menu = event.target.closest?.('[data-lang-select]');
    if (!menu) return;
    const nextLang = menu.value;
    const currentLang = pendingLocaleTarget || document.documentElement.dataset.clarvoLang;
    if (nextLang === currentLang) return;
    pendingLocaleTarget = nextLang;
    syncLangMenus(nextLang);
    // Tanpa animasi geser konten: memudarkan <main> setinggi halaman membuat frame tersendat.
    if (INSTANT_LANGS.includes(nextLang) && INSTANT_LANGS.includes(currentLang)) {
        applyInstantLocaleSwap(nextLang);
    }
});

document.addEventListener('click', (event) => {
    const openAuthTrigger = event.target.closest?.('[wire\\:click^="openAuth("]');
    if (openAuthTrigger) {
        const match = openAuthTrigger.getAttribute('wire:click')?.match(/openAuth\(\s*'([^']+)'\s*,\s*'([^']+)'\s*\)/);
        const dialog = document.getElementById('tuntas-auth-dialog');
        if (match && dialog) {
            const [, nextMode, nextRole] = match;
            const mobileMenu = document.getElementById('landing-mobile-menu');
            if (mobileMenu?.matches(':popover-open')) {
                mobileMenu.hidePopover?.();
            }
            const modeChanged = applyAuthModeOptimistically(nextMode);
            const roleChanged = applyAuthRoleOptimistically(nextRole);
            showDialogSmoothly(dialog);
            if (modeChanged || roleChanged) {
                beginAuthInputsSwitch();
            }
        }
        return;
    }

    const modeBtn = event.target.closest?.('[data-auth-mode-btn]');
    if (modeBtn) {
        const modeSwitch = modeBtn.closest('[data-auth-mode-switch]');
        if (modeSwitch && !modeBtn.classList.contains('is-active')) {
            applyAuthModeOptimistically(modeBtn.dataset.authModeBtn || '');
            beginAuthInputsSwitch();
        }
        return;
    }

    const roleTab = event.target.closest?.('[data-auth-role-tab]');
    if (roleTab) {
        const tablist = roleTab.closest('[data-auth-role-tablist]');
        if (tablist && roleTab.getAttribute('aria-selected') !== 'true') {
            applyAuthRoleOptimistically(roleTab.dataset.authRoleTab || '');
            beginAuthInputsSwitch();
        }
    }
});

window.addEventListener('clarvo-locale', (event) => {
    const detail = event.detail || {};
    const nextLang = detail.lang || 'id';
    if (pendingLocaleTarget && pendingLocaleTarget !== nextLang) {
        syncLangMenus(pendingLocaleTarget);
        if (INSTANT_LANGS.includes(nextLang) && INSTANT_LANGS.includes(pendingLocaleTarget)) {
            applyInstantLocaleSwap(pendingLocaleTarget);
        }
        return;
    }
    pendingLocaleTarget = null;
    syncLangMenus(nextLang);
    document.documentElement.lang = nextLang;
    document.documentElement.dataset.clarvoLang = nextLang;
    if (typeof detail.title === 'string' && detail.title.length > 0) {
        document.title = detail.title;
    }
});

// Auto-open math keyboard saat mengetuk/memfokuskan box soal maupun box jawaban/chat AI
document.addEventListener('focusin', (event) => {
    const input = event.target.closest?.('[data-math-input]');
    if (!input) return;
    const keypadId = input.dataset.mathInput;
    if (keypadId && isTouchScreen() && !dismissedMathKeypads.has(keypadId)) {
        setMathKeypadOpen(keypadId, true);
    }
});

document.addEventListener('mousedown', (event) => {
    if (event.target.closest?.('[data-math-keypad] button, [data-math-toggle]')) {
        event.preventDefault();
    }
});

document.addEventListener('click', (event) => {
    const toggleBtn = event.target.closest?.('[data-math-toggle]');
    if (toggleBtn) {
        const keypadId = toggleBtn.getAttribute('data-math-toggle');
        const keypad = keypadId ? document.getElementById(keypadId) : null;
        if (!keypad) return;
        const willOpen = keypad.hidden;
        setMathKeypadOpen(keypadId, willOpen, { markDismissed: !willOpen });
        const input = document.getElementById(keypad.dataset.targetInput);
        input?.focus();
        return;
    }

    const keyBtn = event.target.closest?.('[data-math-keypad] button');
    if (keyBtn) {
        const keypad = keyBtn.closest('[data-math-keypad]');
        const keypadId = keypad?.id;
        const input = keypad ? document.getElementById(keypad.dataset.targetInput) : null;
        if (!keypad || !input) return;

        if (keyBtn.dataset.mathInsert !== undefined) {
            insertIntoMathInput(input, keyBtn.dataset.mathInsert);
            return;
        }

        const action = keyBtn.dataset.mathAction;
        const start = input.selectionStart ?? input.value.length;
        const end = input.selectionEnd ?? input.value.length;

        if (action === 'backspace') {
            if (start !== end) {
                input.value = input.value.slice(0, start) + input.value.slice(end);
                input.setSelectionRange(start, start);
            } else if (start > 0) {
                input.value = input.value.slice(0, start - 1) + input.value.slice(start);
                input.setSelectionRange(start - 1, start - 1);
            }
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.focus();
        } else if (action === 'left') {
            const pos = Math.max(0, start - 1);
            input.setSelectionRange(pos, pos);
            input.focus();
        } else if (action === 'right') {
            const pos = Math.min(input.value.length, end + 1);
            input.setSelectionRange(pos, pos);
            input.focus();
        } else if (action === 'abc') {
            // Fokus ulang agar ponsel menampilkan keyboard huruf setelah inputmode dilepas.
            setMathKeypadOpen(keypadId, false, { markDismissed: true });
            input.blur();
            input.focus();
        } else if (action === 'close') {
            setMathKeypadOpen(keypadId, false, { markDismissed: true });
            if (isTouchScreen()) {
                input.blur();
            } else {
                input.focus();
            }
        } else if (action === 'submit') {
            input.dispatchEvent(new Event('change', { bubbles: true }));
            input.form?.requestSubmit();
        }
        return;
    }

    for (const keypadId of [...openMathKeypads]) {
        const keypad = document.getElementById(keypadId);
        const wrapper = keypad?.closest('[data-math-wrapper]');
        if (wrapper && !wrapper.contains(event.target)) {
            setMathKeypadOpen(keypadId, false, { markDismissed: false });
        }
    }
});

document.addEventListener('keydown', (event) => {
    const mathInput = event.target.closest?.('[data-math-input]');
    if (mathInput && event.key === 'Enter') {
        if (event.isComposing || event.keyCode === 229) {
            event.preventDefault();
            return;
        }
    }

    if (event.key === 'Escape') {
        const wrapper = event.target.closest?.('[data-math-wrapper]');
        const keypad = wrapper?.querySelector('[data-math-keypad]');
        if (keypad && !keypad.hidden) {
            event.preventDefault();
            setMathKeypadOpen(keypad.id, false, { markDismissed: true });
            document.getElementById(keypad.dataset.targetInput)?.focus();
            return;
        }
    }

    const tab = event.target.closest('[role="tab"]');
    if (!tab) return;
    const tablist = tab.closest('[role="tablist"]');
    if (!tablist) return;

    const tabs = [...tablist.querySelectorAll('[role="tab"]')];
    const idx = tabs.indexOf(tab);
    if (idx === -1) return;

    let nextIdx = null;
    if (event.key === 'ArrowRight') nextIdx = (idx + 1) % tabs.length;
    else if (event.key === 'ArrowLeft') nextIdx = (idx - 1 + tabs.length) % tabs.length;
    else if (event.key === 'Home') nextIdx = 0;
    else if (event.key === 'End') nextIdx = tabs.length - 1;

    if (nextIdx !== null) {
        event.preventDefault();
        tabs[nextIdx].focus();
        tabs[nextIdx].click();
    }
});

// Fallback ringan untuk browser tanpa CSS scroll-driven animations pada hero Batik Kawung
function initLandingHeroParallaxFallback() {
    if (
        window.CSS?.supports?.('(animation-timeline: view()) and (animation-range: entry)') ||
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    ) {
        return;
    }

    const hero = document.querySelector('[data-landing-hero]');
    if (!hero || hero.dataset.parallaxBound === 'true') return;
    hero.dataset.parallaxBound = 'true';

    const batik = hero.querySelector('[data-parallax-batik]');
    const glow = hero.querySelector('[data-parallax-glow]');
    const content = hero.querySelector('[data-parallax-content]');
    let ticking = false;

    const update = () => {
        ticking = false;
        const rect = hero.getBoundingClientRect();
        const height = Math.max(rect.height, 1);
        const progress = Math.min(Math.max(-rect.top / height, 0), 1);

        if (batik) {
            const scale = 1 + 0.04 * progress;
            batik.style.transform = `translate3d(0, ${(-140 * progress).toFixed(2)}px, 0) scale(${scale.toFixed(4)})`;
        }
        if (glow) {
            glow.style.transform = `translate3d(0, ${(-70 * progress).toFixed(2)}px, 0)`;
            glow.style.opacity = (1 - 0.55 * progress).toFixed(3);
        }
        if (content) {
            content.style.transform = `translate3d(0, ${(-44 * progress).toFixed(2)}px, 0)`;
            content.style.opacity = (1 - 0.75 * progress).toFixed(3);
        }
    };

    const onScroll = () => {
        if (!ticking) {
            ticking = true;
            requestAnimationFrame(update);
        }
    };

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    window.addEventListener('scroll', onScroll, { passive: true });
                    update();
                } else {
                    window.removeEventListener('scroll', onScroll);
                }
            });
        },
        { threshold: 0 },
    );

    observer.observe(hero);
    update();
}

// Transisi ease-out penuh antara hero Batik Kawung dan bagian konten agar tidak berhenti setengah jalan (half-scroll)
let landingScrollControllerBound = false;

function initLandingHeroScrollController() {
    if (landingScrollControllerBound || !document.querySelector('[data-landing-hero]')) {
        return;
    }
    landingScrollControllerBound = true;

    let animFrame = null;
    let isAnimating = false;
    let animTargetY = null;
    let cooldownUntil = 0;
    let cooldownDir = 0;
    let settleTimer = null;
    let lastScrollY = window.scrollY;
    let lastScrollDir = 1;
    let lastWheelUpAt = 0;
    let upBurstAt = 0;
    let upBurstDelta = 0;
    let touchStartY = null;
    let touchStartedInHeroZone = false;
    let touchStartedInUpperContent = false;

    const getHero = () => document.querySelector('[data-landing-hero]');
    const getNavHeight = () => {
        const nav = document.querySelector('.landing-topbar--fixed');
        return nav ? Math.round(nav.getBoundingClientRect().height) : 72;
    };
    const getHeroTargetY = () => {
        const hero = getHero();
        if (!hero) return 0;
        return Math.max(0, Math.round(hero.offsetHeight - getNavHeight()));
    };
    const getHeroBottomScrollY = () => {
        const hero = getHero();
        if (!hero) return 0;
        return Math.max(0, Math.round(hero.offsetHeight - window.innerHeight));
    };
    const hasOpenOverlay = () => {
        if (document.querySelector('dialog[open], [popover].\\:popover-open')) return true;
        try {
            return Boolean(document.querySelector('[popover]:popover-open'));
        } catch {
            return false;
        }
    };
    const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const easeOutCubic = (t) => 1 - Math.pow(1 - t, 3);

    const animateScrollTo = (targetY, { duration = 660, focusEl = null, withCooldown = true } = {}) => {
        const maxScroll = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
        const clampedTarget = Math.min(Math.max(0, Math.round(targetY)), maxScroll);
        const startY = window.scrollY;
        const delta = clampedTarget - startY;
        const dir = delta >= 0 ? 1 : -1;

        if (animFrame !== null) {
            cancelAnimationFrame(animFrame);
            animFrame = null;
        }
        clearTimeout(settleTimer);

        if (Math.abs(delta) < 2 || prefersReducedMotion()) {
            window.scrollTo({ top: clampedTarget, behavior: 'instant' });
            isAnimating = false;
            animTargetY = null;
            if (withCooldown) {
                cooldownUntil = performance.now() + 180;
                cooldownDir = dir;
            }
            focusEl?.focus?.({ preventScroll: true });
            return;
        }

        isAnimating = true;
        animTargetY = clampedTarget;
        const startTime = performance.now();
        const refDistance = Math.max(getHeroTargetY(), 360);
        const effectiveDuration = Math.max(
            320,
            Math.min(duration, Math.round(duration * (0.35 + 0.65 * Math.min(Math.abs(delta) / refDistance, 1)))),
        );

        const step = (now) => {
            const elapsed = now - startTime;
            const t = Math.min(elapsed / effectiveDuration, 1);
            const eased = easeOutCubic(t);
            window.scrollTo({ top: startY + delta * eased, behavior: 'instant' });

            if (t < 1) {
                animFrame = requestAnimationFrame(step);
            } else {
                animFrame = null;
                isAnimating = false;
                animTargetY = null;
                lastScrollY = window.scrollY;
                if (withCooldown) {
                    cooldownUntil = performance.now() + 260;
                    cooldownDir = dir;
                }
                focusEl?.focus?.({ preventScroll: true });
            }
        };

        animFrame = requestAnimationFrame(step);
    };

    const resolveAnchorTargetY = (hash) => {
        if (hash === '#opsi-akun') {
            return { y: getHeroTargetY(), el: document.getElementById('opsi-akun') };
        }
        const el = hash ? document.querySelector(hash) : null;
        if (!el) return null;
        const top = Math.round(el.getBoundingClientRect().top + window.scrollY - getNavHeight());
        return { y: Math.max(0, top), el };
    };

    document.addEventListener('click', (event) => {
        if (!getHero()) return;

        const topLink = event.target.closest?.('a[data-landing-top]');
        if (topLink && window.scrollY > 2) {
            event.preventDefault();
            animateScrollTo(0, { duration: 680, withCooldown: false });
            return;
        }

        const anchor = event.target.closest?.('a[href^="#"]');
        if (!anchor) return;
        const hash = anchor.getAttribute('href');
        if (!hash || hash === '#') return;

        const target = resolveAnchorTargetY(hash);
        if (!target) return;

        event.preventDefault();
        const mobileMenu = document.getElementById('landing-mobile-menu');
        if (mobileMenu?.matches(':popover-open')) {
            mobileMenu.hidePopover?.();
        }
        const isKeyboardClick = event.detail === 0;
        animateScrollTo(target.y, {
            duration: 700,
            focusEl: isKeyboardClick ? target.el : null,
            withCooldown: true,
        });
    });

    window.addEventListener(
        'wheel',
        (event) => {
            if (!getHero() || hasOpenOverlay() || event.ctrlKey) return;

            const now = performance.now();
            const wheelDir = event.deltaY > 0 ? 1 : event.deltaY < 0 ? -1 : 0;
            if (wheelDir === 0) return;

            if (isAnimating) {
                if (wheelDir < 0 && animTargetY !== 0 && Math.abs(event.deltaY) > 12) {
                    event.preventDefault();
                    animateScrollTo(0, { duration: 620 });
                    return;
                }
                if (wheelDir > 0 && animTargetY === 0 && Math.abs(event.deltaY) > 12) {
                    event.preventDefault();
                    animateScrollTo(getHeroTargetY(), { duration: 640 });
                    return;
                }
                event.preventDefault();
                return;
            }

            // Hanya tahan sisa inersia di arah yang sama setelah transisi selesai; arah berlawanan selalu bebas
            if (now < cooldownUntil && wheelDir === cooldownDir) {
                event.preventDefault();
                return;
            }
            cooldownUntil = 0;

            const y = window.scrollY;
            const targetY = getHeroTargetY();
            if (targetY <= 0) return;

            const heroBottomScrollY = getHeroBottomScrollY();

            if (wheelDir > 0) {
                upBurstDelta = 0;
                // Gulir ke bawah dari hero -> ease-out penuh ke konten
                if (event.deltaY > 4 && y >= heroBottomScrollY - 4 && y < targetY - 2) {
                    event.preventDefault();
                    animateScrollTo(targetY, { duration: 680 });
                }
                return;
            }

            // Catat kecepatan/momentum gulir ke atas
            lastWheelUpAt = now;
            if (now - upBurstAt > 260) {
                upBurstDelta = 0;
            }
            upBurstAt = now;
            upBurstDelta += Math.abs(event.deltaY);

            const isFastUpward = Math.abs(event.deltaY) >= 45 || upBurstDelta >= 110;
            const inUpperAccountZone = y <= targetY + 260;

            // Dari area atas konten putih (atau tepat di batasnya), gulir ke atas langsung naik mulus ke hero tanpa mentok dulu
            if (y > 2 && (y <= targetY + 28 || (isFastUpward && inUpperAccountZone))) {
                event.preventDefault();
                animateScrollTo(0, { duration: 640 });
            }
        },
        { passive: false },
    );

    window.addEventListener(
        'touchstart',
        (event) => {
            if (!getHero() || hasOpenOverlay() || event.touches.length !== 1) return;
            touchStartY = event.touches[0].clientY;
            const y = window.scrollY;
            const targetY = getHeroTargetY();
            const heroBottomScrollY = getHeroBottomScrollY();
            touchStartedInHeroZone = targetY > 0 && y >= heroBottomScrollY - 4 && y < targetY - 2;
            touchStartedInUpperContent = targetY > 0 && y > 2 && y <= targetY + 140;
        },
        { passive: true },
    );

    window.addEventListener(
        'touchend',
        (event) => {
            if (touchStartY === null || !getHero() || hasOpenOverlay() || isAnimating) {
                touchStartY = null;
                return;
            }
            const endY = event.changedTouches[0]?.clientY ?? touchStartY;
            const deltaY = touchStartY - endY;
            touchStartY = null;

            const targetY = getHeroTargetY();
            if (touchStartedInHeroZone && deltaY > 28) {
                animateScrollTo(targetY, { duration: 660 });
            } else if (touchStartedInUpperContent && deltaY < -28) {
                animateScrollTo(0, { duration: 640 });
            }
        },
        { passive: true },
    );

    // Jika user menyeret scrollbar / memakai tombol panah dan berhenti di tengah hero, selesaikan otomatis tanpa half-scroll
    const settleHalfScroll = () => {
        if (!getHero() || isAnimating || hasOpenOverlay()) return;
        const y = window.scrollY;
        const targetY = getHeroTargetY();
        const heroBottomScrollY = getHeroBottomScrollY();
        if (targetY <= 0) return;

        if (y > heroBottomScrollY + 2 && y < targetY - 2) {
            animateScrollTo(lastScrollDir >= 0 ? targetY : 0, { duration: 540, withCooldown: false });
        }
    };

    const supportsScrollEnd = 'onscrollend' in window;

    window.addEventListener(
        'scroll',
        () => {
            const currentY = window.scrollY;
            if (Math.abs(currentY - lastScrollY) > 1) {
                lastScrollDir = currentY > lastScrollY ? 1 : -1;
                lastScrollY = currentY;
            }
            if (isAnimating) return;

            // Jika momentum wheel/trackpad ke atas menembus batas atas bagian putih, langsung lanjut naik ke hero tanpa menunggu berhenti
            const now = performance.now();
            const targetY = getHeroTargetY();
            if (lastScrollDir < 0 && targetY > 0 && currentY > 2 && currentY < targetY - 2 && now - lastWheelUpAt < 600) {
                animateScrollTo(0, { duration: 600 });
                return;
            }

            if (supportsScrollEnd) return;
            clearTimeout(settleTimer);
            settleTimer = setTimeout(settleHalfScroll, 150);
        },
        { passive: true },
    );

    if (supportsScrollEnd) {
        window.addEventListener('scrollend', () => {
            settleHalfScroll();
        });
    }
}

document.addEventListener('DOMContentLoaded', () => {
    scrollChatFeedToBottom();
    syncMathInputModes();
    initLandingHeroParallaxFallback();
    initLandingHeroScrollController();
    learningState = readLearningState();
    document.querySelectorAll('dialog[data-auto-open="true"]').forEach((dialog) => {
        dialog.setAttribute('data-auto-open', 'false');
        if (!dialog.open && typeof dialog.showModal === 'function') {
            requestAnimationFrame(() => showDialogSmoothly(dialog));
        }
    });

    if (window.location.search) {
        const params = new URLSearchParams(window.location.search);
        if (params.has('auth') || params.has('role')) {
            params.delete('auth');
            params.delete('role');
            const qs = params.toString();
            const cleanUrl = window.location.pathname + (qs ? `?${qs}` : '') + window.location.hash;
            window.history.replaceState(window.history.state, '', cleanUrl);
        }
    }
});

// Foto diperkecil di perangkat siswa: lebih hemat data, dan lokasi serta data kamera di berkas asli ikut terbuang.
async function shrinkPhoto(file) {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, 1280 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(bitmap.width * scale));
    canvas.height = Math.max(1, Math.round(bitmap.height * scale));
    const context = canvas.getContext('2d');
    context.fillStyle = '#FFFFFF';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    let image = '';
    for (const quality of [0.85, 0.6, 0.35]) {
        image = canvas.toDataURL('image/jpeg', quality).split(',')[1];
        if (image.length <= 900000) break;
    }
    return image;
}

document.addEventListener('change', async (event) => {
    const input = event.target.closest?.('[data-problem-photo]');
    const file = input?.files?.[0];
    if (!file) return;
    const component = window.Livewire?.find(input.closest('[wire\\:id]')?.getAttribute('wire:id'));
    // Berkas yang tidak bisa dibuka browser dikirim kosong, supaya pesan galatnya tetap dari server dan sesuai bahasa.
    const image = await shrinkPhoto(file).catch(() => '');
    input.value = '';
    component?.readPhoto(image);
});

initMathFields();
document.addEventListener('livewire:initialized', () => requestAnimationFrame(paintMathFields));

// Di layar sempit kotak soal ada di atas daftar topik, jadi layar ikut naik supaya pelajar melihat soalnya masuk.
document.addEventListener('click', (event) => {
    if (!event.target.closest?.('[data-use-problem]')) return;
    const field = document.querySelector('[data-math-field="problem-input"]');
    const box = field?.getBoundingClientRect();
    if (!box || (box.top >= 0 && box.bottom <= window.innerHeight)) return;
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    field.scrollIntoView({ block: 'center', behavior: reduce ? 'auto' : 'smooth' });
});
