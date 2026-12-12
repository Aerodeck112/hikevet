# Ce date personale prelucrează site-ul HiKeVet

Inventar tehnic pentru avocatul care redactează politica de confidențialitate. Descrie ce face codul site-ului (versiunea 0.8.8). Nu este textul politicii și nu este un aviz juridic. Temeiul legal, duratele de păstrare și formulările le stabilește avocatul împreună cu clinica.

Operator: FEST4PETS SRL, Clinica Veterinară HiKeVet, Str. Băneasa nr. 23, Târgu Mureș (datele exacte din documentele firmei).

## Unde se colectează datele

| Unde | Ce date | Pentru ce | Cine le primește |
| --- | --- | --- | --- |
| Cerere de programare (/programare) | nume, telefon, email (opțional), numele și specia animalului, observații libere (pot conține informații despre sănătatea animalului) | stabilirea programării, telefon sau email de confirmare | recepția (emailuri interne), clientul (email, dacă l-a dat) |
| Formular de contact | nume, email, telefon (opțional), mesaj | răspuns la mesaj | emailurile clinicii |
| Cont de client | email, parolă (stocată criptat ireversibil), nume, telefon; animalele, tratamentele, Wallet și puncte | acces la istoric, abonament, Wallet | clientul și personalul clinicii |
| Contract de abonament | nume, adresă, **CNP**, **seria și numărul cărții de identitate**, telefon, email, semnătură olografă desenată pe ecran; datele animalului (specie, rasă, greutate, vârstă, afecțiuni cronice) | încheierea și executarea contractului (PDF semnat) | clinica; datele contractului, inclusiv CNP-ul, sunt criptate în baza de date |
| Consimțăminte semnate pe tableta din recepție | nume, telefon, adresă, CI, CNP, email, date despre animal și intervenție, semnătură | consimțământul informat pentru proceduri | dosarul clinicii (PDF); datele și semnăturile sunt criptate în baza de date |
| Campania de sterilizare (istoric) | datele proprietarului, copii ale actului de identitate, date despre animal | dosarele campaniei și rapoartele către Primărie | clinica, Primăria (rapoarte) |
| Plata online (Stripe, dacă e pornită) | suma, emailul; datele cardului rămân la Stripe, nu ajung pe serverul site-ului | plata Wallet / abonament | Stripe (procesator de plăți, SUA/UE) |
| Asistentul de chat (dacă e pornit din admin) | întrebarea scrisă de vizitator și răspunsul; asistentul este instruit să nu ceară CNP, card sau parole | răspunsuri despre clinică | Anthropic (furnizorul modelului AI, SUA); întrebările se păstrează în jurnalul asistentului |
| Statistici (Google Analytics / Tag Manager, dacă se completează ID-ul) | date de navigare, apăsări pe „Programează” și pe telefon, cerere trimisă; pornesc doar după acordul din bannerul de cookie-uri (consent mode, implicit refuzat) | măsurarea programărilor | Google (SUA) |

## Alte prelucrări tehnice

- **Jurnal de audit**: acțiunile din panoul de administrare și unele acțiuni ale clienților se înregistrează cu adresa IP. Câmpurile sensibile (parole, CNP, CI, semnături) nu se scriu în jurnal.
- **Emailuri trimise**: se păstrează un jurnal (destinatar, subiect, dată).
- **Copii de siguranță**: baza de date se salvează zilnic, la 02:15. Se păstrează ultimele 14 copii.
- **Cookie-uri**: sesiunea (necesară), protecția formularelor (necesară) și, doar cu acord, statisticile Google.
- **Hartă**: pagina Contact încarcă o hartă Google Maps (Google poate seta cookie-uri proprii).

## Întrebări pentru avocat

1. Contractul de abonament are nevoie de CNP și de datele din buletin, sau ajung numele, adresa și telefonul? Dacă nu e nevoie, scoaterea lor scade riscul și scurtează formularul (schimbarea se face în contract și în formular).
2. Cât timp se păstrează cererile de programare neonorate, mesajele de contact, jurnalul asistentului și copiile actelor de identitate din campanie?
3. Ce temei legal se trece pentru fiecare rând din tabel (contract, obligație legală, consimțământ, interes legitim)?
4. Transferurile în afara UE (Stripe, Anthropic, Google): ce mențiuni trebuie făcute?
5. Politica magazinului pet-market.ro (aceeași firmă) poate fi punct de plecare, dar acoperă doar comenzile și newsletterul.

După ce textul e gata: în panou, Pagini → „Politica de confidențialitate” → lipiți textul → Publicat. Linkurile din toate formularele și din subsol funcționează imediat.
