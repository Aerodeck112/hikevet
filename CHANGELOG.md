# Jurnal de modificări

## 0.9.7 – 27.12.2026 – audit de securitate

- **Dependențe actualizate** (Laravel 13.49, Filament 5.12.7, Livewire 4.4.13, Symfony 7.4.27, Guzzle 8.9 și altele):
  `composer audit` nu mai găsește niciun avertisment de securitate (erau 101, în 24 de pachete).
- **Linkurile din emailuri** (setare/resetare parolă, activare cont) folosesc mereu adresa site-ului din configurare.
  Aplicația răspunde doar pe domeniul ei, deci un antet Host fals nu mai poate trimite linkul spre alt site.
- **Echipa** intră doar prin pagina de autentificare a panoului, unde se cere și codul 2FA, nu și prin formularul
  pentru clienți.
- **Conturile dezactivate** ies imediat din orice sesiune. La dezactivare sau la o parolă nouă se închid celelalte
  sesiuni și se anulează „ține-mă minte”.
- **Traducerile** (engleză, maghiară) trec prin același filtru HTML ca textele în română: un script strecurat
  într-o traducere nu mai ajunge pe site.
- **Migrarea din WordPress** primește doar fișiere-document în dosarul de import și doar nume de tabele sigure,
  numai prin https.
- **Codurile de 6 cifre** (consimțământ pe tabletă, asocierea telefoanelor și tabletelor) au o limită pe tot
  site-ul, nu doar pe IP. Codul de asociere se anulează după 10 încercări greșite. Ambele apar la Sistem → Erori.
- **Campania de sterilizare:** validarea pentru Primărie se poate face doar din secțiunea de validare.
- **Asistentul Hiko:** plafon zilnic pe tot site-ul (implicit 600 de întrebări). Limitele sunt numărate corect și
  în paralel, iar pentru IPv6 pe rețea. Răspunsurile „inventate” de vizitator în istoric se ignoră, linkurile
  rămân doar spre site, iar răspunsurile sunt mai scurte (cost mai mic).
- **Abonamente:** reducerea pentru al doilea animal se plătește online doar dacă celelalte animale au abonament
  activ. Altfel se confirmă la clinică.
- **Formulare:** formularul de contact are un marcaj de timp semnat. Confirmarea automată se trimite cel mult o dată
  pe oră pe adresă. Contactul, programările, contractele și autentificarea au și limite zilnice pe IP. Pentru același
  telefon pot exista cel mult 3 cereri de programare neconfirmate.
- **Cheile secrete** (Stripe, AI) rămân criptate și în cache.
- **Antete de securitate:** HSTS pe site-ul https și o politică CSP de bază (fără pluginuri, fără `<base>` străin,
  fără încadrare de alte site-uri).
- **Mai mici:**
  - Aplicația telefoanelor verifică vizibilitatea și la „ajutor” și „particip”.
  - PIN-ul super-administratorului îl poate seta doar el sau alt super-administrator.
  - Pachetul de actualizare încărcat nu mai poate fi schimbat din browser.
  - Exporturile CSV sunt protejate de formule Excel.
  - Documentele din fișa pacientului nu se mai suprascriu când au același nume.
  - Sold portofel: operațiile simultane sunt blocate.

## 0.9.6 – 27.12.2026

- **Reparat:** pe telefoanele echipei, pagina „Flux” rămânea albă după activare. Telefoanele activate prin QR nu au
  cont Google și rămân cu browserul intern din fabrică, care nu înțelegea scriptul paginii. Acum scriptul se
  construiește pentru browsere din 2018 încoace (Chrome 64+). Site-ul public folosește aceeași setare.
- Dacă pagina tot nu pornește, telefonul arată „Pagina nu a pornit pe acest telefon”, cu versiunea browserului
  intern, în loc de ecran alb. Detaliile ajung în admin la **Sistem → Erori**.
- La reactivarea unui telefon, pagina folosește tokenul nou chiar dacă a rămas cookie-ul activării vechi.

## 0.9.5 – 27.12.2026

- **Reparat:** „Flux clinic → Telefoane echipă și setări” dădea eroare 500 („There is no role named `assistant`”).
  La actualizarea la 0.9.0, migrarea a creat rolurile după lista veche, încărcată deja în memorie, așa că rolul
  „Asistent” și drepturile fluxului clinic n-au fost create. Afecta și lista „Personal” și repetarea alertelor.
  Acum se completează rolurile și drepturile lipsă, fără să se schimbe drepturile modificate deja de clinică.
- După fiecare actualizare viitoare, prima pagină deschisă (sau cron-ul) completează rolurile și drepturile noi cu
  codul abia instalat, ca problema să nu se repete. Completarea apare în jurnalul de audit.

## 0.9.4 – 27.12.2026

- Pagină nouă în admin, **Sistem → Erori**: ultimele erori ale aplicației (de exemplu cauza unei „erori 500”), fără
  acces la fișierele serverului. Adresele de email, numerele lungi și parolele sunt ascunse. Arată și dacă dosarul
  jurnalelor nu poate fi scris.

## 0.9.3 – 27.12.2026

- Bannerul de cookie-uri nu se mai suprapune cu butonul „Întreabă-l pe Hiko”: pe calculator stă în stânga jos, iar pe
  telefon butonul urcă deasupra bannerului cât timp acesta e deschis. Balonul cățelului de pe banner nu mai ajunge
  până la buton.

## 0.9.2 – 26.12.2026

- **Conectorul VITIM AI legat de platformă**: semnalul orar către panou (versiuni, spațiu liber pe disc) și
  remedierile SEO semnate (completează doar ce lipsește pe paginile publice). Nu trimite date despre clienți sau
  pacienți: formularele și asistentul de chat al panoului nu sunt conectate. Pornește doar după ce echipa VITIM pune
  codul de conectare în `.env` pe server; `VITIM_REMOTE_FIXES=false` oprește remedierile.

## 0.9.1 – 26.12.2026

### HiKeVet Flow, etapa 2: aplicația Android pentru telefoanele echipei
- **Aplicația HiKeVet Flux** (Android 10+, recomandat 12+) vine cu platforma. Un telefon resetat se configurează
  scanând un **cod QR** din admin (Flux clinic → Telefoane echipă și setări): descarcă aplicația, intră în **mod
  kiosk** (rulează doar HiKeVet) și ajunge singur la lista cu PIN-uri, fără niciun cod de scris.
- **Notificări push** prin Firebase: alertele ajung pe telefonul celui conectat chiar cu ecranul stins; urgențele
  nepreluate sună și pe telefoanele blocate. Telefonul se aprinde și sună cu alarma la volum maxim (și pe
  silențios) până preia cineva urgența. Notificările nu conțin date despre pacient.
- Fișierele Firebase se încarcă din admin („Fișiere Firebase”) și stau doar pe server. Fără ele, aplicația merge,
  dar alertele sună doar cât ecranul e aprins.
- **Actualizare automată** a aplicației pe telefoane când platforma primește o versiune nouă a ei.
- **Cod de mentenanță** pentru a scoate un telefon din kiosk 30 de minute (Wi-Fi, setări).
- În lista telefoanelor: versiunea aplicației, starea push și butonul „Test push”.
- Ghid pentru clinică: `docs/TELEFOANE.md`.

## 0.9.0 – 26.12.2026

### HiKeVet Flow, etapa 1: fluxul clinic și aplicația echipei
- **Vizita pacientului** e acum sursa unică pentru circuit: Programat → Sosit (în așteptare) → Consultație →
  Investigații → Validare → De încasat → Finalizat. Starea clinică, locul (încăperea), sarcinile și partea
  financiară sunt urmărite separat, cu istoric care nu se modifică. Panoul vechi „Flux recepție” merge mai departe
  și creează/închide aceeași vizită (fără dubluri).
- **Flux clinic** (ERP → Flux clinic): pacienții din clinică cu etapa și timpul în etapă, programările de azi
  încă nesosite („A sosit”), pacient neprogramat (cu triaj și prioritate), chemare în consult într-o încăpere,
  mutare, investigații, sarcini, **încheiere medicală** (blocată cât timp sunt sarcini obligatorii nefinalizate;
  se poate trece doar cu derogare motivată) și **închiderea vizitei**: încasat sau excepție cu motiv obligatoriu
  (abonament, fără cost, plată amânată, neprezentat, plecat înainte de final). Banii nu se încasează din aplicație.
- **Sarcini** cu prioritate (urgență, prioritară, normală, programată), cine le poate prelua, persoană desemnată,
  termene, listă de verificare (bife, valori cu unitate), validare de către medic, retrimitere pentru corectare
  (cu toate versiunile păstrate), transfer cu motiv, blocare, cerere de ajutor, sarcini repetate (monitorizări).
  **Preluarea e atomică**: dacă doi colegi apasă în același timp, unul singur o primește, iar celălalt vede cine
  a preluat-o.
- **Alerte repetate și escaladare**, după specificație: urgență la 30 s, medicul alertat după 1 min; prioritară
  2/5 min; normală 5/15 min; programată de la termen. „Văzut” nu oprește repetarea; doar preluarea. Sarcinile
  preluate dar neîncepute/nefinalizate la termen alertează din nou responsabilul și medicul. Intervalele se pot
  schimba din „Telefoane echipă și setări”.
- **Încăperi** cu stare (disponibil, ocupat, rezervat, curățare, indisponibil); după plecarea pacientului se
  creează automat sarcina de curățenie, iar încăperea redevine disponibilă când cineva o confirmă.
- **Aplicația echipei pe telefon** (`/flux`): telefonul se activează cu un cod de 6 cifre din admin; fiecare
  angajat își alege numele și intră cu **PIN-ul lui**, pe oricare telefon activat, și vede doar ce îi permit
  drepturile (asistent, recepție, medic). Urgența nepreluată acoperă tot ecranul, cu vibrație și sunet, până o
  preia cineva; pe ecranul blocat apare doar „URGENȚĂ” și locul, fără date despre pacient. PIN-ul nu merge fără
  telefon activat; 5 încercări greșite blochează contul 10 minute; un angajat e conectat pe un singur telefon;
  telefonul se blochează singur după 3 minute fără atingere.
- **Rol nou: Asistent / tehnician**. Permisiuni noi: vizite, încheiere medicală, lucru cu sarcini, coordonare
  sarcini, validare, setările fluxului.
- Pregătit pentru etapele următoare: aplicația Android în mod kiosk cu notificări push (etapa 2) și integrarea
  cu SoftVet/ERP (legături `softvet_ref` pe vizite și sarcini, serviciul din lista de prețuri pe sarcini și șabloane).
  Detalii în `docs/FLOW.md`.

## 0.8.10 – 24.12.2026

### Programul de sărbători se trece singur, cu imaginea
- La instalarea actualizării, site-ul își trece singur programul de sărbători trimis de clinică, fără nimic de
  completat în admin: joi 24.12 10:00–16:00; 25–27.12 închis; 28–30.12 program normal; 31.12–3.01 închis;
  4–5.01 program normal; 6–7.01 13:00–19:00; din 8.01 program normal. Se adaugă doar ce lipsește din Setări clinică
  (nu se șterge nimic) și numai dacă actualizarea se instalează până pe 7 ianuarie 2027.
- **Pop-up-ul arată imaginea cu programul** (cu Hiko și Raza), iar pagina Contact o arată la „Programul de sărbători”.
  Lista în text rămâne pentru cititoarele de ecran. Imaginea se poate schimba sau scoate din Setări clinică
  (câmpul „Imagine cu programul”); fără imagine, pop-up-ul arată lista generată din program.
- **Zilele închise trecute de clinică se aplică și fără programul săptămânal completat**: formularul de programare
  nu mai primește cereri în acele zile, iar în zilele cu program special oferă doar intervalul special.

## 0.8.9 – 24.12.2026

### Programul de sărbători pe site
- **Program special pe zile** în Setări clinică: o zi sau o perioadă cu intervalul ei (`2026-12-24 10:00-16:00`,
  `2027-01-06..2027-01-07 13:00-19:00`). Are prioritate față de zilele închise și de zilele libere legale, deci
  clinica poate fi deschisă și într-o zi liberă legală. Formularul de programare, banda „Azi” și Hiko (asistentul)
  folosesc intervalul special.
- **Pop-up cu programul de sărbători**, cu Hiko și Raza: se pornește din Setări clinică, secțiunea „Pop-up cu
  programul de sărbători”, cu data de început și ultima zi. Lista se face singură din programul special, zilele
  închise și zilele libere legale; zilele cu același program sunt grupate („Vineri – Duminică, 25 – 27 decembrie:
  Închis”), zilele trecute dispar, ziua de azi e marcată, iar la final apare „Din vineri, 8 ianuarie: program
  normal”. Fiecare vizitator îl vede o singură dată (până se schimbă programul); se închide cu butonul, cu X, cu
  Escape sau cu un clic în afară. După ultima zi nu mai apare deloc. În română, engleză și maghiară.
- Același program apare și pe pagina Contact, sub programul obișnuit, cât timp pop-up-ul e activ.

## 0.8.8 – 12.12.2026

### Remedieri din auditul site-ului (ce se putea face din cod)
- **Formularul de programare respectă programul clinicii.** Programul din Setări clinică (de exemplu
  `Mo-Fr 09:00-19:00`, `Sa 09:00-14:00`) decide ce zile și intervale se pot alege: zilele care nu apar în program
  sunt marcate „închis” și nu se pot selecta, iar intervalele se taie la ora de închidere (sâmbăta, în exemplu,
  rămân doar „Dimineața” 09:00–12:00 și „La prânz” 12:00–14:00). Serverul verifică la fel, deci nu mai ajung
  cereri pentru duminică sau pentru seara de sâmbătă. Fără program completat, formularul rămâne ca înainte.
- **Zile închise**: în Setări clinică se poate bifa „Închis în zilele libere legale” (inclusiv Paștele și Rusaliile
  ortodoxe, 6 și 7 ianuarie) și se pot trece zile sau perioade închise (`2026-12-24..2026-12-27`). Implicit
  bifa e oprită: clinica decide.
- **Emailul devine opțional** la programare; telefonul ajunge. Fără email, pagina de după trimitere spune că
  confirmarea vine la telefon și că linkul paginii arată starea cererii.
- **„Consult video (Video Vet)”** apare în lista de servicii din formular, iar butonul de pe pagina Video Vet
  îl preselectează. Cererea ajunge la recepție cu mențiunea în observații.
- **Informațiile pe care le caută un client nou**, lângă butoanele de programare (prima pagină, Contact, pagina
  de programare): deschis azi și până la ce oră, nota Google, parcarea și în cât timp sunați înapoi. Ultimele trei
  apar doar dacă le completează clinica în Setări clinică, secțiunea „Lângă butoanele de programare”.
  Promisiunea de a suna înapoi apare și deasupra butonului „Trimite cererea” și după trimitere.
- **Programul complet** apare pe pagina Contact (cu ancora `#program`) și în subsol.
- **Titluri**: pe prima pagină, sub „Clinica HiKeVet” apare orașul; titlul paginilor de servicii include orașul
  („Ecografie, Târgu Mureș – HiKeVet”), dacă serviciul nu are un titlu SEO propriu.
- **Jocul cu Hiko duce la o vizită**: de la a doua recompensă apare un link discret de programare, iar după a
  cincea un buton „Programează o vizită”. Clicurile se măsoară separat (`hiko_booking_click`).
- **Măsurare**: după o cerere înregistrată se trimite evenimentul `booking_submitted` (pe lângă apăsarea
  butonului). Statisticile pornesc când se completează ID-ul Google Analytics în Setări marketing.
- **Subsol**: „Tur 3D” apare doar când pagina are adresa turului și e publicată (nu mai arată vizitatorilor textul
  de administrare). „Politica de confidențialitate” apare automat când pagina e publicată.
- **Accesibilitate**: numărul de urgență de pe pagina de programare are contrast 5,6:1 (era 3,7:1); linkurile din
  firul de navigare sunt mai ușor de atins pe telefon.
- Asistentul de chat folosește programul din Setări și știe că formularul oferă doar intervalele din program.
- `docs/DATE_PERSONALE_PENTRU_AVOCAT.md`: inventarul datelor personale pe care le prelucrează site-ul, ca punct de
  plecare pentru politica de confidențialitate. Textul politicii îl redactează avocatul.

## 0.8.7 – 10.12.2026

### Produse și excepții din punctele de abonament, cu data serviciului
- „Serviciu din abonament” are o variantă nouă, „Produs sau excepție (puncte stabilite de tine)”: denumirea și
  numărul de puncte le scrie angajatul, iar motivul este obligatoriu. Așa se poate scădea din puncte, de exemplu,
  o deparazitare sau un produs pe care clinica acceptă să-l treacă pe abonament. Ca serviciu inclus,
  deparazitarea rămâne refuzată (contractul spune că nu e inclusă).
- Varianta o au doar cei care pot face ajustări de sold (medicii și administratorii). Recepția înregistrează în
  continuare doar serviciile incluse.
- Data serviciului: un serviciu făcut într-o zi anterioară (de exemplu, unul rămas din noiembrie) se trece cu ziua
  în care s-a făcut; data nu poate fi în viitor. Registrul de solduri nu se datează retroactiv: istoricul arată
  „Efectuat la …, trecut la …”, iar contul clientului arată ziua serviciului.
- Excepțiile apar în istoricul clientului cu motivul și numele celui care le-a aprobat, în jurnalul de audit
  („treatment.exception”), iar clientul primește notificare cu denumirea, data și punctele. Ștergerea cu
  restituirea punctelor funcționează ca la orice serviciu din abonament.

## 0.8.6 – 10.12.2026

### Servicii noi: fizioterapie și recuperare
- Categorie nouă pe pagina Servicii, „Fizioterapie și recuperare” (EN: Physiotherapy and rehabilitation,
  HU: Fizioterápia és rehabilitáció), cu cinci servicii, fiecare cu pagina lui în română, engleză și maghiară:
  Laserterapie (/laserterapie/), Terapie Tecar (/terapie-tecar/), Terapie cu ultrasunete
  (/terapie-cu-ultrasunete/), Electrostimulare (/electrostimulare/) și Magnetoterapie (/magnetoterapie/).
- Textele spun ce este fiecare terapie și la ce se folosește de obicei, fără prețuri, fără număr de ședințe și
  fără promisiuni de vindecare. Fiecare pagină precizează că terapia se face doar la recomandarea medicului,
  după consultație. Pagina de ultrasunet explică diferența față de ecografie.
- Fiecare serviciu are scena lui animată: medicul îi face lui Hiko laserterapie (cu ochelari de protecție),
  Tecar sau ultrasunet pe lăbuță, Razei electrostimulare, iar magnetoterapia o primește dormind sub arcul
  magnetic. Pictograme noi pentru cele cinci servicii, disponibile și în admin.
- Pagina de laserterapie arată poza din clinică cu un câine la laser, cu ochelari de protecție. Orice serviciu
  poate avea acum o poză (câmpul „Imagine” din admin), afișată deasupra textului.
- Pe un site deja instalat, actualizarea adaugă categoria și serviciile o singură dată, cu traducerile lor. Un
  serviciu cu aceeași adresă, adăugat deja de mână în admin, rămâne neschimbat.
- Serviciile noi apar automat în programări, în asistentul de pe site și în sitemap.

## 0.8.5 – 09.12.2026

### Carduri cadou și carduri de abonament în panoul de control
- Două taburi noi în meniul CRM: „Carduri cadou” și „Carduri abonament”. Primele 20 de serii din fiecare tip
  (HKV-C-000001 – HKV-C-000020 și HKV-A-000001 – HKV-A-000020, cele de pe cardurile tipărite) sunt deja
  încărcate, ca disponibile.
- „Scanează card”: cititorul de coduri de bare scrie seria de pe spatele cardului și deschide direct fișa lui.
  Seria se găsește și scrisă de mână, cu sau fără cratime; apare și în căutarea de sus a panoului.
- Card cadou: „Activează cardul” la vânzare (valoarea în lei, opțional clientul), apoi „Plătește cu cardul”
  scade suma din sold. Fișa arată soldul rămas și toate mișcările, cu data și persoana care a operat.
  Cardul ajuns la zero devine „Folosit integral”. Anularea (card pierdut sau deteriorat) cere un motiv și
  aduce soldul la zero. Soldul cardului cadou este separat de Wallet.
- Card de abonament: „Dă cardul unui abonament” îl leagă de un contract activ sau care așteaptă plata la
  clinică; fișa arată clientul, animalul și până când e valabil abonamentul. Un contract are un singur card
  valid; dacă se pierde, cardul se anulează și clientul primește altul. Seria cardului apare și în lista de
  contracte.
- Recepția și medicii activează carduri, plătesc cu ele și dau carduri de abonament; anularea cardurilor cadou
  o pot face medicii și administratorii. „Adaugă serii” (pentru carduri tipărite ulterior) este doar pentru
  administratori. Toate operațiunile apar în jurnalul de audit.

## 0.8.4 – 08.12.2026

### „Serviciu de ambulanță” devine „Transport veterinar”
- Clinica nu are ambulanță, ci doar transport (un taxi pentru animale). Serviciul se numește acum „Transport
  veterinar” (EN: Veterinary Transport, HU: Állatszállítás), la adresa /transport-veterinar/. Adresa veche
  /serviciu-de-ambulanta/ trimite automat (301) spre cea nouă, în toate cele trei limbi.
- Textul nu mai promite îngrijiri pe drum (oxigen, perfuzii, evaluarea funcțiilor vitale, targă) și spune clar
  că transportul veterinar nu este un serviciu de ambulanță: consultația și tratamentul se fac la clinică.
- Pe pagina Video Vet, „sunați la serviciul nostru de ambulanță” devine „vă recomandăm să ne sunați imediat”.
- Scena animată arată acum un taxi galben cu Hiko la geam (fără girofar și cruce roșie); pictograma serviciului
  este o mașină.
- Schimbarea se aplică automat la actualizare, pe conținutul existent al site-ului.

## 0.8.3 – 06.12.2026

### Site-ul arată corect pe telefon
- Unele pagini erau mai late decât ecranul și se puteau trage în lateral. Cauzele: titluri lungi în maghiară
  (ex. „Progeszteronvizsgálat”), tabelul de pe pagina Abonamente și adresa de email din subsol pe telefoanele
  mici (320 px). Titlurile se despart acum în silabe, iar tabelele și coloanele se strâng pe lățimea ecranului.
- Pe telefon, balonul de dialog al lui Hiko/Raza din antetul paginilor acoperea textul. Acum stă lângă personaj
  și rămâne în interiorul panoului verde.
- Pe telefoanele mici, titlul de pe prima pagină nu mai atinge marginea rotunjită a balonului albastru, iar
  butoanele cu text lung trec curat pe două rânduri, centrate.
- Verificat pe toate cele 124 de pagini (RO, EN, HU) la 320, 360, 390 și 414 px: nicio pagină nu mai iese
  din ecran.

## 0.8.2 – 01.12.2026

### Wallet: partea pentru produse se vede în interiorul banilor clientului
- Simulatorul de pe pagina Abonamente are două borcane: banii clientului (albastru), cu partea care poate merge la
  produse marcată cu galben în interior, și bonusul pentru servicii (roz). Totalul rămâne clar: 300 + 300 = 600.
- La fel în contul clientului (rândul galben „din care la produse” stă în cardul soldului principal) și în fișa
  clientului din admin („din care la produse”, sub soldul principal). Regulile nu se schimbă.

## 0.8.1 – 01.12.2026

### Emailurile site-ului ajung din nou la contact@hikevet.com
- Problema: site-ul trimitea de pe serverul hikevet.ro cu expeditorul contact@hikevet.com. Titan (unde e găzduit
  hikevet.com) le respingea: „550 5.7.1 … sender domain does not pass spf requirements”. Notificările site-ului
  (mesaje din formular, cereri de programare, cereri Wallet) nu ajungeau în contact@hikevet.com.
- Acum emailurile pleacă de pe o adresă a domeniului site-ului (de exemplu site@hikevet.ro), autorizată deja în SPF,
  iar răspunsurile clienților merg la contact@hikevet.com (Reply-To). La actualizare, expeditorul se schimbă singur.
- **Setări clinică → Emailuri trimise de site**: expeditor, nume, adresa pentru răspunsuri și avertisment dacă
  expeditorul nu e pe domeniul site-ului. Butonul **Trimite un email de test** verifică imediat.

## 0.8.0 – 01.12.2026

### Tableta de recepție (Surface Go 4)
- **CRM → Tableta de recepție**: tableta din clinică afișează pagina hikevet.ro/tableta pe tot ecranul. Se asociază
  o singură dată cu un cod de 6 cifre (valabil 10 minute); rămâne asociată până o deconectezi din admin.
- **Pauza**: când nimeni nu atinge tableta, rulează singure slide-urile: bun venit cu Raza și Hiko, programul
  clinicii (din Setări clinică), telefonul de urgență, certificările clinicii și reclamele / anunțurile încărcate.
- **Certificări și reclame** (CRM → Tabletă: certificări și reclame): imagini JPG/PNG/WEBP sau videoclipuri MP4,
  cu titlu, text, durată, ordine (tragere), perioadă de afișare și buton de oprire. Reclamele video rulează fără sunet
  (se poate schimba din Setări).
- **Documente trimise instant**: când recepția generează codul de 6 cifre al unui consimțământ, documentul se deschide
  singur pe tabletă (în 2 secunde); clientul semnează cu degetul sau cu stylusul. Butonul „Trimite pe tabletă” există
  și pe pagina consimțământului și în lista „De semnat pe tabletă”. Codul rămâne valabil: clientul îl poate scrie și
  singur, pe tastatura mare de pe tabletă.
- **Abonament în clinică**: „Abonament nou pe tabletă” deschide pe tabletă formularul de abonament (același ca pe site);
  clientul îl completează și îl semnează. Documentele legale se deschid peste formular, fără să iasă din aplicație.
- După semnare, tableta arată „Mulțumim!” și revine la pauză; după 45 de secunde fără atingere revine singură la pauză;
  un document lăsat deschis 10 minute se închide singur. Tableta ține ecranul aprins.
- Din admin se vede dacă tableta e pornită și ce afișează; se poate trimite înapoi la pauză, reîncărca sau deconecta.
- **Pornire pentru Windows**: fișier .cmd care deschide tableta în Microsoft Edge, ca aplicație pe tot ecranul; pus în
  folderul Startup, pornește singur la deschiderea tabletei.

### Corectat
- Semnătura de pe pagina consimțământului pe tabletă nu ajungea la server (mesajul „Semnătura proprietarului nu este
  validă”), din cauza felului în care formularul căuta chenarul de semnătură. Acum se trimite corect.

## 0.7.2 – 30.11.2026

### Wallet: regula corectă de bonus (înlocuiește 0.7.1)
- La o depunere de X lei clientul are **X lei sold principal** (banii lui) și **X lei bonus pentru servicii**,
  în total 2X. Exemplu: 300 lei depuși = 300 lei sold + 300 lei bonus = 600 lei.
- **Bonusul se folosește doar la servicii** și acoperă cel mult jumătate din prețul unui serviciu; restul din sold.
- **Produsele se plătesc doar din soldul principal**, fără bonus, și **din banii depuși cel mult o treime** poate
  merge la produse (100 lei din 300). Dacă partea pentru produse s-a terminat, plata e refuzată cu un mesaj care
  spune cât a mai rămas. Bonusul separat pentru produse (X/2 din regula veche) nu mai există.
- **Soldurile tuturor clienților sunt recalculate automat la actualizare**, din depuneri și plăți: bonusul pentru
  servicii rămâne suma depusă minus ce s-a folosit la servicii; partea pentru produse devine o treime din banii
  depuși minus ce s-a plătit deja pe produse. Bonusul vechi pentru produse rămas nefolosit dispare. Dacă versiunea
  0.7.1 (bonus dublu) a fost instalată, soldurile scrise de ea se corectează la fel. Soldul principal nu se schimbă.
  În istoric apare „Wallet recalculat după regula nouă”. Clienții nu primesc email.
- Textele sunt actualizate peste tot (simulatorul de pe pagina Abonamente, contul clientului, fișa clientului,
  ghidul pentru personal, asistentul Hiko, emailurile de alimentare, engleză și maghiară).

## 0.7.1 – 30.11.2026 (retrasă)
- A aplicat greșit un bonus dublu (2X). Corectată în 0.7.2; nu mai instalați 0.7.1.

## 0.7.0 – 28.11.2026

### Fișa clientului din admin: abonamente și Wallet, refăcute
- Antet cu inițiale, telefon și email care se pot apăsa, starea abonamentului și legătura spre ghid.
- Atenționările (plată în așteptare, abonament care expiră, cerere de alimentare din cont) apar sus, iar cererea
  de alimentare are direct butonul „Am încasat, alimentează”, cu suma completată.
- **Puncte de abonament**: cifra mare, bara cu cât a rămas din pachet (primite / folosite) și butoanele
  „Înregistrează un serviciu din abonament” și „Corectează punctele”.
- **Wallet**: sold principal, bonus servicii, bonus produse, cât poate plăti acum și butoanele Alimentează,
  Plătește un serviciu, Plătește un produs, Ajustare (gri cât timp nu există abonament activ).
- **Abonamente**: un card pe animal, cu stare, bara perioadei și zilele rămase (galben sub 14 zile), prețuri,
  reducere și butoanele potrivite: Confirmă plata, Prelungește (cu 7 zile înainte), Serviciu pentru animal, PDF.
  Istoricul are „Reactivează” pentru abonamentele expirate.
- **Animale**: carduri cu greutate, categorie, microcip, fișa medicală, editare, arhivare.
- **Activitate**: file pentru servicii și plăți (cu ștergere / restaurare), registrul soldurilor, notițe, jurnal.
- Butoanele din ferestre spun ce fac („Confirmă plata”, „Alimentează”, „Aplică ajustarea”…), nu „Executați”.

### Ghid pentru personal
- **CRM → Ghid abonamente și Wallet**: concepte, harta fișei, pașii pentru fiecare situație (confirmare plată,
  serviciu din abonament, prelungire, alimentare, plată din Wallet, corecturi, ajustări), exemple pe cifre,
  cine ce poate face și întrebări frecvente. Se poate tipări.

### Contul clientului de pe site
- File: Acasă, Animalele mele, Abonamente, Wallet, Istoric, Profil (fila rămâne deschisă după salvare).
- „De făcut”: abonament de plătit, abonament care expiră, cerere de alimentare în așteptare, parolă nesetată.
- Plăci cu punctele (și cât s-a folosit), Wallet-ul și abonamentele active; animăluții cu starea abonamentului.
- Animale: zile rămase din abonament, ultimele servicii și „Programează-l” (formularul de programare vine
  completat cu numele și specia).
- Abonamente: alegerea perioadei pentru plata online, sau ce are de făcut la clinică când plata online nu e pornită.
- Wallet: solduri explicate, „Cum funcționează?”, simulatorul de alimentare, cererile anterioare.
- Istoric cu filtru (toate / puncte / Wallet); profil cu notificările care se pot deschide și schimbarea parolei.
- Totul tradus în engleză și maghiară.

## 0.6.2 – 28.11.2026

### Sistem → Cron
- Pagină nouă care arată **comanda exactă pentru cPanel → Cron Jobs**, cu folderul și versiunea PHP ale
  acestui server, gata de copiat (și o variantă cu jurnal, pentru depanare).
- Arată dacă cron-ul merge (verde / galben / roșu), când a rulat ultima dată, în câte minute din ultima oră
  a rulat și ce PHP folosește (și dacă e alt PHP decât al site-ului sau alt folder).
- Lista sarcinilor programate (emailuri, backup, abonamente, plăți, mutarea datelor), cu ultima rulare,
  durata, rezultatul, erorile din ultimele 7 zile și următoarea rulare; ultimele erori cu mesajul lor;
  ultimele rânduri din cron.log. Meniul arată un semn roșu când cron-ul nu merge.
- Jurnalul rulărilor se curăță singur (reușitele după 3 zile, erorile după 30).

## 0.6.1 – 28.11.2026

### Mutarea datelor din WordPress, fără terminal
- Modul nou pentru WordPress-ul vechi, **„HiKeVet – mutarea datelor”** (`hikevet-export.zip`, descărcabil din
  Sistem → Migrare date). Pe site-ul vechi afișează o cheie de acces; cu ea, platforma nouă citește conturile,
  animalele, contractele de abonament, Wallet-ul, tratamentele, consimțămintele și campania de sterilizare,
  plus PDF-urile, semnăturile, fotografiile și actele. Pleacă doar PDF-uri și imagini din uploads, niciodată
  scripturi; cheia greșită e refuzată, accesările apar în modul, iar la dezactivare cheia se șterge.
- **Sistem → Migrare date** are acum pașii cu butoane: leagă site-ul vechi, descarcă datele (într-o copie
  separată pe server, nu în baza platformei), rulează proba, importă (cu backup automat înainte), șterge copia.
  Pașii grei rulează din cron, fără limita de timp a paginilor, iar pagina arată progresul și jurnalul.
- Se descarcă doar fișierele la care trimit datele clinicii (nu și imaginile site-ului vechi); fișierele
  menționate dar inexistente sunt numărate și apar în raportul probei.
- Corecție: starea contractelor importate (activ / expirat, ofertă expirată) se calculează cu ceasul
  aplicației, nu cu cel al serverului.

## 0.6.0 – 23.11.2026

### ERP, modulul 1: fișe medicale, consultații, flux recepție, mutarea datelor din SoftVet
- **Pacienți** (ERP): lista tuturor animalelor, cu căutare după animal, proprietar, telefon, număr de fișă, microcip
  sau carnet. **Fișa pacientului**: date complete (rasă, sex, sterilizare, naștere și vârstă, culoare, grupă sanguină,
  microcip, carnet, pașaport, vaccinare anuală, antirabic), atenționări vizibile (agresiv, alergii, boli cronice,
  dietă, decedat), proprietarul și celelalte animale ale lui, scorul condiției corporale, graficul greutății,
  toate consultațiile (desfăcute pe loc), documentele încărcate și programările viitoare.
- **Consultații**: motivul vizitei, anamneză, examen clinic (temperatură, greutate, scor 1–9, puls, respirație,
  mucoase, limfonoduli, piele), consultație, diagnostic prezumtiv și de certitudine, servicii, anestezie,
  tratament, plan, recomandări și observații interne. Doar medicii scriu; recepția citește. O consultație încheiată
  devine doar pentru citire și se redeschide numai cu motiv; fiecare modificare rămâne în jurnal (înainte / după).
- **Tipărire** consultație (sau PDF din browser), cu secțiunile alese și, opțional, fără datele proprietarului.
  Observațiile interne nu apar niciodată pe hârtie.
- **Documente în fișă**: analize, radiografii, ecografii, poze (PDF/JPG/PNG), pe discul privat, nu în public.
- **Flux recepție**: programările zilei pe coloane (Programări, Așteptare, Cabinet, De încasat, Finalizate,
  Anulate), cu butoane de mutare, istoric (cine și când), resetare și actualizare automată la 20 de secunde.
  „Începe consultația” din card deschide consultația pe programare și mută pacientul în Cabinet; „Încheie
  consultația” îl mută la De încasat.
- **Import SoftVet** (Sistem): se încarcă exporturile CSV (Proprietari, Animale, Consultații, Programări),
  se leagă medicii, se rulează proba, apoi importul. Repetabil, fără dubluri; nu trimite emailuri sau SMS;
  valorile imposibile (ex. data nașterii 1970 sau 3036, temperatura 99,9) rămân goale și apar în raport.
  Proprietarii care aveau deja cont (abonament) sunt legați, nu dublați. Programările viitoare ocupă intervalul medicului.
- Clienții pot exista acum și fără email (cum sunt mulți în SoftVet); fără email nu își pot folosi contul online.

## 0.5.2 – 21.11.2026
- Adminul este grupat ca un singur motor al clinicii: **CRM** (clienți și animale, abonamente, plăți online, mesaje),
  **ERP** (programări, calendar, zile libere, consimțăminte, liste de prețuri, arhiva campaniei de sterilizare),
  **Site** (pagini, servicii, echipă, blog, întrebări, media, traduceri, SEO, redirecturi, asistentul AI) și
  **Sistem** (setări, personal, audit, migrare, arhiva WordPress, actualizări). Campania de sterilizare are un
  singur element în meniu, cu sub-meniu. Modulele ERP noi (fișe medicale, vaccinări, stocuri, facturare) vor intra la ERP.

## 0.5.1 – 21.11.2026
- Toate cererile de programare ajung și pe contact@hikevet.com, pe lângă „Emailuri clinică” (lista se poate
  completa din Setări clinică → Programări). Emailul către clinică are acum și emailul clientului, animalul
  și un link spre programările din admin.
- Când un client își anulează cererea din linkul primit pe email, clinica primește și ea un email.

## 0.5.0 – 21.11.2026

### Site în trei limbi: română (bază), engleză, maghiară
- Româna rămâne la adresele de până acum; engleza la /en/… și maghiara la /hu/… (aceleași pagini, alt prefix).
- Selector RO / EN / HU în meniu; legăturile de pe pagină păstrează limba aleasă.
- SEO: `<html lang>`, adrese canonice pe limbă, legături hreflang (și x-default spre română), sitemap cu toate
  variantele, og:locale.
- Interfața (meniu, formulare, cont client, programări, abonamente, Wallet, erori, replicile lui Hiko și ale Razei,
  scenele de pe servicii, asistentul) este tradusă în `resources/lang/en.json` și `resources/lang/hu.json`.
- Conținutul (23 de servicii, pagini, articole, întrebări frecvente, echipă, documente) este tradus în tabelul
  `translations`; clinica îl poate corecta din Admin → Conținut site → Traduceri (EN, HU).
- Documentele legale în engleză și maghiară sunt informative; pe pagină scrie că textul în română prevalează.
- Asistentul Hiko răspunde în limba paginii (sau în limba în care scrie vizitatorul).
- Contractele PDF și emailurile rămân în română.

### Reparații
- Mesajele de validare din formulare apăreau ca „validation.required”: acum sunt în română (și în engleză, maghiară).

## 0.4.2 – 21.11.2026
- Fiecare pagină de serviciu are scena ei animată, în antet: medicul îi face lui Hiko sau Razei exact serviciul
  respectiv (ecograf cu imagine care se mișcă, radiografie cu bliț și schelet, anestezie cu „zzz”, ghips la ortopedie,
  lupă la dermatologie, oftalmoscop, ciocănel de reflexe, vaccin cu steluță, scaner de microcip, pașaport,
  ambulanța cu girofar etc.), plus replica pacientului. Pentru procedurile de reproducere, scena e de laborator.

## 0.4.1 – 21.11.2026
- Footer: semnătura „Dezvoltat cu grijă (și multe recompense pentru Hiko) de VITIM”, cu legătură spre vitim.ro;
  la trecerea cu mouse-ul, Hiko spune unde a învățat să vorbească.
- Footer: rămâne doar sigla ANPC SAL; sigla SOL (platforma europeană de soluționare online, închisă în 2025) a fost scoasă.
- Butonul asistentului nu mai acoperă siglele din josul paginii.

## 0.4.0 – 21.11.2026

### Programări pe site, ca cereri
- Butoanele „Programează-te” duc la formularul propriu (nu mai la Digitail). Digitail rămâne opțiune în Setări.
- Formular nou, în 4 pași: pacientul, motivul, ziua și intervalul (dimineața, la prânz, după-amiaza, seara),
  datele de contact. Medicul poate fi „oricare”; la medicii cu orar se poate alege și ora exactă.
- Rezumat live al cererii, cu Hiko (sau Raza, pentru pisici) care comentează ce completezi.
- Pagină de confirmare cu „ce urmează”. Emailul spune clar că programarea se fixează după confirmare.
- Admin → Programări: cererile pe interval au butonul „Stabilește ora și confirmă” (medic, oră, durată);
  clientul primește emailul de confirmare. Paginile de servicii pre-selectează serviciul.

### Asistent AI (Hiko)
- Chat pe toate paginile, oprit până se adaugă cheia API Anthropic (Admin → Asistent AI: setări).
- Răspunde din conținutul site-ului (servicii, echipă, întrebări, prețuri abonamente, Wallet, programări)
  și din informațiile adăugate de clinică; din întrebările primite se poate „învăța” răspunsul corect.
- Fără diagnostice și doze, urgențele la telefon, limite pe vizitator, jurnal păstrat 60 de zile, fără IP.

### Design
- Antetul paginilor: panou turcoaz (culoarea site-ului vechi), mai aerisit; fundalul site-ului turcoaz deschis.
- Logo mare, ca ecuson, în meniu; logo alb în footer și în emailuri.
- Episoade: săgeți și tragere cu mouse-ul, player mare cu derulare și trecere la episodul următor.
- Interacțiuni noi: saluturi după ora din zi, căciuli de Moș Crăciun în decembrie, inimioare la mângâiere,
  recompense pentru Hiko pe prima pagină, Hiko care aleargă pe bara de citire a articolelor,
  urme de lăbuțe pe antet, cuvinte secrete („miau”, „ham”).

## 0.3.2 – 20.11.2026

### Personajele au nume: Raza și Hiko
- Pisica cu ochelari se numește Raza, ciobănescul se numește Hiko.
- Fiecare balon de vorbă are o etichetă cu numele (magenta pentru Raza, mandarină pentru Hiko),
  inclusiv lătratul lui Hiko de pe prima pagină.
- Replici noi în care se prezintă („Eu sunt Hiko, ciobănescul de serviciu”, „Sunt Raza, pisica de pază”).
- Numele apar și pentru cititoarele de ecran, pe ecranul de autentificare al personalului și în emailuri.

## 0.3.1 – 20.11.2026

### Pisica și câinele, pe tot site-ul
- Fiecare pagină interioară are personajul ei în antet (câinele la Servicii, Contact, Întrebări, Programare;
  pisica la Echipă, Blog, Abonamente, Cont client), cu replici proprii la atingere și privirea după cursor.
- Pe documente (Termeni, Contract, Anexă, Politica de confidențialitate) pisica doarme; se trezește dacă o atingi.
- În footer, pe fiecare pagină, o pisică adormită pe margine.
- Pagini de eroare noi, cu personaje: 404 (câinele care a căutat peste tot), 419, 429, 500 și 503
  (afișată cât timp se instalează o actualizare).
- Contul clientului: câinele salută pe prenume, iar locurile goale (fără animale, fără contracte) au un personaj.
- Bannerul de cookie-uri, ecranul de autentificare al personalului, emailurile (antet nou, albastru, cu personajele)
  și iconița site-ului (pisica cu ochelari).
- Fără biblioteci noi: animațiile sunt CSS și se opresc pentru cine are „mișcare redusă” activată.

## 0.3.0 – 20.11.2026

### Design nou, după fațada clinicii
- Culorile și fontul de titluri sunt luate de pe muralul clinicii noi (bula albastră, galben, magenta, mandarină).
- Prima pagină: bula „Clinica HiKeVet”, o pisică cu ochelari care urmărește cursorul și un ciobănesc care latră
  la atingere; turul clinicii, cameră cu cameră; galeria de la inaugurare; episoadele video ale pacienților.
- Animațiile se opresc pentru cine are „mișcare redusă” activată în sistem.

### Abonamente și Wallet
- Calculator de abonament cu animal desenat care crește odată cu greutatea, riglă de categorii și economia
  pentru 6 și 12 luni.
- Simulator Wallet: principal, bonus servicii, bonus produse și cum se împarte plata unui serviciu.
- În cont: sume rapide la alimentare, bonusul afișat pe loc și zilele rămase din abonament.

### Altele
- Fotografia 0h7a9586 scoasă de peste tot, inclusiv din conținutul site-ului instalat.
- Fără adrese hikevet.com scrise fix în cod.


## 0.2.0 – 19.11.2026 (pachet de instalare; încă neinstalat în producție)

### Campania de sterilizare (portată din modulul 2.7.6)
- Dosare, file de lucru, programări, emailuri și rapoartele pentru Primărie rulează în platforma nouă.
- Raport Primărie: Excel oficial, desfășurător și centralizator PDF, ZIP general și pe dosar, audit de
  integritate, validare în masă, control numere după fotografie, registru și reconciliere.

### Plăți online cu cardul (Stripe)
- Clienții plătesc din cont alimentarea Wallet-ului (cu același bonus ca la clinică) și abonamentul (plată sau
  reînnoire), pe pagina securizată Stripe. Confirmare la întoarcere, prin webhook semnat și prin verificare la 15 minute.
- *Abonamente → Plăți online*: plățile încasate și facturile de emis manual; plățile cu nepotriviri rămân „de verificat”.
- Cheile Stripe se pun din Setări clinică, criptat. Ghid: `docs/PLATI_ONLINE.md`.

### Campania de sterilizare
- Oprită implicit, păstrată doar ca istoric: niciun email, nicio programare nouă.

### Import
- `hikevet:wpress` declară `utf8mb4` în fișierul SQL extras; importul refuză o copie WordPress cu
  diacritice codate de două ori și raportează consimțămintele care nu pot fi citite, păstrându-le exact.
- Consimțămintele aduc lista pacienților vizitei, legătura cu vizita și lanțul variantelor corectate.

## 0.1.0 – 14.11.2026 (versiune de probă, neinstalată în producție)

Prima versiune completă a platformei.

### Site public
- Toate paginile site-ului actual, cu aceleași adrese și conținutul real; 78 de imagini optimizate.
- Design nou pe identitatea HiKeVet (culori, logo, fotografii), fonturi cu diacritice complete.
- Meta description, canonical, Open Graph, date structurate, sitemap, redirecturi 301.
- Acord pentru cookie-uri înainte de încărcarea etichetelor de măsurare.

### Abonamente
- Configurator în 6 pași, cu prețuri calculate pe server din lista de prețuri 2.7.0.
- Contract PDF cu semnătură, stocat privat; validarea plății la clinică; reînnoire; expirare automată.

### Cont client
- Autentificare, activare cont, animale, contracte, puncte, Wallet, tratamente, notificări.

### Clinică
- Fișa clientului cu toate operațiunile; registru Wallet și puncte care se poate doar completa.
- Consimțământ pe tabletă cu cod temporar, semnături, amprentă de integritate.
- Arhivă de sterilizări doar pentru citire, cu rapoarte lunare și export.
- Programări proprii (dezactivate public; Digitail rămâne activ).

### Administrare
- CMS cu versiuni, bibliotecă media, roluri și permisiuni, autentificare în doi pași, jurnal de audit.
- Instalator pentru cPanel; actualizări ZIP semnate, complete sau incrementale, cu revenire automată; backup criptat.
- Import din WordPress, cu probă înaintea scrierii.

### Corecții făcute în timpul verificărilor
- Regula `.htaccess` care elimina slash-ul final producea buclă de redirecturi pe Apache.
- Extensia `bcmath` era cerută inutil de instalator.
- Asseturile panoului de administrare lipseau din pachet.
- Pe HTTP local, linkurile erau forțate pe HTTPS.
