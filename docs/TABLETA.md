# Tableta de recepție

Tableta din clinică (Microsoft Surface Go 4) afișează `https://hikevet.ro/tableta/` pe tot ecranul, în Microsoft Edge.
Nu e un program separat: pagina se comportă ca o aplicație și primește comenzi din panoul de control.

## Cum funcționează
- **Asociere**: CRM → Tableta de recepție → *Asociază o tabletă* dă un cod de 6 cifre (10 minute). Pe tabletă se scrie
  codul o singură dată; tableta primește un token lung, păstrat doar în cookie (în baza de date e doar amprenta lui).
- **Comenzi**: tableta întreabă serverul la 2 secunde (`/tableta/stare`). Comenzile (`tablet_commands`) sunt: deschide
  un consimțământ, deschide formularul de abonament, revino la pauză, reîncarcă. O comandă e luată de o singură tabletă
  și expiră după 15 minute.
- **Consimțământ instant**: când se generează codul de 6 cifre (consimțământ nou sau cod nou), dacă o tabletă e pornită
  și setarea „se deschide singur” e activă, documentul se trimite automat pe tabletă (`TabletHub::offerConsent`).
- **Pauza**: slide-urile vin din `TabletHub::slides()`: bun venit, program (din `clinic.hours`), telefon de urgență,
  certificări (toate pe un slide), apoi reclame și anunțuri (`tablet_slides`), în ordinea din admin.
- **Mod kiosk**: paginile de semnare deschise de pe tabletă (consimțământ, abonament) nu au legături spre site,
  documentele legale se deschid peste formular, iar după 10 minute fără atingere tableta revine la pauză.

## Setări (Tableta de recepție → Setări)
Mesajul de bun venit, revenirea la pauză (secunde), durata unui slide, programul și telefonul de urgență (afișat sau
nu), sunetul la reclamele video, trimiterea automată a consimțămintelor, abonament început de client.

## Instalare pe Surface
1. Edge → `https://hikevet.ro/tableta/` → scrie codul de asociere.
2. Admin → *Pornire pentru Windows* → fișierul `.cmd` deschide Edge cu `--app=… --start-fullscreen`.
3. `Win + R` → `shell:startup` → copiază fișierul acolo (pornire automată).
4. Windows → Alimentare: ecran și repaus pe „Niciodată” la priză.
5. Opțional: Assigned Access (chioșc) cu Edge, pentru blocare completă.
