import Alpine from 'alpinejs';
import focus from '@alpinejs/focus';
import { priceCalc, walletCalc } from './price-calc';
import { configurator } from './configurator';
import { signaturePad } from './signature';
import { receptionTablet } from './tablet';
import { initBuddies } from './buddies';
import { bookingForm } from './booking';
import { initFun } from './fun';
import { assistantChat } from './assistant';
import { accountTabs } from './account';

window.Alpine = Alpine;
Alpine.plugin(focus);

Alpine.data('priceCalc', priceCalc);
Alpine.data('walletCalc', walletCalc);
Alpine.data('configurator', configurator);
Alpine.data('signaturePad', signaturePad);
Alpine.data('receptionTablet', receptionTablet);
Alpine.data('bookingForm', bookingForm);
Alpine.data('assistantChat', assistantChat);
Alpine.data('accountTabs', accountTabs);

// Acord pentru masurare: Google Tag Manager / GA4 se incarca doar dupa accept.
Alpine.data('consent', () => ({
    visible: false,
    init() {
        const saved = localStorage.getItem('hv-consent');
        if (saved === 'yes') this.load();
        else if (saved !== 'no') this.visible = true;
        // Cat timp bannerul e deschis, butonul lui Hiko stie cat spatiu ocupa (pe telefon urca deasupra lui).
        const root = document.documentElement;
        const measure = () => root.style.setProperty('--consent-clear', Math.max(0, window.innerHeight - this.$el.getBoundingClientRect().top) + 'px');
        const sync = () => {
            root.classList.toggle('hv-consent-open', this.visible);
            if (this.visible) this.$nextTick(measure);
        };
        if ('ResizeObserver' in window) new ResizeObserver(() => this.visible && measure()).observe(this.$el);
        window.addEventListener('resize', () => this.visible && measure());
        this.$watch('visible', sync);
        sync();
    },
    choose(accepted) {
        localStorage.setItem('hv-consent', accepted ? 'yes' : 'no');
        this.visible = false;
        if (accepted) this.load();
    },
    load() {
        const cfg = window.hvTracking || {};
        window.gtag('consent', 'update', { analytics_storage: 'granted' });
        const add = (src) => { const s = document.createElement('script'); s.async = true; s.src = src; document.head.appendChild(s); };
        if (cfg.gtm) {
            window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
            add('https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(cfg.gtm));
        } else if (cfg.ga4) {
            add('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(cfg.ga4));
            window.gtag('js', new Date());
            window.gtag('config', cfg.ga4);
        }
    },
}));

// Pop-up-ul cu programul de sarbatori: o singura data pe vizitator pentru fiecare versiune a programului.
Alpine.data('hvNotice', (key) => ({
    open: false,
    init() {
        let seen = null;
        try { seen = localStorage.getItem('hv-notice'); } catch (e) { /* fara stocare: il aratam */ }
        if (seen !== key) setTimeout(() => { this.open = true; }, 900);
    },
    close() {
        this.open = false;
        try { localStorage.setItem('hv-notice', key); } catch (e) { /* nimic */ }
    },
}));

// Evenimente de conversie: un singur push per actiune, fara duplicate.
document.addEventListener('click', (event) => {
    const el = event.target.closest('[data-track]');
    if (el && window.dataLayer) window.dataLayer.push({ event: el.dataset.track });
});
window.hvTrack = (name, params = {}) => { if (window.dataLayer) window.dataLayer.push({ event: name, ...params }); };

Alpine.start();

// Pisica si cainele de pe paginile interioare, din footer si din paginile de eroare.
initBuddies();
initFun();

// Personajele, turul clinicii si episoadele: incarcate doar unde exista.
if (document.querySelector('[data-wall], [data-tour], [data-episodes]')) {
    import('./mural').then((m) => m.initMural());
}
