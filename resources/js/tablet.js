// Tableta de receptie: pauza cu slide-uri, ecran de start, tastatura pentru codul de 6 cifre.
// Intreaba serverul la 2 secunde ce are de facut; un document trimis din admin se deschide singur.
export function receptionTablet(config) {
    return {
        screen: config.signed ? 'done' : (config.codeError ? 'code' : 'idle'),
        slides: config.slides,
        index: 0,
        code: '',
        codeError: config.codeError || '',
        online: true,
        clock: '',
        lastTouch: Date.now(),
        slideTimer: null,
        wakeLock: null,
        version: config.version,

        init() {
            this.tick();
            setInterval(() => this.tick(), 1000);
            setInterval(() => this.poll(), 2000);
            this.poll();
            this.startSlide();
            if (this.screen === 'done') setTimeout(() => this.go('idle'), 9000);
            if (window.location.search) history.replaceState(null, '', window.location.pathname);
            ['pointerdown', 'keydown'].forEach((e) => window.addEventListener(e, () => { this.lastTouch = Date.now(); }, { passive: true }));
            this.keepAwake();
            document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') this.keepAwake(); });
            // Fara meniu la apasare lunga si fara zoom accidental.
            window.addEventListener('contextmenu', (e) => e.preventDefault());
        },

        async keepAwake() {
            try { if ('wakeLock' in navigator) this.wakeLock = await navigator.wakeLock.request('screen'); } catch (e) { /* tableta poate refuza; nu e grav */ }
        },

        tick() {
            const d = new Date();
            this.clock = d.toLocaleTimeString('ro-RO', { hour: '2-digit', minute: '2-digit' });
            const idleFor = (Date.now() - this.lastTouch) / 1000;
            if ((this.screen === 'home' || this.screen === 'code') && idleFor > config.idleSeconds) {
                this.go('idle');
            }
        },

        async poll() {
            try {
                const res = await fetch(config.stateUrl + '?screen=' + this.screen, { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
                if (res.status === 401) { window.location.reload(); return; }
                const data = await res.json();
                this.online = true;
                if (data.go) { window.location.href = data.go; return; }
                if (data.action === 'reload') { window.location.reload(); return; }
                if (data.action === 'idle') this.go('idle');
                if (data.version && data.version !== this.version && this.screen === 'idle') window.location.reload();
            } catch (e) {
                this.online = false;
            }
        },

        go(screen) {
            this.screen = screen;
            this.lastTouch = Date.now();
            if (screen === 'idle') { this.code = ''; this.codeError = ''; this.index = 0; this.startSlide(); } else { clearTimeout(this.slideTimer); }
        },

        wake() {
            if (this.screen === 'idle') this.go('home');
        },

        // ---- Pauza: slide-urile ruleaza pe rand; videoclipurile trec mai departe cand se termina.
        get slide() { return this.slides[this.index] || this.slides[0]; },

        startSlide() {
            clearTimeout(this.slideTimer);
            if (this.screen !== 'idle' || !this.slides.length) return;
            const s = this.slide;
            this.$nextTick(() => {
                const v = this.$root.querySelector('.tb-slide.is-on video');
                if (v) { v.currentTime = 0; v.muted = !config.videoSound; v.play().catch(() => { v.muted = true; v.play().catch(() => {}); }); }
            });
            const ms = Math.max(4, s.seconds || 9) * 1000;
            this.slideTimer = setTimeout(() => this.nextSlide(), s.type === 'video' ? Math.max(ms, 120000) : ms);
        },

        nextSlide() {
            this.index = (this.index + 1) % this.slides.length;
            this.startSlide();
        },

        videoEnded() { if (this.screen === 'idle') this.nextSlide(); },

        // ---- Codul de 6 cifre
        press(d) {
            this.codeError = '';
            if (this.code.length < 6) this.code += d;
            if (this.code.length === 6) this.$nextTick(() => this.$refs.codeForm.submit());
        },
        erase() { this.code = this.code.slice(0, -1); this.codeError = ''; },
    };
}
