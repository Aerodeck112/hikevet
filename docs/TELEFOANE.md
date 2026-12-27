# Telefoanele echipei – ghid de instalare

Pentru telefoanele clinicii care rulează doar aplicația HiKeVet Flux (mod kiosk), cu notificări și PIN pentru
fiecare angajat. Recomandat: Android 12 sau mai nou, cu NFC (pentru ecusoanele de mai târziu).

## O singură dată: notificările push (Firebase)

Fără acest pas aplicația merge, dar alertele sună doar cât ecranul e aprins și aplicația e deschisă.

1. Intrați pe console.firebase.google.com cu contul Google al clinicii și creați un proiect (de exemplu
   „HiKeVet”). Google Analytics nu este necesar.
2. În proiect: „Adaugă o aplicație” → Android → numele pachetului **`ro.hikevet.flux`** → descărcați
   `google-services.json`. Pașii despre SDK se pot sări.
3. Setări proiect → Conturi de serviciu → „Generează o cheie privată nouă” → se descarcă un fișier JSON.
   Acesta este secret: nu îl trimiteți pe email sau chat.
4. În admin: Flux clinic → Telefoane echipă și setări → **Fișiere Firebase** → încărcați ambele fișiere.
   Starea „Notificări push” devine „pornite”.

## O singură dată: codul de mentenanță

Telefoane echipă și setări → **Cod de mentenanță** (6–12 cifre). Cu el, pe telefon, 7 atingeri în colțul din
stânga sus scot aplicația din kiosk 30 de minute (schimbarea rețelei Wi-Fi, setări).

## Pentru fiecare telefon

1. Resetați telefonul la setările din fabrică (un telefon nou e deja resetat).
2. În admin: **Cod QR pentru telefon nou** → numele telefonului și, opțional, rețeaua Wi-Fi și parola.
3. Pe primul ecran al telefonului („Bun venit”), atingeți de 6 ori același loc. Se deschide cititorul de coduri QR
   (dacă nu e conectat la internet, telefonul cere întâi rețeaua). Scanați codul de pe ecran.
4. Telefonul descarcă aplicația și o configurează. La final apare direct lista „Cine ești?” cu angajații care au
   PIN.
5. Verificați în admin, la „Telefoanele echipei”, că telefonul apare cu „aplicația 1.0.0” și „push activ”, apoi
   apăsați **Test push**.

Dacă telefonul refuză codul QR, verificați că data și ora sunt corecte și că adresa clinicii merge pe https.

**Ecran alb sau mesajul „Pagina nu a pornit pe acest telefon”.** Telefoanele activate prin QR nu au cont Google,
deci rămân cu browserul intern din fabrică („Android System WebView”). De la 0.9.6, pagina merge cu un browser
intern Chrome 64 sau mai nou. Dacă telefonul are unul mai vechi, mesajul arată versiunea, iar detaliile apar în
admin la **Sistem → Erori**. Cum actualizați browserul intern: intrați în mentenanță (7 atingeri în colțul stânga-sus
și codul de mentenanță), apoi Setări → Conturi → adăugați un cont Google al clinicii. În Magazin Play, actualizați
„Android System WebView” (pe unele telefoane Samsung și „Chrome”). La final, reporniți telefonul.

## PIN-uri

Telefoane echipă și setări → **PIN-urile echipei** → „Setează PIN” pentru fiecare angajat. Spuneți-i PIN-ul
direct. Fiecare își alege numele pe orice telefon și scrie PIN-ul; telefonul se blochează singur după 3 minute.

## Actualizări

Aplicația se actualizează singură când platforma primește o versiune nouă a ei (vine în pachetul de actualizare
al platformei). Nu trebuie făcut nimic pe telefoane.

## Un telefon pierdut sau defect

Admin → Telefoanele echipei → **Dezactivează**. Telefonul nu mai primește nimic și nu mai poate fi folosit. Pentru
a-l folosi din nou, resetați-l și scanați un cod QR nou.
