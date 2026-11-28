// Contul clientului: file (Acasa, Animale, Abonamente, Wallet, Istoric, Profil) legate de adresa (#wallet etc.),
// ca linkurile, butonul Inapoi si mesajele de dupa salvare sa deschida fila potrivita.
export function accountTabs(ids) {
    return {
        tab: ids[0],
        init() {
            const pick = () => {
                const hash = window.location.hash.slice(1);
                if (ids.includes(hash)) this.tab = hash;
            };
            pick();
            window.addEventListener('hashchange', pick);
        },
        go(id) {
            this.tab = id;
            history.replaceState(null, '', '#' + id);
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const top = this.$el.getBoundingClientRect().top + window.scrollY - 90;
            if (window.scrollY > top) window.scrollTo({ top, behavior: reduced ? 'auto' : 'smooth' });
            this.$nextTick(() => document.getElementById('tab-' + id)?.focus({ preventScroll: true }));
        },
    };
}
