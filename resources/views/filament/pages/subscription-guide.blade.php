<x-filament-panels::page>
@php
    $toc = [
        'pe-scurt' => 'Pe scurt',
        'fisa' => 'Fișa clientului',
        'confirm' => 'Confirmi plata unui abonament',
        'serviciu' => 'Înregistrezi un serviciu din abonament',
        'prelungire' => 'Prelungești sau reactivezi',
        'alimentare' => 'Alimentezi Wallet-ul',
        'plata' => 'Plătești din Wallet',
        'greseli' => 'Corectezi o greșeală',
        'ajustare' => 'Ajustare manuală',
        'roluri' => 'Cine ce poate face',
        'intrebari' => 'Întrebări frecvente',
    ];
@endphp
<div class="gd">
    <nav class="gd-toc" aria-label="Cuprins">
        <p>Cuprins</p>
        <ol>@foreach ($toc as $id => $label)<li><a href="#{{ $id }}">{{ $label }}</a></li>@endforeach</ol>
        <button type="button" class="cf-btn cf-btn--ghost cf-btn--sm" onclick="window.print()">Tipărește ghidul</button>
    </nav>

    <article class="gd-body">
        <section id="pe-scurt" class="gd-hero">
            <h2>Trei lucruri de ținut minte</h2>
            <div class="gd-three">
                <div class="gd-concept gd-concept--points">
                    <span class="gd-tag">Abonament</span>
                    <h3>Puncte</h3>
                    <p>Când clientul plătește abonamentul, primește puncte: <strong>prețul lunar din contract × numărul de luni</strong>. Cu ele „plătește” serviciile incluse.</p>
                </div>
                <div class="gd-concept gd-concept--wallet">
                    <span class="gd-tag">Wallet</span>
                    <h3>Bani + bonus</h3>
                    <p>Clientul depune bani la clinică și primește bonus. Bonusul acoperă doar o parte din fiecare plată. Merge doar cu abonament activ.</p>
                </div>
                <div class="gd-concept gd-concept--ledger">
                    <span class="gd-tag">Registru</span>
                    <h3>Nimic nu se pierde</h3>
                    <p>Fiecare mișcare rămâne în registru, cu numele celui care a făcut-o. Greșelile se corectează cu o operațiune nouă, nu prin ștergere.</p>
                </div>
            </div>
            <p class="gd-note">Abonamentul HiKeVet este un <strong>plan de servicii</strong>, nu o asigurare. Așa îl prezentăm și clienților.</p>
        </section>

        <section id="fisa">
            <h2>Fișa clientului: unde e fiecare lucru</h2>
            <p>O deschizi din <strong>CRM → Clienți și animale</strong>: cauți după nume, telefon, email, numele animalului sau microcip.</p>
            <div class="gd-map">
                <div><span>1</span><strong>Antetul</strong><p>Nume, telefon (se poate apăsa), email, dacă are abonament activ.</p></div>
                <div><span>2</span><strong>Atenționări</strong><p>Ce trebuie rezolvat: plată în așteptare, abonament care expiră, cerere de alimentare.</p></div>
                <div><span>3</span><strong>Puncte de abonament</strong><p>Cifra mare = puncte disponibile. Bara arată cât a mai rămas din pachet.</p></div>
                <div><span>4</span><strong>Wallet</strong><p>Sold principal, bonus pentru servicii, cât din sold mai poate merge la produse și cât poate plăti acum.</p></div>
                <div><span>5</span><strong>Abonamente</strong><p>Un card pe animal: stare, câte zile mai are, butoanele potrivite.</p></div>
                <div><span>6</span><strong>Activitate</strong><p>Servicii și plăți, registrul soldurilor, notițe, jurnal.</p></div>
            </div>
            <p class="gd-tip">Butoanele apar doar unde au sens. De exemplu, „Prelungește” apare abia cu {{ \App\Services\Subscriptions\SubscriptionActivation::RENEWAL_WINDOW_DAYS }} zile înainte de expirare, iar „Alimentează” e gri dacă abonamentul nu e activ.</p>
        </section>

        <section id="confirm">
            <h2>Confirmi plata unui abonament</h2>
            <p>Clientul își face abonamentul singur, de pe <strong>hikevet.ro/abonamente</strong>, și semnează contractul. În fișa lui, cardul abonamentului apare cu chenar galben: <span class="cf-status cf-status--awaiting_clinic">Așteaptă plata la clinică</span>.</p>
            <ol class="gd-steps">
                <li>Încasezi suma la clinică (casa de marcat, POS).</li>
                <li>În cardul animalului apeși <strong>Confirmă plata</strong>.</li>
                <li>Alegi perioada plătită: <strong>lunar, 6 luni sau 12 luni</strong>. Fereastra îți arată suma de încasat și punctele care se adaugă.</li>
                <li>Apeși <strong>Confirmă plata</strong> din fereastră. Abonamentul devine <span class="cf-status cf-status--active">Activ</span>, punctele apar imediat, iar clientul primește un email.</li>
            </ol>
            <div class="gd-example">
                <p class="gd-example-title">Exemplu</p>
                <p>Contract cu 120 lei pe lună, plătit pe 6 luni: clientul plătește prețul pentru 6 luni (cu reducerea din contract) și primește <strong>120 × 6 = 720 de puncte</strong>.</p>
            </div>
            <p class="gd-tip">Dacă clientul plătește online cu cardul, abonamentul se activează singur. Nu mai trebuie confirmat.</p>
        </section>

        <section id="serviciu">
            <h2>Înregistrezi un serviciu din abonament</h2>
            <ol class="gd-steps">
                <li>Apeși <strong>Înregistrează un serviciu din abonament</strong> (în cardul verde cu puncte) sau <strong>Serviciu pentru …</strong> (în cardul animalului).</li>
                <li>Alegi animalul și serviciul din catalog. Punctele se completează singure după categoria animalului.</li>
                <li>Apeși <strong>Înregistrează serviciul</strong>. Punctele scad, operațiunea apare în „Activitate”, iar clientul primește o notificare.</li>
            </ol>
            <p class="gd-warn">Deparazitările nu sunt incluse în abonament: ca serviciu inclus, platforma le refuză. Ele se plătesc separat, inclusiv din Wallet. Dacă totuși clinica acceptă să scadă o deparazitare sau un produs din puncte, medicul sau administratorul alege „Produs sau excepție”, pune punctele și scrie motivul; clientul primește notificare.</p>
            <p>Dacă serviciul s-a făcut în altă zi decât cea în care îl treci (de exemplu, unul rămas de luna trecută), alege data serviciului. Istoricul arată ambele date: când s-a făcut și când a fost trecut.</p>
        </section>

        <section id="prelungire">
            <h2>Prelungești sau reactivezi</h2>
            <ul class="gd-list">
                <li><strong>Prelungește</strong> apare pe card cu {{ \App\Services\Subscriptions\SubscriptionActivation::RENEWAL_WINDOW_DAYS }} zile înainte de expirare. Noua perioadă continuă <strong>de la data expirării</strong>, deci clientul nu pierde zile.</li>
                <li>Un abonament deja expirat se găsește în <strong>Istoric abonamente</strong>, cu butonul <strong>Reactivează</strong>. Noua perioadă începe din ziua confirmării.</li>
                <li>Cardul se colorează în galben când mai sunt 14 zile sau mai puțin, ca să-i poți aminti clientului.</li>
            </ul>
        </section>

        <section id="alimentare">
            <h2>Alimentezi Wallet-ul</h2>
            <p>Merge doar dacă clientul are un <strong>abonament activ</strong>. Pentru fiecare leu depus, clientul primește:</p>
            <div class="gd-split">
                <div><strong>100%</strong><span>sold principal</span></div>
                <div><strong>+100%</strong><span>bonus pentru servicii</span></div>
                <div><strong>1/3</strong><span>din sold, maximum la produse</span></div>
            </div>
            <ol class="gd-steps">
                <li>Încasezi suma la clinică.</li>
                <li>Apeși <strong>Alimentează</strong> în cardul Wallet și scrii suma.</li>
                <li>Apeși <strong>Alimentează</strong> din fereastră. Clientul primește un email cu noile solduri.</li>
            </ol>
            <div class="gd-example">
                <p class="gd-example-title">Exemplu: clientul depune 300 lei</p>
                <p>Sold principal <strong>300 lei</strong> și bonus pentru servicii <strong>300 lei</strong>, în total <strong>600 lei</strong>. Din cei 300 lei depuși, cel mult <strong>100 lei</strong> se pot cheltui pe produse.</p>
            </div>
            <p class="gd-tip">Clientul poate cere alimentarea și din contul lui. Cererea apare sus, în galben. După ce încasezi, apeși <strong>Am încasat, alimentează</strong>: suma e deja completată.</p>
        </section>

        <section id="plata">
            <h2>Plătești din Wallet</h2>
            <p>Apeși <strong>Plătește un serviciu</strong> sau <strong>Plătește un produs</strong>, scrii denumirea și valoarea. Fereastra calculează singură cât se ia din bonus și cât din sold, apoi apeși <strong>Plătește din Wallet</strong>.</p>
            <div class="gd-two">
                <div class="gd-example">
                    <p class="gd-example-title">Serviciu de 300 lei</p>
                    <p>Bonusul acoperă cel mult jumătate: <strong>150 lei din bonus servicii</strong> + <strong>150 lei din sold principal</strong>.</p>
                </div>
                <div class="gd-example">
                    <p class="gd-example-title">Produs de 90 lei</p>
                    <p>Produsele nu folosesc bonus: <strong>90 lei din sold principal</strong>. Cei 90 de lei se scad și din partea care mai poate merge la produse (o treime din banii depuși). Dacă partea s-a terminat, fereastra spune cât a mai rămas.</p>
                </div>
            </div>
            <p class="gd-warn">Bonusul nu se aplică la medicamente, deparazitare, analize la laborator extern, implanturi, CT, RMN, reactivi și material chirurgical. Platforma îl exclude singură după denumire. Pentru alte costuri externe bifezi <strong>Fără bonus</strong>.</p>
            <p class="gd-tip">Dacă soldul principal nu ajunge, fereastra scrie „SOLD INSUFICIENT” și plata nu se face.</p>
        </section>

        <section id="greseli">
            <h2>Corectezi o greșeală</h2>
            <ol class="gd-steps">
                <li>În <strong>Activitate → Servicii și plăți</strong> găsești operațiunea greșită.</li>
                <li>Apeși <strong>Șterge</strong>, scrii motivul (obligatoriu) și confirmi cu <strong>Șterge și restituie</strong>.</li>
                <li>Punctele sau banii se întorc automat. Operațiunea rămâne vizibilă, tăiată, cu motivul.</li>
            </ol>
            <p class="gd-tip">Te-ai răzgândit? <strong>Restaurează</strong> o aplică din nou, dacă soldul ajunge.</p>
        </section>

        <section id="ajustare">
            <h2>Ajustare manuală de sold</h2>
            <p>Pentru situații speciale: un cadou, o corecție convenită cu clientul, puncte rămase dintr-un sistem vechi.</p>
            <ul class="gd-list">
                <li>Alegi soldul (puncte, sold principal, bonus servicii sau limita pentru produse) și scrii <strong>+50</strong> sau <strong>−50</strong>.</li>
                <li>Numele și prenumele angajatului sunt obligatorii, iar motivul la fel.</li>
                <li>Clientul primește o notificare cu modificarea și cu numele celui care a făcut-o.</li>
                <li>Soldul nu poate scădea sub zero.</li>
            </ul>
        </section>

        <section id="roluri">
            <h2>Cine ce poate face</h2>
            <div class="hv-scroll"><table class="hv-table gd-table">
                <thead><tr><th></th><th>Recepție</th><th>Medic</th><th>Administrator</th></tr></thead>
                <tbody>
                    <tr><td>Vede abonamentele, punctele și Wallet-ul</td><td>✓</td><td>✓</td><td>✓</td></tr>
                    <tr><td>Confirmă plata, prelungește, reactivează</td><td>✓</td><td>✓</td><td>✓</td></tr>
                    <tr><td>Alimentează Wallet-ul, plătește din Wallet</td><td>✓</td><td>✓</td><td>✓</td></tr>
                    <tr><td>Înregistrează servicii din abonament, șterge sau restaurează operațiuni</td><td>–</td><td>✓</td><td>✓</td></tr>
                    <tr><td>Ajustare manuală de sold</td><td>–</td><td>✓</td><td>✓</td></tr>
                    <tr><td>Notițe interne</td><td>–</td><td>✓</td><td>✓</td></tr>
                </tbody>
            </table></div>
            <p class="gd-tip">Drepturile se schimbă din <strong>Sistem → Personal</strong>.</p>
        </section>

        <section id="intrebari">
            <h2>Întrebări frecvente</h2>
            <details class="gd-faq"><summary>Clientul spune că punctele nu i-au apărut.</summary><p>Verifică în cardul abonamentului dacă starea e „Activ”. Dacă e încă „Așteaptă plata la clinică”, plata nu a fost confirmată: apasă <strong>Confirmă plata</strong>.</p></details>
            <details class="gd-faq"><summary>Pot alimenta Wallet-ul unui client fără abonament?</summary><p>Nu. Wallet-ul există doar pe lângă un abonament activ. Întâi confirmi plata abonamentului, apoi alimentezi.</p></details>
            <details class="gd-faq"><summary>Am înregistrat un serviciu la animalul greșit.</summary><p>Ștergi operațiunea cu motivul „animal greșit” (punctele se întorc), apoi o înregistrezi corect.</p></details>
            <details class="gd-faq"><summary>De ce nu pot șterge nimic din registru?</summary><p>Registrul e dovada tuturor mișcărilor de bani și puncte. Corecțiile apar ca operațiuni noi, cu numele celui care le-a făcut. Așa se poate verifica oricând ce s-a întâmplat.</p></details>
            <details class="gd-faq"><summary>Ce vede clientul în contul lui?</summary><p>Abonamentele cu data expirării, punctele, soldurile Wallet, istoricul serviciilor și notificările. Tot de acolo poate plăti online sau poate cere alimentarea Wallet-ului.</p></details>
        </section>
    </article>
</div>
</x-filament-panels::page>
