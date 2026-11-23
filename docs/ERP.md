# ERP HiKeVet

Funcțiile din SoftVet, refăcute în adminul HiKeVet (grupul **ERP**), cu designul nostru și datele mutate din SoftVet.

## Module

| Modul | Stare | Ce conține |
|---|---|---|
| 1. Pacienți și fișe medicale | **0.6.0** | Pacienți, fișa pacientului, consultații, documente, tipărire, flux recepție, import SoftVet |
| 2. Vaccinări și remindere | următorul | Scadențe vaccin/deparazitare, alerte în calendar, mesaje (fără trimitere reală în dezvoltare) |
| 3. Stocuri și farmacie | planificat | Produse, NIR, loturi, expirări, consum din consultație, inventar, registre stupefiante/imunologice |
| 4. Vânzări și facturare | planificat | Deviz din consultație, încasare, bon fiscal (casa de marcat), factură prin SmartBill, e-Factura |
| 5. Registre și rapoarte | planificat | Registrele obligatorii generate din consultații; rapoarte vânzări, medici, clienți |
| 6. Internare / pensiune | planificat | Boxe, ocupare, tratamente pe zile |

## Mutarea datelor din SoftVet

1. SoftVet → **Backup baze de date** → Export Proprietari, Export Animale, Export consultații, Export Programări
   (și Export Doctori, dacă vreți ca medicii să se potrivească singuri după nume).
2. HiKeVet admin → **Sistem → Import SoftVet** → *Încarcă exporturile*.
3. Leagă fiecare cod de medic SoftVet de medicul din HiKeVet (exportul conține doar codul).
4. *Rulează proba*: raportul arată ce s-ar crea, lega sau actualiza; nu se scrie nimic.
5. *Importă*. Fișierele încărcate se șterg după import.

Importul se poate repeta (de exemplu în ultima zi înainte de trecerea completă): fiecare înregistrare e legată prin
codul SoftVet, deci se actualizează, nu se dublează. Din linia de comandă:
`php artisan hikevet:softvet-import /cale/catre/exporturi [--commit] [--doctor=COD=ID_MEDIC]`.

**Exporturile conțin date personale și medicale.** Nu se pun în Git, în capturi publice sau în foldere partajate
cu link; după import se șterg și de pe calculatorul de pe care s-au încărcat.

## Ce nu vine din export (încă)

- Vaccinurile și scadențele (exportul SoftVet nu le conține: coloanele sunt goale) → modulul 2.
- Serviciile și produsele cu prețuri (sunt în export, se importă la modulele 3 și 4).
- Facturile, bonurile și stocurile → modulele 3 și 4.
- Motivele programărilor apar în export doar ca număr (lista motivelor e în setările SoftVet).
