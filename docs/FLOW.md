# HiKeVet Flow – fluxul clinic și aplicația echipei

Etapa 1 (versiunea 0.9.0) implementează nucleul web din specificația „HiKeVet Flow – specificație funcțională”:
vizita pacientului, sarcinile cu preluare atomică, alertele repetate cu escaladare, încăperile, închiderea
financiară cu excepții și aplicația echipei pentru telefoane, cu PIN per angajat.

## Model

| Tabel | Rol |
|---|---|
| `visits` | Vizita: un pacient în clinică. Legată 1:1 de programare (`appointment_id`) sau neprogramată (`walk_in`). Stare clinică (`status`), încăpere (`room_id`), stare financiară (`financial_status`, `finance_exception`, `finance_note`), prioritate. |
| `visit_events` | Istoricul vizitei (sosire, locație, stare, financiar, derogare, închidere). Se adaugă doar. |
| `rooms` | Încăperi cu stare: disponibil, ocupat, rezervat, curățare, indisponibil. |
| `task_templates` | Șabloane: cine poate prelua, termene, listă de verificare, validare, serviciu din lista de prețuri. |
| `clinic_tasks` | Sarcinile: medicale (legate de vizită), administrative, curățenie. Stare, responsabil, termene, rezultate, versiune, alerte. |
| `clinic_task_events` | Istoricul sarcinii, inclusiv fiecare versiune a rezultatelor și preluările respinse. |
| `clinic_task_participants` | Colegii care au ajutat la o sarcină. |
| `staff_devices` | Telefoanele echipei (token păstrat doar ca amprentă sha256), cine e conectat, ultima activitate, `push_token` pentru etapa 2. |
| `staff_alerts` | Fiecare alertă trimisă, pe persoană, cu runda de repetare și când a fost văzută. Se șterg după 60 de zile. |
| `users.pin_*` | PIN-ul angajatului (doar amprenta bcrypt), încercări greșite, blocare temporară. |

Etapele afișate (`Visit::stage()`): așteptare → consultație → investigații → validare (sarcini executate care
așteaptă medicul) → internat → de încasat → finalizat / anulată. `flow_status` din programări (panoul vechi
„Flux recepție”) este oglindit din vizită.

## Reguli

- **Sosirea** e idempotentă: al doilea clic pe „A sosit” nu creează altă vizită.
- **Preluarea** e un singur `UPDATE … WHERE status = 'deschisa' AND assignee_id IS NULL`: dintre doi colegi
  care apasă în același timp, unul primește sarcina; celălalt primește „A preluat-o deja X”, iar încercarea
  rămâne în istoric (`claim_rejected`).
- **Alertele** (`AlertEngine`, rulat la 10 secunde din scheduler și oportunist la fiecare citire a stării):
  - nepreluate: alertă la creare (sau la termen, pentru cele programate), repetată la intervalul priorității
    până la preluare; după intervalul de escaladare se alertează medicul vizitei (sau medicul care a creat
    sarcina, altfel toți medicii);
  - preluate, dar neîncepute sau nefinalizate la termen: alertă la responsabil și la medic, repetată;
  - „văzut” nu oprește repetarea.
  - Implicit: urgență 30 s / 1 min, prioritară 2 / 5 min, normală 5 / 15 min, programată 5 / 10 min după termen.
- **Urgența** preluată trebuie începută în 2 minute (configurabil).
- **Încheierea medicală** cere ca sarcinile medicale obligatorii să fie validate sau anulate. Altfel se poate
  trece doar cu derogare motivată, păstrată pe vizită și în istoric.
- **Închiderea vizitei**: „încasat” doar după încheierea medicală; excepțiile cer motiv. „Neprezentat” și
  „plecat înainte de final” se pot folosi oricând și anulează sarcinile active. Aplicația nu încasează bani.
- **Retrimiterea** pentru corectare crește versiunea; fiecare versiune a rezultatelor rămâne în istoric.
- **Curățenia**: la plecarea pacientului, încăperea cu „curățenie automată” trece în „Curățare” și apare o
  sarcină; confirmarea ei face încăperea disponibilă.

## Telefoane și PIN

- Activare: admin → Flux clinic → Telefoane echipă și setări → „Cod de activare” (6 cifre, 15 minute, o
  singură folosire). Pe telefon: `/flux`. Tokenul telefonului stă într-un cookie HttpOnly; aplicația Android
  din etapa 2 îl va trimite în antetul `X-Staff-Device`.
- PIN 4–8 cifre, fără secvențe evidente; valabil doar pe telefoanele activate; 5 greșeli → blocare 10 minute;
  maximum 10 încercări pe minut pe telefon; un angajat e conectat pe un singur telefon; blocare automată după
  3 minute fără atingere (configurabil). Toate autentificările și schimbările de PIN intră în jurnalul de audit.
- Ecranul blocat arată doar lista celor cu PIN și urgențele nepreluate, fără date despre pacient.

## Etapa 2 – aplicația Android (planificat)

- Aplicație proprie, activată ca **device owner** prin cod QR la configurarea telefonului (mod kiosk: rulează
  doar HiKeVet), care deschide `/flux` într-un WebView și trimite `X-Staff-Device`.
- Notificări push prin Firebase Cloud Messaging: un canal nou `AlertChannel` adăugat în
  `config('hikevet.flow_alert_channels')`, folosind `staff_devices.push_token`. Cheile Firebase se pun pe server
  de clinică, niciodată în Git sau în chat.
- Telefoane recomandate: Android 12+, robuste, cu NFC (de exemplu, gama Samsung XCover).
- Pilot cu 3 telefoane; ajustarea intervalelor după pilot.

## Integrarea cu SoftVet / ERP (după etapa 2)

Puncte de legătură pregătite:

- `visits.softvet_ref` și `clinic_tasks.softvet_ref`: identificatorul înregistrării corespondente din SoftVet.
- `clinic_tasks.service_id` și `task_templates.service_id`: serviciul din lista de prețuri. La închiderea
  vizitei recepția vede serviciile din sarcinile executate (o dată pe serie, fără dubluri la repetare). Facturarea
  automată nu este activă; se va face la integrarea ERP, cu reconciliere.
- `visits.pet_id` / `client_id` leagă vizita de fișele existente; `appointment_id` de programări.
- Evenimentele vizitei și ale sarcinilor (`visit_events`, `clinic_task_events`) sunt sursa pentru rapoartele de
  timp din etapa 3 (timp până la preluare, execuție, validare, ocuparea încăperilor).

## Teste

`tests/Feature/ClinicFlowTest.php` acoperă testele de acceptanță din specificație, cu date fictive: circuitul
complet fără dubluri, urgența cu repetare la 30 s și escaladare la 1 min, preluarea simultană, alerta pentru
sarcina neîncepută, blocarea încheierii medicale și derogarea, retrimiterea cu versiuni, transferul, excepțiile
financiare, curățenia, sarcinile repetate, panoul vechi de recepție, aplicația telefonului (activare, PIN,
blocare, drepturi) și paginile din admin.
