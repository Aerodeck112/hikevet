import Alpine from 'alpinejs';

/**
 * Aplicatia echipei pe telefoanele clinicii: ecran blocat cu PIN, sarcini, validari, pacienti, alerte cu vibratie si
 * sunet. Serverul decide repetarea alertelor; telefonul doar le afiseaza. Vazut nu inseamna preluat.
 */
function staffApp(cfg) {
    return {
        s: null, busy: false, toast: '', toastBad: false, tab: 'tasks',
        pickId: null, pin: '', pinError: '',
        sheet: null, form: {}, results: {}, notes: '', reason: '', transferTo: '',
        dismissed: {}, lastAlertId: Number(localStorage.getItem('hv-ec-last-alert') || 0),
        lastTouch: Date.now(), lastPing: 0, alarmOn: false, lastLockedRing: 0, audio: null, timer: null,

        init() {
            this.poll();
            ['pointerdown', 'keydown'].forEach((ev) => window.addEventListener(ev, () => this.touched(), { passive: true }));
            setInterval(() => this.idleCheck(), 5000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this.poll(); });
        },

        // ---------- server ----------
        async call(url, body = null, method = 'POST') {
            const res = await fetch(url, {
                method, credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: body ? JSON.stringify(body) : null,
            });
            if (res.status === 401) { location.reload(); throw new Error('unpaired'); }
            if (res.status === 419) { location.reload(); throw new Error('csrf'); }
            const data = await res.json().catch(() => ({}));
            if (res.status === 423) { this.s = { ...(this.s || {}), locked: true }; this.poll(); throw new Error(data.message || 'Blocat'); }
            if (!res.ok) { const e = new Error(data.message || 'Nu a mers. Încercați din nou.'); e.details = data.details || []; throw e; }
            return data;
        },
        async poll() {
            clearTimeout(this.timer);
            try {
                const data = await this.call(cfg.urls.state, null, 'GET');
                this.apply(data);
            } catch (e) { /* retea cazuta: incercam din nou */ }
            this.timer = setTimeout(() => this.poll(), this.s && !this.s.locked ? 4000 : 5000);
        },
        // Aplicatia Android (HiKeVet Flux) suna cu volum maxim cat timp exista o urgenta nepreluata.
        native() { return window.HiKeVetApp || null; },
        syncAlarm() {
            const need = !!this.s && ((this.s.locked && this.s.urgent.length > 0) || !!this.urgentOverlay);
            // Cat timp urgenta e nepreluata, confirmam la fiecare citire (anuleaza oprirea automata pornita de push).
            if (!need && !this.alarmOn) return;
            this.alarmOn = need;
            try { need ? this.native()?.alarm(true) : this.native()?.stopAlarm(); } catch (e) { /* fara aplicatie */ }
        },
        apply(data) {
            const wasLocked = !this.s || this.s.locked;
            this.s = data;
            this.$nextTick(() => this.syncAlarm());
            try { this.native()?.setUser(data.locked ? '' : data.me.name); } catch (e) { /* fara aplicatie */ }
            if (data.locked) {
                this.sheet = null;
                if (data.urgent.length && Date.now() - this.lastLockedRing > 25000) { this.lastLockedRing = Date.now(); this.ring(true); }
                return;
            }
            if (wasLocked) this.lastTouch = Date.now();
            const fresh = data.alerts.filter((a) => a.id > this.lastAlertId && !a.seen);
            if (fresh.length) {
                this.ring(fresh.some((a) => a.priority === 'urgenta'));
                this.lastAlertId = Math.max(...data.alerts.map((a) => a.id));
                localStorage.setItem('hv-ec-last-alert', String(this.lastAlertId));
                // O alerta noua pentru aceeasi sarcina o readuce pe ecran, chiar daca a fost amanata.
                fresh.forEach((a) => { if (a.task) delete this.dismissed[a.task]; });
            }
            if (this.sheet && this.sheet.task) {
                const t = this.findTask(this.sheet.task.id);
                if (t) this.sheet.task = t;
            }
        },
        findTask(id) {
            if (!this.s || this.s.locked) return null;
            return [...this.s.mine, ...this.s.open, ...this.s.validate, ...this.s.upcoming, ...this.s.others].find((t) => t.id === id) || null;
        },
        get urgentOverlay() {
            if (!this.s || this.s.locked) return null;
            return this.s.open.find((t) => t.priority === 'urgenta' && t.can.claim && !this.dismissed[t.id]) || null;
        },
        get unseen() { return this.s && !this.s.locked ? this.s.alerts.filter((a) => !a.seen) : []; },

        // ---------- PIN ----------
        pick(id) { this.pickId = id; this.pin = ''; this.pinError = ''; this.unlockAudio(); },
        digit(d) { if (this.pin.length < 8) this.pin += d; this.pinError = ''; },
        back() { this.pin = this.pin.slice(0, -1); },
        get picked() { return this.s && this.s.roster ? this.s.roster.find((r) => r.id === this.pickId) : null; },
        async submitPin() {
            if (this.pin.length < 4 || this.busy) return;
            this.busy = true;
            try {
                const data = await this.call(cfg.urls.pin, { user_id: this.pickId, pin: this.pin });
                this.pickId = null; this.pin = ''; this.tab = 'tasks';
                this.lastAlertId = Math.max(this.lastAlertId, ...data.alerts.map((a) => a.id), 0);
                localStorage.setItem('hv-ec-last-alert', String(this.lastAlertId));
                this.apply(data);
            } catch (e) { this.pinError = e.message; this.pin = ''; navigator.vibrate?.(120); }
            this.busy = false;
        },
        async lock() {
            this.sheet = null;
            try { this.apply(await this.call(cfg.urls.lock)); } catch (e) { /* ignorat */ }
        },
        touched() {
            this.lastTouch = Date.now();
            if (this.s && !this.s.locked && Date.now() - this.lastPing > 30000) {
                this.lastPing = Date.now();
                this.call(cfg.urls.activity).catch(() => {});
            }
        },
        idleCheck() {
            if (this.s && !this.s.locked && Date.now() - this.lastTouch > this.s.autoLock * 1000) this.lock();
        },

        // ---------- alerte ----------
        unlockAudio() {
            try { this.audio = this.audio || new (window.AudioContext || window.webkitAudioContext)(); this.audio.resume(); } catch (e) { this.audio = null; }
        },
        ring(urgent) {
            if (this.native()) { try { this.native().beep(urgent); } catch (e) { /* ignorat */ } return; }
            navigator.vibrate?.(urgent ? [600, 200, 600, 200, 600] : [300, 150, 300]);
            if (!this.audio) return;
            const tones = urgent ? [880, 660, 880, 660] : [660, 880];
            tones.forEach((f, i) => {
                const o = this.audio.createOscillator(); const g = this.audio.createGain();
                o.frequency.value = f; o.type = 'square'; g.gain.value = 0.08;
                o.connect(g); g.connect(this.audio.destination);
                const t = this.audio.currentTime + i * 0.22; o.start(t); o.stop(t + 0.18);
            });
        },
        async markSeen() {
            const ids = this.unseen.map((a) => a.id);
            if (!ids.length) return;
            this.s.alerts.forEach((a) => { a.seen = true; });
            this.call(cfg.urls.seen, { ids }).catch(() => {});
        },
        later(task) { this.dismissed[task.id] = true; this.$nextTick(() => this.syncAlarm()); },

        // ---------- sarcini ----------
        open(task) {
            this.sheet = { type: 'task', task };
            this.results = { ...(task.results || {}) };
            task.checklist.forEach((c) => { if (!(c.key in this.results)) this.results[c.key] = c.type === 'check' ? false : ''; });
            this.notes = task.notes || '';
        },
        ask(task, action, title) { this.sheet = { type: 'reason', task, action, title }; this.reason = ''; this.transferTo = ''; },
        async act(task, action, extra = {}) {
            if (this.busy) return;
            this.busy = true;
            try {
                const data = await this.call(cfg.urls.task.replace('__ID__', task.id).replace('__ACTION__', action), extra);
                this.apply(data);
                const done = { preia: 'Preluată. E a ta.', incepe: 'Începută.', executa: 'Executată.', valideaza: 'Validată.', retrimite: 'Retrimisă pentru corectare.',
                    blocheaza: 'Blocată. Medicul a fost anunțat.', deblocheaza: 'Deblocată.', transfera: 'Transferată.', anuleaza: 'Anulată.', ajutor: 'Am cerut ajutor colegilor.', participa: 'Ești participant.' };
                this.say(done[action] || 'Gata.');
                if (action === 'preia') { this.tab = 'tasks'; const t = this.findTask(task.id); this.sheet = t ? { type: 'task', task: t } : null; if (t) this.open(t); }
                else if (['executa', 'valideaza', 'retrimite', 'anuleaza', 'transfera', 'blocheaza', 'ajutor'].includes(action)) this.sheet = null;
            } catch (e) { this.say(e.message + (e.details && e.details.length ? ': ' + e.details.join(', ') : ''), true); }
            this.busy = false;
        },
        complete(task) { this.act(task, 'executa', { results: this.results, notes: this.notes }); },
        submitReason() {
            const { task, action } = this.sheet;
            this.act(task, action, { note: this.reason, to: this.transferTo || null });
        },

        // ---------- sarcina noua / vizite ----------
        newTask(visit = null) {
            this.form = { template_id: '', title: '', visit_id: visit ? visit.id : '', priority: 'normala', eligible_role: 'medical', assigned_to: '', scheduled_at: '', instructions: '', requires_validation: false };
            this.sheet = { type: 'new' };
        },
        pickTemplate() {
            const t = this.s.templates.find((x) => String(x.id) === String(this.form.template_id));
            if (t) { this.form.priority = t.priority; if (!this.form.title) this.form.title = ''; }
        },
        async createTask() {
            if (this.busy) return;
            this.busy = true;
            try {
                const body = { ...this.form };
                if (body.scheduled_at) { const [h, m] = body.scheduled_at.split(':'); const d = new Date(); d.setHours(+h, +m, 0, 0); if (d < new Date()) d.setDate(d.getDate() + 1); body.scheduled_at = d.toISOString(); }
                this.apply(await this.call(cfg.urls.create, body));
                this.sheet = null; this.say('Sarcina a fost creată și anunțată.');
            } catch (e) { this.say(e.message, true); }
            this.busy = false;
        },
        openVisit(v) { this.sheet = { type: 'visit', visit: v, room: '', note: '', blockers: [] }; },
        async visitAct(action) {
            if (this.busy) return;
            this.busy = true;
            const v = this.sheet.visit;
            try {
                this.apply(await this.call(cfg.urls.visit.replace('__ID__', v.id).replace('__ACTION__', action), { room_id: this.sheet.room || null, note: this.sheet.note || null }));
                this.sheet = null; this.say('Gata.');
            } catch (e) {
                this.say(e.message, true);
                if (e.details && e.details.length) this.sheet.blockers = e.details;
            }
            this.busy = false;
        },

        say(text, bad = false) {
            this.toast = text; this.toastBad = bad;
            clearTimeout(this._t); this._t = setTimeout(() => { this.toast = ''; }, bad ? 6000 : 2600);
        },
        pclass(p) { return 'ec-p--' + p; },
    };
}

window.Alpine = Alpine;
Alpine.data('staffApp', staffApp);
Alpine.start();
