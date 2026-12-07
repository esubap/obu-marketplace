/**
 * OBU Student Marketplace - Main JavaScript & Smooth In-App Navigation
 * Themes: Light, Bright, Dark
 */

window.initOBUMain = function initOBUMain() {
    // 1. Theme Management
    initThemeManager();

    // 2. Auto-dismiss Flash Alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert-dismissible');
    alerts.forEach(function (alert) {
        if (alert.dataset.obuAlertBound) return;
        alert.dataset.obuAlertBound = '1';
        setTimeout(function () {
            if (!document.body.contains(alert)) return;
            if (window.bootstrap && bootstrap.Alert) {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                bsAlert.close();
            } else {
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 400);
            }
        }, 5000);
    });

    // 3. Smooth scroll for in-page #anchors
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        if (anchor.dataset.obuAnchorBound) return;
        anchor.dataset.obuAnchorBound = '1';
        anchor.addEventListener('click', function (e) {
            const href = this.getAttribute('href');
            if (!href || href === '#') return;
            const target = document.querySelector(href);
            if (target) {
                e.preventDefault();
                target.scrollIntoView({ behavior: 'smooth' });
            }
        });
    });
};

window.initOBUApp = function initOBUApp() {
    if (typeof window.initOBUMain === 'function') window.initOBUMain();
    if (typeof window.initOBUValidation === 'function') window.initOBUValidation();
    if (typeof window.initOBUMarketplace === 'function') window.initOBUMarketplace();
};

document.addEventListener('DOMContentLoaded', function () {
    window.initOBUMain();
    initSmoothNavigation();
});

/**
 * Handle Theme switching across Light, Bright, and Dark modes
 */
function initThemeManager() {
    const savedTheme = localStorage.getItem('obu_theme') || document.documentElement.getAttribute('data-theme') || 'bright';
    setTheme(savedTheme, false);

    document.querySelectorAll('[data-set-theme]').forEach(btn => {
        if (btn.dataset.obuThemeBound) return;
        btn.dataset.obuThemeBound = '1';
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const theme = this.getAttribute('data-set-theme');
            setTheme(theme, true);
        });
    });
}

function setTheme(theme, persist) {
    if (!['light', 'bright', 'dark'].includes(theme)) {
        theme = 'bright';
    }
    document.documentElement.setAttribute('data-theme', theme);

    if (persist) {
        localStorage.setItem('obu_theme', theme);
        document.cookie = "obu_theme=" + theme + ";path=/;max-age=" + (86400 * 365);

        document.querySelectorAll('[data-set-theme]').forEach(btn => {
            if (btn.getAttribute('data-set-theme') === theme) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });

        if (window.OBU_BASE_URL) {
            fetch(window.OBU_BASE_URL + '/actions/user-settings-action.php?action=set_theme&theme=' + encodeURIComponent(theme), {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).catch(() => {});
        }
    }
}

/**
 * Smooth SPA-like Navigation & Hover/Touch Prefetching
 * Eliminates full browser tab reloads and white flashes when tapping Home, Profile, etc.
 */
function initSmoothNavigation() {
    if (window.__obuSpaInitialized) return;
    window.__obuSpaInitialized = true;

    const prefetchCache = new Map();
    const CACHE_TTL_MS = 12000;
    const MAX_CACHE_ITEMS = 15;
    let activeNavController = null;
    let progressTimer = null;

    function getProgressEl() {
        return document.getElementById('obuNavProgress');
    }

    function startProgress() {
        const bar = getProgressEl();
        if (!bar) return;
        clearInterval(progressTimer);
        bar.classList.add('is-loading');
        bar.style.width = '25%';
        let width = 25;
        progressTimer = setInterval(() => {
            width = Math.min(width + Math.random() * 15, 88);
            bar.style.width = width + '%';
        }, 120);
        document.body.classList.add('obu-navigating');
    }

    function finishProgress() {
        const bar = getProgressEl();
        clearInterval(progressTimer);
        document.body.classList.remove('obu-navigating');
        if (!bar) return;
        bar.style.width = '100%';
        setTimeout(() => {
            bar.classList.remove('is-loading');
            setTimeout(() => {
                if (!bar.classList.contains('is-loading')) {
                    bar.style.width = '0%';
                }
            }, 200);
        }, 140);
    }

    function isEligibleLink(link) {
        if (!link || !link.href) return false;
        if (link.hasAttribute('download') || link.hasAttribute('data-no-spa')) return false;
        if (link.hasAttribute('data-bs-toggle') || link.hasAttribute('onclick')) return false;
        const target = (link.getAttribute('target') || '').toLowerCase();
        if (target && target !== '_self') return false;

        const rawHref = link.getAttribute('href') || '';
        if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:') || rawHref.startsWith('javascript:')) {
            return false;
        }

        let url;
        try {
            url = new URL(link.href, window.location.origin);
        } catch (e) {
            return false;
        }

        if (url.origin !== window.location.origin) return false;

        const p = url.pathname.toLowerCase();
        if (
            p.includes('/actions/') ||
            p.endsWith('/logout.php') ||
            p.endsWith('/install.php') ||
            p.endsWith('/recover-admin.php')
        ) {
            return false;
        }

        if (url.searchParams.has('action')) return false;
        return true;
    }

    function isPrefetchable(urlStr) {
        try {
            const url = new URL(urlStr, window.location.origin);
            if (url.searchParams.has('lang') || url.searchParams.has('theme')) return false;
            return true;
        } catch (e) {
            return false;
        }
    }

    function fetchPage(urlStr, signal) {
        const now = Date.now();
        const cached = prefetchCache.get(urlStr);
        if (cached && (now - cached.ts) < CACHE_TTL_MS) {
            return cached.promise;
        }

        const promise = fetch(urlStr, {
            method: 'GET',
            credentials: 'same-origin',
            signal: signal,
            headers: {
                'X-OBU-SPA': '1',
                'Accept': 'text/html'
            }
        }).then(async res => {
            const contentType = res.headers.get('content-type') || '';
            if (!res.ok || !contentType.includes('text/html')) {
                throw new Error('Non-HTML or failed response');
            }
            const html = await res.text();
            return { html, finalUrl: res.url || urlStr };
        }).catch(err => {
            prefetchCache.delete(urlStr);
            throw err;
        });

        if (prefetchCache.size >= MAX_CACHE_ITEMS) {
            const firstKey = prefetchCache.keys().next().value;
            prefetchCache.delete(firstKey);
        }
        prefetchCache.set(urlStr, { ts: now, promise });
        return promise;
    }

    function closeOpenMenus() {
        const navCollapse = document.getElementById('navbarMain');
        if (navCollapse && navCollapse.classList.contains('show') && window.bootstrap && bootstrap.Collapse) {
            const bsCollapse = bootstrap.Collapse.getInstance(navCollapse);
            if (bsCollapse) bsCollapse.hide();
        }
        document.querySelectorAll('.dropdown-menu.show').forEach(menu => {
            menu.classList.remove('show');
        });
        document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
    }

    function syncHeadAssets(doc) {
        const head = document.head;
        const incomingLinks = Array.from(doc.querySelectorAll('link[data-obu-extra-css]'));
        const incomingHrefs = new Set(incomingLinks.map(el => el.getAttribute('href')));

        const loadPromises = [];
        incomingLinks.forEach(linkEl => {
            const href = linkEl.getAttribute('href');
            if (!href) return;
            const exists = Array.from(head.querySelectorAll('link[rel="stylesheet"]')).some(l => l.getAttribute('href') === href);
            if (!exists) {
                const clone = document.createElement('link');
                clone.rel = 'stylesheet';
                clone.href = href;
                clone.setAttribute('data-obu-extra-css', 'true');
                loadPromises.push(new Promise(resolve => {
                    clone.onload = resolve;
                    clone.onerror = resolve;
                    setTimeout(resolve, 1200);
                }));
                head.appendChild(clone);
            }
        });

        return Promise.all(loadPromises).then(() => {
            return () => {
                head.querySelectorAll('link[data-obu-extra-css]').forEach(oldLink => {
                    if (!incomingHrefs.has(oldLink.getAttribute('href'))) {
                        oldLink.remove();
                    }
                });
            };
        });
    }

    function syncConfigFromDoc(doc) {
        const cfg = doc.querySelector('script[data-obu-config]');
        if (cfg && cfg.textContent) {
            const csrfMatch = cfg.textContent.match(/window\.OBU_CSRF_TOKEN\s*=\s*"([^"]*)"/);
            if (csrfMatch) window.OBU_CSRF_TOKEN = csrfMatch[1];
            const langMatch = cfg.textContent.match(/window\.OBU_LANG\s*=\s*"([^"]*)"/);
            if (langMatch) window.OBU_LANG = langMatch[1];
            const themeMatch = cfg.textContent.match(/window\.OBU_THEME\s*=\s*"([^"]*)"/);
            if (themeMatch) window.OBU_THEME = themeMatch[1];
        }
        const htmlEl = doc.documentElement;
        if (htmlEl) {
            if (htmlEl.getAttribute('lang')) document.documentElement.setAttribute('lang', htmlEl.getAttribute('lang'));
            if (htmlEl.getAttribute('data-theme')) {
                const serverTheme = htmlEl.getAttribute('data-theme');
                if (!localStorage.getItem('obu_theme')) {
                    document.documentElement.setAttribute('data-theme', serverTheme);
                }
            }
        }
    }

    function executeShellScripts(container) {
        const scripts = container.querySelectorAll('script');
        scripts.forEach(oldScript => {
            const newScript = document.createElement('script');
            Array.from(oldScript.attributes).forEach(attr => newScript.setAttribute(attr.name, attr.value));
            newScript.textContent = oldScript.textContent;
            oldScript.parentNode.replaceChild(newScript, oldScript);
        });
    }

    async function navigateTo(targetUrl, pushHistory = true) {
        if (activeNavController) {
            activeNavController.abort();
        }
        activeNavController = new AbortController();

        closeOpenMenus();
        startProgress();

        try {
            const parsedTarget = new URL(targetUrl, window.location.origin);
            if (parsedTarget.searchParams.has('lang')) {
                prefetchCache.clear();
            }

            const { html, finalUrl } = await fetchPage(targetUrl, activeNavController.signal);
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            const newShell = doc.getElementById('obuAppShell');
            const currentShell = document.getElementById('obuAppShell');
            if (!newShell || !currentShell) {
                window.location.href = finalUrl || targetUrl;
                return;
            }

            const cleanupOldCss = await syncHeadAssets(doc);

            if (doc.title) document.title = doc.title;
            syncConfigFromDoc(doc);

            currentShell.innerHTML = newShell.innerHTML;
            cleanupOldCss();
            executeShellScripts(currentShell);

            if (pushHistory) {
                history.pushState({ obuSpa: true }, '', finalUrl || targetUrl);
            }

            const mainEl = currentShell.querySelector('main');
            if (mainEl) {
                mainEl.classList.add('obu-page-enter');
            }

            const destUrl = new URL(finalUrl || targetUrl, window.location.origin);
            if (destUrl.hash) {
                const anchorTarget = document.querySelector(destUrl.hash);
                if (anchorTarget) {
                    anchorTarget.scrollIntoView({ behavior: 'auto' });
                } else {
                    window.scrollTo({ top: 0, behavior: 'auto' });
                }
            } else {
                window.scrollTo({ top: 0, behavior: 'auto' });
            }

            window.initOBUApp();
            finishProgress();
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            finishProgress();
            window.location.href = targetUrl;
        }
    }

    // Clear cache on any form submit so fresh server state is fetched afterward
    document.addEventListener('submit', function () {
        prefetchCache.clear();
    });

    // Prefetch on hover or touchstart
    const prefetchHandler = function (e) {
        const link = e.target && e.target.closest ? e.target.closest('a') : null;
        if (!isEligibleLink(link) || !isPrefetchable(link.href)) return;
        fetchPage(link.href).catch(() => {});
    };
    document.addEventListener('pointerenter', prefetchHandler, { capture: true, passive: true });
    document.addEventListener('touchstart', prefetchHandler, { capture: true, passive: true });

    // Intercept normal link clicks for instant smooth transitions
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented) return;
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

        const link = e.target && e.target.closest ? e.target.closest('a') : null;
        if (!isEligibleLink(link)) return;

        e.preventDefault();
        navigateTo(link.href, true);
    });

    // Support browser Back & Forward smoothly
    window.addEventListener('popstate', function () {
        navigateTo(window.location.href, false);
    });
}
