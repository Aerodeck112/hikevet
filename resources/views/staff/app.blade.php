<!doctype html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>HiKeVet Echipa</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1f1638">
    <link rel="manifest" href="{{ url('/flux/manifest.webmanifest') }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    {{-- Daca scriptul paginii nu porneste (browser intern prea vechi), arata un mesaj in loc de ecran alb si
         trimite detaliile in jurnal (Sistem → Erori). Scris in JavaScript vechi, ca sa ruleze pe orice telefon. --}}
    <script>
    (function () {
        var errs = [];
        function note(text) { if (errs.indexOf(text) < 0) errs.push(text); }
        window.addEventListener('error', function (e) {
            var t = e.target;
            if (t && t !== window && (t.src || t.href)) { note('nu s-a încărcat ' + String(t.src || t.href).split('/').pop()); return; }
            note((e.message || 'eroare') + (e.filename ? ' (' + String(e.filename).split('/').pop() + ':' + e.lineno + ')' : ''));
        }, true);
        window.addEventListener('load', function () {
            setTimeout(function () {
                if (window.Alpine) return;
                var m = navigator.userAgent.match(/Chrome\/(\d+)/), box = document.getElementById('ec-fail');
                if (box) {
                    document.getElementById('ec-fail-ver').textContent = m ? 'Chrome ' + m[1] : 'necunoscută';
                    box.style.display = 'block';
                }
                try {
                    var x = new XMLHttpRequest();
                    x.open('POST', @js(url('/flux/jurnal')));
                    x.setRequestHeader('Content-Type', 'application/json');
                    x.setRequestHeader('X-CSRF-TOKEN', @js(csrf_token()));
                    x.send(JSON.stringify({ errors: errs.slice(0, 5) }));
                } catch (ignore) {}
            }, 4000);
        });
    })();
    </script>
    @vite(['resources/css/flux.css', 'resources/js/flux.js'])
</head>
<body class="ec-body">
<div class="ec" x-data="staffApp(@js([
        'csrf' => csrf_token(),
        'urls' => ['state' => url('/flux/stare'), 'pin' => url('/flux/pin'), 'lock' => url('/flux/blocare'), 'activity' => url('/flux/activitate'),
            'seen' => url('/flux/alerte/vazute'), 'create' => url('/flux/sarcini'), 'task' => url('/flux/sarcini/__ID__/__ACTION__'),
            'visit' => url('/flux/vizite/__ID__/__ACTION__')],
    ]))" x-cloak>

    <p class="ec-loading" x-show="!s">Se încarcă…</p>

    {{-- ===================== ECRAN BLOCAT ===================== --}}
    <section class="ec-lock" x-show="s && s.locked" aria-labelledby="lock-title">
        <header class="ec-lock-head">
            <img src="{{ asset('media/brand/logo-alb.webp') }}" alt="Clinica HiKeVet" class="ec-lock-logo">
            <span class="ec-device" x-text="s?.device"></span>
        </header>

        <template x-for="u in (s?.urgent || [])" :key="u.id">
            <div class="ec-urgent-banner" role="alert">
                <b>URGENȚĂ</b> <span x-text="u.where"></span> · <span x-text="u.age"></span>
                <small>Deblocați cu PIN-ul pentru a prelua.</small>
            </div>
        </template>

        <div x-show="!pickId">
            <h1 id="lock-title" class="ec-lock-title">Cine ești?</h1>
            <p class="ec-muted" x-show="s && s.roster && !s.roster.length">Nimeni nu are încă PIN. Administratorul îl setează din Personal și roluri.</p>
            <ul class="ec-roster">
                <template x-for="r in (s?.roster || [])" :key="r.id">
                    <li><button type="button" class="ec-person" @click="pick(r.id)">
                        <span class="ec-avatar" x-text="r.initials" aria-hidden="true"></span>
                        <span><b x-text="r.name"></b><small x-text="r.role"></small></span>
                    </button></li>
                </template>
            </ul>
        </div>

        <div x-show="pickId" class="ec-pin">
            <button type="button" class="ec-link" @click="pickId = null">← Altă persoană</button>
            <h1 class="ec-lock-title" x-text="picked ? picked.name : ''"></h1>
            <p class="ec-muted">Introdu PIN-ul tău</p>
            <div class="ec-dots" aria-live="polite" :aria-label="pin.length + ' cifre introduse'">
                <template x-for="i in Math.max(4, pin.length)" :key="i"><span :class="i <= pin.length ? 'on' : ''"></span></template>
            </div>
            <p class="ec-error" role="alert" x-text="pinError" x-show="pinError"></p>
            <div class="ec-keypad">
                <template x-for="d in ['1','2','3','4','5','6','7','8','9']" :key="d">
                    <button type="button" @click="digit(d)" x-text="d"></button>
                </template>
                <button type="button" @click="back()" aria-label="Șterge ultima cifră">⌫</button>
                <button type="button" @click="digit('0')">0</button>
                <button type="button" class="ec-key-ok" @click="submitPin()" :disabled="pin.length < 4 || busy" aria-label="Deblochează">OK</button>
            </div>
        </div>
    </section>

    {{-- ===================== APLICATIA ===================== --}}
    <section class="ec-app" x-show="s && !s.locked">
        <header class="ec-top">
            <span class="ec-avatar ec-avatar--sm" x-text="s?.me?.initials" aria-hidden="true"></span>
            <span class="ec-me"><b x-text="s?.me?.name"></b><small x-text="s?.me?.role"></small></span>
            <button type="button" class="ec-bell" @click="sheet = {type: 'alerts'}; markSeen()" :aria-label="'Alerte: ' + unseen.length + ' necitite'">
                🔔<span x-show="unseen.length" x-text="unseen.length"></span>
            </button>
            <button type="button" class="ec-lockbtn" @click="lock()">Blochează</button>
        </header>

        <nav class="ec-tabs" role="tablist" aria-label="Secțiuni">
            <button type="button" role="tab" :aria-selected="tab === 'tasks'" @click="tab = 'tasks'">Sarcini <span x-text="(s?.mine?.length || 0) + (s?.open?.length || 0)"></span></button>
            <button type="button" role="tab" x-show="s?.me?.can?.validate" :aria-selected="tab === 'validate'" @click="tab = 'validate'">De validat <span x-text="s?.validate?.length || 0"></span></button>
            <button type="button" role="tab" x-show="s?.me?.can?.visits || s?.me?.can?.validate" :aria-selected="tab === 'visits'" @click="tab = 'visits'">Pacienți <span x-text="s?.visits?.length || 0"></span></button>
        </nav>

        <main class="ec-main">
            {{-- Sarcini --}}
            <div x-show="tab === 'tasks'">
                <h2 class="ec-h2">Ale mele</h2>
                <p class="ec-empty" x-show="!s?.mine?.length">Nicio sarcină preluată.</p>
                <template x-for="t in (s?.mine || [])" :key="'m' + t.id">
                    <article class="ec-card" :class="[pclass(t.priority), t.overdue ? 'is-late' : '', t.status === 'retrimisa' ? 'is-returned' : '']">
                        <button type="button" class="ec-card-main" @click="open(t)">
                            <span class="ec-pill" :class="pclass(t.priority)" x-text="t.priorityLabel"></span>
                            <span class="ec-status" x-text="t.statusLabel"></span>
                            <b x-text="t.title"></b>
                            <small x-text="[t.patient, t.room].filter(Boolean).join(' · ') || 'Administrativ'"></small>
                            <small class="ec-late" x-show="t.overdue" x-text="'Termen depășit (' + t.overdue + ')'"></small>
                            <small class="ec-late" x-show="t.statusNote" x-text="t.statusNote"></small>
                        </button>
                        <div class="ec-card-actions">
                            <button type="button" class="ec-btn ec-btn--ink" x-show="t.can.start" @click="act(t, 'incepe')">Începe</button>
                            <button type="button" class="ec-btn ec-btn--green" x-show="t.can.complete" @click="open(t)">Execută</button>
                            <button type="button" class="ec-btn" x-show="t.can.unblock" @click="act(t, 'deblocheaza')">Deblochează</button>
                        </div>
                    </article>
                </template>

                <h2 class="ec-h2">De preluat</h2>
                <p class="ec-empty" x-show="!s?.open?.length">Nimic de preluat acum.</p>
                <template x-for="t in (s?.open || [])" :key="'o' + t.id">
                    <article class="ec-card" :class="[pclass(t.priority), t.overdue ? 'is-late' : '']">
                        <button type="button" class="ec-card-main" @click="open(t)">
                            <span class="ec-pill" :class="pclass(t.priority)" x-text="t.priorityLabel"></span>
                            <span class="ec-status" x-text="'de ' + t.age"></span>
                            <b x-text="t.title"></b>
                            <small x-text="[t.patient, t.room].filter(Boolean).join(' · ') || 'Administrativ'"></small>
                            <small x-show="t.designated" x-text="'Desemnată: ' + t.designated"></small>
                        </button>
                        <div class="ec-card-actions"><button type="button" class="ec-btn ec-btn--yellow" @click="act(t, 'preia')" :disabled="busy">Preia</button></div>
                    </article>
                </template>

                <template x-if="s?.upcoming?.length">
                    <div>
                        <h2 class="ec-h2">Urmează</h2>
                        <template x-for="t in s.upcoming" :key="'u' + t.id">
                            <div class="ec-row"><b x-text="t.scheduled"></b> <span x-text="t.title"></span> <small x-text="t.patient || ''"></small></div>
                        </template>
                    </div>
                </template>

                <template x-if="s?.others?.length">
                    <div>
                        <h2 class="ec-h2">Preluate de colegi</h2>
                        <template x-for="t in s.others" :key="'x' + t.id">
                            <button type="button" class="ec-row ec-row--btn" @click="open(t)">
                                <span class="ec-pill" :class="pclass(t.priority)" x-text="t.priorityLabel"></span> <span x-text="t.title"></span>
                                <small x-text="(t.assignee || '') + ' · ' + t.statusLabel"></small>
                            </button>
                        </template>
                    </div>
                </template>
            </div>

            {{-- Validare --}}
            <div x-show="tab === 'validate'">
                <h2 class="ec-h2">Așteaptă validarea ta</h2>
                <p class="ec-empty" x-show="!s?.validate?.length">Nimic de validat.</p>
                <template x-for="t in (s?.validate || [])" :key="'v' + t.id">
                    <article class="ec-card">
                        <button type="button" class="ec-card-main" @click="open(t)">
                            <span class="ec-status" x-text="'Executată de ' + (t.assignee || '–')"></span>
                            <b x-text="t.title"></b>
                            <small x-text="t.patient || ''"></small>
                        </button>
                        <div class="ec-card-actions">
                            <button type="button" class="ec-btn ec-btn--green" @click="act(t, 'valideaza')">Validează</button>
                            <button type="button" class="ec-btn" @click="ask(t, 'retrimite', 'De ce trebuie corectată?')">Retrimite</button>
                        </div>
                    </article>
                </template>
            </div>

            {{-- Pacienti --}}
            <div x-show="tab === 'visits'">
                <h2 class="ec-h2">Pacienți în clinică</h2>
                <p class="ec-empty" x-show="!s?.visits?.length">Niciun pacient activ.</p>
                <template x-for="v in (s?.visits || [])" :key="'p' + v.id">
                    <button type="button" class="ec-card ec-card--visit" :class="v.priority === 'urgenta' ? 'ec-p--urgenta' : ''" @click="openVisit(v)">
                        <span class="ec-stage" :class="'ec-stage--' + v.stageKey" x-text="v.stage"></span>
                        <b x-text="v.pet"></b>
                        <small x-text="[v.room, v.doctor, v.minutes + ' min'].filter(Boolean).join(' · ')"></small>
                        <small x-show="v.openTasks" x-text="v.openTasks + ' sarcini active'"></small>
                    </button>
                </template>
                <h2 class="ec-h2">Încăperi</h2>
                <div class="ec-rooms">
                    <template x-for="r in (s?.rooms || [])" :key="'r' + r.id">
                        <div class="ec-room" :class="'ec-room--' + r.status"><b x-text="r.name"></b><small x-text="r.statusLabel"></small></div>
                    </template>
                </div>
            </div>
        </main>

        <button type="button" class="ec-fab" x-show="s?.me?.can?.manage" @click="newTask()" aria-label="Sarcină nouă">+ Sarcină</button>
    </section>

    {{-- ===================== URGENTA PE TOT ECRANUL ===================== --}}
    <div class="ec-overlay" x-show="urgentOverlay" role="alertdialog" aria-modal="true" aria-labelledby="urg-title">
        <template x-if="urgentOverlay">
            <div class="ec-overlay-box">
                <p class="ec-overlay-kicker">URGENȚĂ · NEPRELUATĂ</p>
                <h2 id="urg-title" x-text="urgentOverlay.title"></h2>
                <p x-text="[urgentOverlay.room, urgentOverlay.patient].filter(Boolean).join(' · ')"></p>
                <p class="ec-overlay-age" x-text="'de ' + urgentOverlay.age"></p>
                <button type="button" class="ec-btn ec-btn--big" @click="act(urgentOverlay, 'preia')" :disabled="busy">PREIA</button>
                <button type="button" class="ec-link ec-link--light" @click="later(urgentOverlay)">Nu pot acum (alerta revine)</button>
            </div>
        </template>
    </div>

    {{-- ===================== FOI DE JOS ===================== --}}
    <div class="ec-sheet-wrap" x-show="sheet && s && !s.locked" @keydown.escape.window="sheet = null">
        <div class="ec-sheet-bg" @click="sheet = null"></div>
        <div class="ec-sheet" role="dialog" aria-modal="true">
            <button type="button" class="ec-sheet-close" @click="sheet = null" aria-label="Închide">×</button>

            {{-- detaliu sarcina --}}
            <template x-if="sheet && sheet.type === 'task'">
                <div>
                    <span class="ec-pill" :class="pclass(sheet.task.priority)" x-text="sheet.task.priorityLabel"></span>
                    <span class="ec-status" x-text="sheet.task.statusLabel"></span>
                    <h2 class="ec-sheet-title" x-text="sheet.task.title"></h2>
                    <p class="ec-muted" x-text="[sheet.task.patient, sheet.task.owner, sheet.task.room].filter(Boolean).join(' · ') || 'Administrativ'"></p>
                    <p class="ec-muted" x-show="sheet.task.assignee" x-text="'Responsabil: ' + sheet.task.assignee + (sheet.task.participants.length ? ' · cu ' + sheet.task.participants.join(', ') : '')"></p>
                    <p class="ec-note" x-show="sheet.task.statusNote" x-text="sheet.task.statusNote"></p>
                    <p class="ec-instr" x-show="sheet.task.instructions" x-text="sheet.task.instructions"></p>

                    <template x-if="sheet.task.can.complete">
                        <form @submit.prevent="complete(sheet.task)" class="ec-form">
                            <template x-for="c in sheet.task.checklist" :key="c.key">
                                <div class="ec-field">
                                    <template x-if="c.type === 'check'">
                                        <label class="ec-check"><input type="checkbox" x-model="results[c.key]"> <span x-text="c.label + (c.required ? ' *' : '')"></span></label>
                                    </template>
                                    <template x-if="c.type !== 'check'">
                                        <label><span x-text="c.label + (c.unit ? ' (' + c.unit + ')' : '') + (c.required ? ' *' : '')"></span>
                                            <input :inputmode="c.type === 'number' ? 'decimal' : 'text'" x-model="results[c.key]"></label>
                                    </template>
                                </div>
                            </template>
                            <label class="ec-field"><span>Observații</span><textarea rows="2" x-model="notes"></textarea></label>
                            <button type="submit" class="ec-btn ec-btn--green ec-btn--wide" :disabled="busy">Marchează executată</button>
                        </form>
                    </template>
                    <template x-if="!sheet.task.can.complete && Object.keys(sheet.task.results || {}).length">
                        <dl class="ec-results">
                            <template x-for="c in sheet.task.checklist" :key="'r' + c.key">
                                <div><dt x-text="c.label"></dt><dd x-text="c.type === 'check' ? (sheet.task.results[c.key] ? '✓' : '–') : ((sheet.task.results[c.key] ?? '–') + (c.unit ? ' ' + c.unit : ''))"></dd></div>
                            </template>
                        </dl>
                    </template>

                    <div class="ec-sheet-actions">
                        <button type="button" class="ec-btn ec-btn--yellow" x-show="sheet.task.can.claim" @click="act(sheet.task, 'preia')">Preia</button>
                        <button type="button" class="ec-btn ec-btn--ink" x-show="sheet.task.can.start" @click="act(sheet.task, 'incepe')">Începe</button>
                        <button type="button" class="ec-btn ec-btn--green" x-show="sheet.task.can.validate" @click="act(sheet.task, 'valideaza')">Validează</button>
                        <button type="button" class="ec-btn" x-show="sheet.task.can.validate" @click="ask(sheet.task, 'retrimite', 'De ce trebuie corectată?')">Retrimite</button>
                        <button type="button" class="ec-btn" x-show="sheet.task.can.help" @click="ask(sheet.task, 'ajutor', 'Ce ajutor îți trebuie?')">Cere ajutor</button>
                        <button type="button" class="ec-btn" x-show="sheet.task.can.join" @click="act(sheet.task, 'participa')">Particip și eu</button>
                        <button type="button" class="ec-btn" x-show="sheet.task.can.block" @click="ask(sheet.task, 'blocheaza', 'De ce este blocată?')">Blochează</button>
                        <button type="button" class="ec-btn" x-show="sheet.task.can.unblock" @click="act(sheet.task, 'deblocheaza')">Deblochează</button>
                        <button type="button" class="ec-btn" x-show="sheet.task.can.transfer" @click="ask(sheet.task, 'transfera', 'Transferă sarcina')">Transferă</button>
                        <button type="button" class="ec-btn ec-btn--danger" x-show="sheet.task.can.cancel" @click="ask(sheet.task, 'anuleaza', 'De ce se anulează?')">Anulează</button>
                    </div>
                </div>
            </template>

            {{-- motiv (blocare, transfer, anulare, retrimitere, ajutor) --}}
            <template x-if="sheet && sheet.type === 'reason'">
                <form @submit.prevent="submitReason()" class="ec-form">
                    <h2 class="ec-sheet-title" x-text="sheet.title"></h2>
                    <p class="ec-muted" x-text="sheet.task.title"></p>
                    <template x-if="sheet.action === 'transfera'">
                        <label class="ec-field"><span>Către</span>
                            <select x-model="transferTo">
                                <option value="">Înapoi la echipă (o poate prelua oricine)</option>
                                <template x-for="c in s.colleagues" :key="c.id"><option :value="c.id" x-text="c.name"></option></template>
                            </select>
                        </label>
                    </template>
                    <label class="ec-field"><span x-text="sheet.action === 'ajutor' ? 'Mesaj (opțional)' : 'Motiv (obligatoriu)'"></span>
                        <textarea rows="3" x-model="reason" :required="sheet.action !== 'ajutor'"></textarea></label>
                    <button type="submit" class="ec-btn ec-btn--ink ec-btn--wide" :disabled="busy">Trimite</button>
                </form>
            </template>

            {{-- sarcina noua --}}
            <template x-if="sheet && sheet.type === 'new'">
                <form @submit.prevent="createTask()" class="ec-form">
                    <h2 class="ec-sheet-title">Sarcină nouă</h2>
                    <label class="ec-field" x-show="s.templates.length"><span>Șablon</span>
                        <select x-model="form.template_id" @change="pickTemplate()">
                            <option value="">Fără șablon</option>
                            <template x-for="t in s.templates" :key="t.id"><option :value="t.id" x-text="t.name"></option></template>
                        </select>
                    </label>
                    <label class="ec-field"><span>Ce trebuie făcut</span><input x-model="form.title" maxlength="155" :required="!form.template_id" placeholder="ex. Recoltare sânge"></label>
                    <label class="ec-field"><span>Pacient</span>
                        <select x-model="form.visit_id">
                            <option value="">Fără pacient (administrativ)</option>
                            <template x-for="v in s.visits" :key="v.id"><option :value="v.id" x-text="v.title"></option></template>
                        </select>
                    </label>
                    <div class="ec-grid2">
                        <label class="ec-field"><span>Prioritate</span>
                            <select x-model="form.priority"><option value="urgenta">URGENȚĂ</option><option value="prioritara">Prioritară</option><option value="normala">Normală</option></select>
                        </label>
                        <label class="ec-field"><span>La ora (opțional)</span><input type="time" x-model="form.scheduled_at"></label>
                    </div>
                    <label class="ec-field"><span>Cine o poate prelua</span>
                        <select x-model="form.eligible_role"><template x-for="g in s.groups" :key="g.key"><option :value="g.key" x-text="g.label"></option></template></select>
                    </label>
                    <label class="ec-field"><span>Desemnată unei persoane (opțional)</span>
                        <select x-model="form.assigned_to"><option value="">Nimeni anume</option><template x-for="c in s.colleagues" :key="c.id"><option :value="c.id" x-text="c.name"></option></template></select>
                    </label>
                    <label class="ec-field"><span>Instrucțiuni</span><textarea rows="2" x-model="form.instructions"></textarea></label>
                    <label class="ec-check" x-show="form.visit_id && s.me.can.validate"><input type="checkbox" x-model="form.requires_validation"> Cere validarea mea după execuție</label>
                    <button type="submit" class="ec-btn ec-btn--yellow ec-btn--wide" :disabled="busy">Creează și anunță</button>
                </form>
            </template>

            {{-- vizita --}}
            <template x-if="sheet && sheet.type === 'visit'">
                <div class="ec-form">
                    <span class="ec-stage" :class="'ec-stage--' + sheet.visit.stageKey" x-text="sheet.visit.stage"></span>
                    <h2 class="ec-sheet-title" x-text="sheet.visit.title"></h2>
                    <p class="ec-muted" x-text="[sheet.visit.room, sheet.visit.doctor].filter(Boolean).join(' · ')"></p>
                    <template x-if="s.me.can.visits">
                        <div>
                            <label class="ec-field"><span>Încăpere</span>
                                <select x-model="sheet.room"><option value="">Alege…</option>
                                    <template x-for="r in s.rooms" :key="r.id"><option :value="r.id" x-text="r.name + ' – ' + r.statusLabel"></option></template></select>
                            </label>
                            <div class="ec-sheet-actions">
                                <button type="button" class="ec-btn ec-btn--ink" @click="visitAct('cheama')">Cheamă în consult</button>
                                <button type="button" class="ec-btn" @click="visitAct('muta')" :disabled="!sheet.room">Mută aici</button>
                                <button type="button" class="ec-btn" @click="visitAct('investigatii')">Investigații</button>
                                <button type="button" class="ec-btn" @click="visitAct('consultatie')">Înapoi la consult</button>
                                <button type="button" class="ec-btn" x-show="s.me.can.manage" @click="newTask(sheet.visit)">+ Sarcină</button>
                            </div>
                        </div>
                    </template>
                    <template x-if="s.me.can.clinical">
                        <div class="ec-close-clinical">
                            <ul class="ec-blockers" x-show="sheet.blockers.length"><template x-for="b in sheet.blockers" :key="b"><li x-text="b"></li></template></ul>
                            <label class="ec-field" x-show="sheet.blockers.length"><span>Derogare: motiv (obligatoriu)</span><textarea rows="2" x-model="sheet.note"></textarea></label>
                            <button type="button" class="ec-btn ec-btn--green ec-btn--wide" @click="visitAct('incheie')">Încheie medical → De încasat</button>
                        </div>
                    </template>
                </div>
            </template>

            {{-- alerte --}}
            <template x-if="sheet && sheet.type === 'alerts'">
                <div>
                    <h2 class="ec-sheet-title">Alerte (ultimele 30 de minute)</h2>
                    <p class="ec-empty" x-show="!s.alerts.length">Nicio alertă.</p>
                    <ul class="ec-alerts">
                        <template x-for="a in s.alerts" :key="a.id">
                            <li :class="'ec-alert--' + a.priority"><small x-text="a.at"></small> <b x-text="a.title"></b> <span x-text="a.body || ''"></span></li>
                        </template>
                    </ul>
                </div>
            </template>
        </div>
    </div>

    <div class="ec-toast" :class="toastBad ? 'is-bad' : ''" x-show="toast" x-text="toast" role="status" aria-live="polite"></div>
</div>
<div id="ec-fail" style="display:none; padding: 48px 24px; font-family: sans-serif; color: #1f1638;">
    <h1 style="font-size: 26px; margin: 0 0 12px;">Pagina nu a pornit pe acest telefon</h1>
    <p style="font-size: 17px; line-height: 1.45;">Browserul intern al telefonului (Android System WebView) are versiunea <b id="ec-fail-ver">necunoscută</b> și nu poate rula aplicația. Detaliile au ajuns în admin, la Sistem → Erori.</p>
    <p style="font-size: 17px; line-height: 1.45;">Anunțați administratorul. Trebuie actualizat „Android System WebView” din Magazin Play.</p>
    <button type="button" onclick="location.reload()" style="margin-top: 16px; font-size: 18px; padding: 14px 22px; border: 0; border-radius: 14px; background: #ffc21f; color: #1f1638;">Încearcă din nou</button>
</div>
</body>
</html>
