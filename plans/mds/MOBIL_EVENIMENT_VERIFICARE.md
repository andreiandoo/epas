# Pagina de eveniment pe mobil — verificare înainte de implementare

Propunerea: biletele direct în pagină, coșul deschis peste pagină (cu total, „Cum se compune”, cod de reducere, timer), plata cu toate opțiunile de azi.
Macheta: https://claude.ai/artifact/TgnzvJB2w7Vmc8yTwk9Vnn (rândul „Propus”).
Pornire: pe telefon 4,0% din vizite ajung în coș, pe desktop 9,7% (AmBilet, 30 de zile până la 03.12.2026).

**Status:** de verificat. Nimic implementat. Fiecare scenariu se bifează de două ori: pe machetă (are loc în noul flux?) și pe versiunea de test (merge?).

Legendă: `M` = verificat pe machetă · `T` = verificat pe versiunea de test · ⚠ = ce trebuie decis înainte.

---

## 1. Tipuri de eveniment și de bilet

| # | Scenariu | Ce trebuie să se întâmple în noul flux | M | T |
|---|---|---|---|---|
| 1.1 | Taxe **incluse** în preț (ex. Pianul cu Povești) | Pe pagină prețul biletului; în coș „Cum se compune” fără rândurile de taxe | ☐ | ☐ |
| 1.2 | Taxe **adăugate peste** (ex. Phoenix) | Pe pagină prețul biletului; în coș totalul cu taxe procesare + TVA pe taxe | ☐ | ☐ |
| 1.3 | Comision minim al organizatorului (`commission_floor`) | Taxa din coș = cea din checkout și cea de pe server | ☐ | ☐ |
| 1.4 | Mai multe tipuri de bilet, cu `min_per_order`, `max_per_order`, `multiplier` | Prima adăugare sare la minim, pasul respectă multiplicatorul, mesaj la maxim | ☐ | ☐ |
| 1.5 | Bilet cu reducere (preț tăiat, „-X%”) | Prețul tăiat pe pagină și în coș; „ai economisit” în coș | ☐ | ☐ |
| 1.6 | Grupuri de bilete (acordeon) și beneficii pe bilet | Se pot deschide în pagină pe telefon | ☐ | ☐ |
| 1.7 | **Cumperi X, primești Y gratis** fără hartă | Biletele gratuite apar singure în coș ca „Invitatie”; codul de reducere nu se aplică pe ofertă | ☐ | ☐ |
| 1.8 | Cumperi X, primești Y gratis **cu hartă** | Se aleg X+Y locuri, ultimele Y gratuite | ☐ | ☐ |
| 1.9 | **Cod de pe flyer** (bilet gratuit de însoțitor) | Câmpul pe pagină; din `?cod=`; cere bilet plătit (eventual doar anumite tipuri); o dată per client; în coș „Gratuit” | ☐ | ☐ |
| 1.10 | **Abonamente**: ofertă de cumpărare | Cardurile de abonament rămân sub bilete | ☐ | ☐ |
| 1.11 | Abonamente: **folosire** (client logat) | „Folosește abonamentul” + confirmare, pe pagină și în coș | ☐ | ☐ |
| 1.12 | **Hartă de locuri** | Harta ca acum; bara de jos „Adaugă în coș” deschide același coș; locurile se țin pe server (`hold_expires_at`) | ☐ | ☐ |
| 1.13 | Hartă: rând cu mai multe tipuri de bilet | Alegerea tipului apare la atingerea locului | ☐ | ☐ |
| 1.14 | Hartă: zonă cu acces general | Închide harta și duce la tipul de bilet din pagină | ☐ | ☐ |
| 1.15 | Hartă: loc ocupat între timp | Mesajul serverului + lista locurilor indisponibile + hartă reîmprospătată | ☐ | ☐ |
| 1.16 | **Mai multe date** (spectacole) | Alegerea datei deasupra biletelor; prețurile se schimbă pe dată; fără dată aleasă nu se poate adăuga | ☐ | ☐ |
| 1.17 | Serie / turneu | „Alte date din turneu” în partea de jos | ☐ | ☐ |
| 1.18 | Șablonul **leisure** (data vizitei, numere de mașină, ghid de grup) | Rămâne pe fluxul lui; coșul nou nu-l strică | ☐ | ☐ |
| 1.19 | Eveniment **cu parolă** | Formularul de parolă înainte de bilete, ca acum | ☐ | ☐ |
| 1.20 | **Doar la intrare** (`door_sales_only`) | Biletele indisponibile + bannerul „doar la acces” | ☐ | ☐ |
| 1.21 | Anulat / amânat / sold out / încheiat | Bannerul de stare; bara de jos gri cu motivul; amânat cu dată nouă rămâne în vânzare | ☐ | ☐ |
| 1.22 | Eveniment gratuit | Bara de jos fără „de la”, „Gratuit”; fără plată | ☐ | ☐ |
| 1.23 | Mod test (`?preview=1`, `preview_token`) | Bannerul de test; comandă marcată test | ☐ | ☐ |
| 1.24 | Redirect al evenimentului (`redirect_url`) | Neschimbat | ☐ | ☐ |
| 1.25 | Promoția de card cadou (și varianta la sold out) | Rândul „Vrei să faci cadou un bilet?” rămâne | ☐ | ☐ |
| 1.26 | FOMO (vândute în 24 h, se uită acum, bară de cerere) | Rămâne, doar unde e activat | ☐ | ☐ |

## 2. Coșul de pe pagină

| # | Scenariu | Ce trebuie să se întâmple | M | T |
|---|---|---|---|---|
| 2.1 | Prima adăugare | Se deschide coșul; timerul de 15 minute pornește | ☐ | ☐ |
| 2.2 | Timerul nu repornește la adăugări (decizia 2) | Repornește doar după ce coșul s-a golit și se adaugă iar | ☐ | ☐ |
| 2.3 | Închid coșul și mai adaug | Bara de jos arată numărul de bilete, totalul și „Vezi coșul” | ☐ | ☐ |
| 2.4 | „Cum se compune” | Rândurile corespund exact cu checkout-ul și cu serverul (rotunjire pe linie) | ☐ | ☐ |
| 2.5 | Cod de reducere aplicat | Validare pe server; reducerea în total și în „Cum se compune” | ☐ | ☐ |
| 2.6 | Cod de reducere devenit invalid după schimbarea cantității | Scos cu mesaj, ca acum | ☐ | ☐ |
| 2.7 | Coș cu **mai multe evenimente** | Coșul de pe pagină le arată pe toate (sau trimite la /cos) | ☐ | ☐ |
| 2.8 | Timer expirat cu coșul deschis | Coș golit, locuri eliberate, mesaj | ☐ | ☐ |
| 2.9 | Fără recomandări în coș (decizia 3) | Coșul are doar comanda; recomandările doar pe pagina evenimentului și pe pagina de mulțumire | ☐ | ☐ |
| 2.10 | Coșul din antet (desktop și mobil) | Același conținut, aceleași totaluri | ☐ | ☐ |
| 2.11 | Pagina /cos | Rămâne funcțională pentru linkuri și pentru cine o folosește | ☐ | ☐ |
| 2.12 | Înapoi din browser după coș | Selecția și locurile rezervate se refac | ☐ | ☐ |

## 3. Plata

| # | Scenariu | Ce trebuie să se întâmple | M | T |
|---|---|---|---|---|
| 3.1 | Oaspete | Toate câmpurile; email + confirmare; cont automat opțional | ☐ | ☐ |
| 3.2 | Client logat | Date precompletate; cardul cadou din cont oferit | ☐ | ☐ |
| 3.3 | „Ai cont? Conectează-te” din plată | Login fără să se piardă coșul și timerul | ☐ | ☐ |
| 3.4 | Factură pe firmă | CUI + Verifică obligatoriu; nota pentru organizatorii persoane fizice | ☐ | ☐ |
| 3.5 | Beneficiari | Nume + email pe fiecare bilet, inclusiv biletele gratuite din ofertă | ☐ | ☐ |
| 3.6 | Taxa de retur | Doar dacă e activă și biletele sunt eligibile; poate fi pre-bifată; preț pe bilet sau procent | ☐ | ☐ |
| 3.7 | Cod de reducere introdus în plată (nou) | Același serviciu de validare ca în coș; același total pe server | ☐ | ☐ |
| 3.8 | Card cadou parțial | „Folosești X, rămân Y”; restul cu cardul | ☐ | ☐ |
| 3.9 | Card cadou care acoperă tot | Butonul „Plătește cu cardul cadou”; fără redirecționare la bancă | ☐ | ☐ |
| 3.10 | Card cadou: cod greșit / PIN greșit / expirat / sold 0 | Mesajele de azi | ☐ | ☐ |
| 3.11 | Card cultural | Taxa de 4% + TVA pe totalul după reducere, taxe și taxa de retur; afișată înainte de plată | ☐ | ☐ |
| 3.12 | Card cultural + card cadou | Ordinea calculului: taxa cardului cultural, apoi cardul cadou (ca azi) | ☐ | ☐ |
| 3.13 | ⚠ Card cultural + cod de reducere + taxa de retur + card cadou | Totalul din pagină = totalul de pe server, la ban | ☐ | ☐ |
| 3.14 | Termeni nebifați | Butonul spune de ce e blocat | ☐ | ☐ |
| 3.15 | Plată refuzată / 3-D Secure eșuat | Pagina de eșec „Încearcă din nou”; emailul „Comanda nu s-a finalizat” | ☐ | ☐ |
| 3.16 | Browser Facebook / Instagram / TikTok | Bannerul „Plătește din Safari sau Chrome”, coșul trece cu tine | ☐ | ☐ |
| 3.17 | ⚠ Același caz cu **locuri pe hartă** | Azi bannerul nu apare (locurile țin de sesiune); de decis | ☐ | ☐ |
| 3.18 | Timer expirat în plată | Coș golit, trimis la /cos (sau înapoi la eveniment, în noul flux) | ☐ | ☐ |
| 3.19 | Limba (`?lang=hu/en`) | Textele noi traduse | ☐ | ☐ |

## 4. Restul site-ului și măsurarea

| # | Ce | De verificat | M | T |
|---|---|---|---|---|
| 4.1 | Desktop | Neschimbat (sau aceeași logică de coș, de decis) | ☐ | ☐ |
| 4.2 | Linkuri din emailuri (comanda neterminată, cod flyer `?cod=`) | Duc unde trebuie în noul flux | ☐ | ☐ |
| 4.3 | Tracking `add_to_cart` | Se trimite o dată pe adăugare, cu același format (Meta / GA4 / TikTok) | ☐ | ☐ |
| 4.4 | Tracking `begin_checkout` | La deschiderea plății, ca acum | ☐ | ☐ |
| 4.5 | Pâlnia din Analytics | Noua formă nu se compară direct cu perioada veche; marcăm data lansării | ☐ | ☐ |
| 4.6 | Performanță | Pagina de eveniment nu devine mai grea pe telefon (biletele erau deja în pagină, doar ascunse) | ☐ | ☐ |
| 4.7 | Accesibilitate | Butoane ≥ 44 px; coșul are titlu, se închide cu Înapoi; focusul revine | ☐ | ☐ |

## 5. Decizii înainte de implementare

| # | Întrebare | Decizie (03.12.2026) |
|---|---|---|
| 1 | Coșul de pe pagină înlocuiește pasul /cos pe telefon sau doar îl scurtează? | **B: scurtează.** Comanda obișnuită se termină din coșul de pe pagină; cazurile complicate au „Vezi coșul complet”. Decizia finală abia după analiza cazurilor complicate (secțiunea 7) |
| 2 | Timerul de rezervare repornește la fiecare adăugare? | **Nu.** Pornește la primul bilet; repornește doar dacă între timp coșul s-a golit (expirat sau scos tot) și se adaugă din nou |
| 3 | Recomandări în coș? | **Nu.** Rămân pe pagina de eveniment (mai jos) și pe pagina de mulțumire |
| 4 | Codul de reducere și în plată? | **Nu.** Doar în caseta de coș (cum e în machetă) |
| 5 | Trecerea din aplicație în browser pentru coșurile cu locuri pe hartă | **B: mutăm și rezervarea locurilor**, cu verificare foarte atentă înainte de producție (secțiunea 8) |
| 6 | Lansare treptată | **Da**, pe o parte din vizitatorii de pe telefon |

Regula de bază: **harta de locuri nu pierde nimic** din ce face azi (vezi 1.12–1.15 și revizia completă dinainte de implementare).
Implementarea începe doar după ce toate deciziile sunt luate și după o revizie completă a scenariilor.

## 7. Decizia 1 (varianta B): cazurile complicate, luate la mână

Regula: coșul de pe pagină face tot ce face /cos pentru **evenimentul paginii**; ce nu poate face corect duce la „Vezi coșul complet” (/cos), care rămâne neschimbat.

| # | Caz (azi pe /cos) | În coșul de pe pagină | Trimite la /cos? | De verificat |
|---|---|---|---|---|
| 7.1 | **Coș cu mai multe evenimente** | Arată toate liniile, grupate pe eveniment, cu totalul tuturor; cantitatea se schimbă doar la evenimentul paginii | Da, pentru modificări la celelalte evenimente | Totalul = /cos = checkout = server |
| 7.2 | **Linii cu locuri pe hartă** | Lista locurilor; cantitatea nu se schimbă (ca azi); „Schimbă locurile” redeschide harta | Nu | Locurile rămân rezervate cât timp se schimbă |
| 7.3 | Locuri pe hartă la **alt** eveniment din coș | Listate, fără „Schimbă” | Da („Schimbă” e pe pagina acelui eveniment) | — |
| 7.4 | **Cumperi X, primești Y gratis** | Linia gratuită „+Y × Invitatie”; nota „Adaugă încă N bilete și primești Y gratis” | Nu | Nota apare / dispare corect la −/+ |
| 7.5 | **Cod de pe flyer** (bilet gratuit) | Linia „Gratuit”; dacă nu mai e niciun bilet plătit: avertisment și „Continuă la plată” blocat cu motivul scris | Nu | Serverul respinge oricum fără bilet plătit |
| 7.6 | **Abonament: folosire** („Folosește abonamentul”) | Rămâne pe pagina evenimentului, deasupra biletelor (ca azi); nu intră în coș | Nu | Clientul cu abonament nu-l ratează din cauza coșului |
| 7.7 | **Leisure** (data vizitei, numere de mașină, ghid de grup) | Coșul de pe pagină nu se folosește: șablonul leisure rămâne pe fluxul lui | Fluxul leisure merge ca azi | Pagina leisure nu încarcă noul coș |
| 7.8 | Mai multe **date** ale aceluiași eveniment | Fiecare linie arată data aleasă | Nu | Două date diferite = două linii separate |
| 7.9 | **Cod de reducere** devenit invalid | Mesajul și scoaterea codului, ca pe /cos | Nu | Revalidare la fiecare modificare |
| 7.10 | Reduceri pe bilet (preț tăiat) | Prețul tăiat și „ai economisit” | Nu | — |
| 7.11 | **Timer expirat** cu coșul deschis | Coș golit, locuri eliberate, mesaj; coșul se închide | Nu | Locurile chiar se eliberează pe server |
| 7.12 | Mod test (`preview_token`) | Bannerul de test rămâne vizibil și în coș | Nu | Comanda iese marcată test |
| 7.13 | Eveniment gratuit | Coș fără taxe și fără „Cum se compune” | Nu | — |
| 7.14 | Coșul din antet deschis pe altă pagină | Arată același coș; „Finalizează comanda” și cod de reducere (deja făcut) | — | Același total peste tot |

Ce măsurăm la lansarea treptată: cât de des se apasă „Vezi coșul complet” și din ce caz. Dacă e rar, putem trece la varianta A.

## 8. Decizia 5 (varianta B): mutarea locurilor rezervate din aplicație în browser

### Cum funcționează azi
- Locurile se rezervă pe server pe **sesiunea** clientului (`session_uid`): în baza de date (`seat_holds`) și în Redis, cu expirare.
- Sesiunea vine de la proxy-ul site-ului (`X-Session-ID`): cookie-ul de sesiune PHP al browserului sau, fără el, o amprentă din IP + browser. Browserul din Facebook și Chrome au **sesiuni diferite**.
- Eliberarea locurilor (`DELETE /cart/seats`) cere sesiunea care le deține.
- De aceea, azi, coșurile cu locuri nu primesc „Plătește din Safari sau Chrome”.

### Propunerea
1. În browserul din aplicație, „Continuă în Safari/Chrome” cere serverului un **cod de transfer**: unic, aleator, valabil o singură dată și câteva minute, legat de rezervările acelei sesiuni.
2. Linkul duce coșul (ca azi) plus codul.
3. Browserul nou trimite codul; serverul mută rezervările pe sesiunea nouă, în aceeași tranzacție, și invalidează codul.
4. Browserul vechi pierde rezervările: dacă mai încearcă să plătească sau să elibereze, primește „locurile au fost mutate în alt browser”.

### Riscuri și cum le acoperim
| # | Risc | Ce poate merge rău | Măsură |
|---|---|---|---|
| 8.1 | Link distribuit / furat | Altcineva preia locurile rezervate | Cod de unică folosință, câteva minute, legat de sesiunea care l-a cerut; după folosire nu mai merge |
| 8.2 | Ghicirea codului | Preluarea rezervărilor altora | Cod lung, aleator; limită de încercări pe IP |
| 8.3 | Browserul vechi eliberează locurile mutate | Timerul din aplicație expiră și cheamă eliberarea → locurile clientului se pierd | Eliberarea cere sesiunea care deține acum; sesiunea veche nu mai deține nimic |
| 8.4 | Expirarea rezervării | Mutarea nu prelungește timpul; clientul crede că are 15 minute noi | Timerul din browserul nou pornește de la expirarea reală de pe server |
| 8.5 | Redis și baza de date nesincronizate | Locul apare liber într-o parte și rezervat în cealaltă | Mutarea actualizează ambele; test de consistență după fiecare mutare |
| 8.6 | Două comenzi pe aceleași locuri | Clientul plătește în ambele browsere | Paza existentă pe comenzile duplicate + sesiunea veche fără rezervări |
| 8.7 | Cod folosit de două ori simultan | Ambele browsere cred că dețin locurile | Mutare atomică (blocare pe rând), al doilea primește eroare |
| 8.8 | Limita de locuri pe sesiune (`max_held_seats_per_session`) | Mutarea depășește limita în sesiunea nouă | Verificată la mutare |
| 8.9 | Coșul din link nu corespunde rezervărilor | Linia din coș arată alte locuri decât cele mutate | Coșul nou se reconstruiește din ce a mutat serverul, nu din link |
| 8.10 | Codul de flyer și oferta X+Y cu locuri | Se pierd la mutare | Trec în link ca azi; verificate pe server la plată |

### Verificare înainte de producție
1. Pe un mediu de test, cu un eveniment cu hartă: mutare reușită, apoi plată completă în browserul nou.
2. Toate riscurile 8.1–8.10, câte un test fiecare (inclusiv link deschis de două ori, link vechi, link după expirare, două telefoane).
3. Pe live, doar pentru browserele din aplicații **și** doar pentru un eveniment de test, apoi pentru o parte din comenzi.
4. Urmărire după lansare: mutări reușite / eșuate, locuri pierdute, plăți eșuate la 3-D Secure pe comenzile cu locuri (înainte și după).
5. Comutator de oprire: dacă apare o problemă, revine la comportamentul de azi (fără banner pentru locuri), fără deploy.

## 9. Cum măsurăm rezultatul

Pe telefon, înainte și după (sau între cele două jumătăți):
- vizite pe pagina evenimentului → coș (azi 4,0%);
- coș → plată;
- plată → comandă plătită;
- valoarea medie a comenzii și numărul de bilete pe comandă;
- comenzi expirate și refuzate.

Cifrele se citesc doar de după măsurarea reparată pe 03.12.2026 (dfcfe42f9): roboții excluși, o achiziție pe comandă, achizițiile lipsă completate.
