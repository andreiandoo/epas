<?php
/**
 * Terms and Conditions Page - Ambilet Marketplace
 * Legal terms, privacy policy, and conditions of use
 */
$pageCacheTTL = 1800; // 30 minutes (static page)
require_once __DIR__ . '/includes/page-cache.php';

require_once __DIR__ . '/includes/config.php';

// Page configuration
$pageTitle = "Termeni și Condiții — Ambilet";
$pageDescription = "Termenii și condițiile de utilizare a platformei Ambilet. Citește cu atenție înainte de a folosi serviciile noastre.";
$bodyClass = 'page-terms';
$transparentHeader = false;

// Include head
$cssBundle = 'static';
require_once __DIR__ . '/includes/head.php';

// Include header
require_once __DIR__ . '/includes/header.php';
?>

<!-- Page Hero -->
<section class="py-16 text-center pt-28 bg-gradient-to-br from-gray-900 to-gray-700">
    <div class="max-w-[700px] mx-auto px-6">
        <h1 class="text-[42px] font-extrabold text-white mb-4">Termeni și Condiții</h1>
        <p class="text-lg leading-relaxed text-white/90">Vă rugăm să citiți cu atenție termenii și condițiile de utilizare a platformei Ambilet înainte de a folosi serviciile noastre.</p>
        <div class="flex items-center justify-center gap-6 mt-5 text-sm text-white/90">
            <span class="flex items-center gap-1.5">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                Ultima actualizare: 2 decembrie 2026
            </span>
            <span class="flex items-center gap-1.5">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/>
                    <polyline points="12 6 12 12 16 14"/>
                </svg>
                ~15 minute de citit
            </span>
        </div>
    </div>
</section>

<!-- Main Content -->
<main class="max-w-[1100px] mx-auto px-6 py-12 grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-12">
    <!-- Sidebar Navigation -->
    <aside class="lg:sticky lg:top-24 lg:h-fit">
        <div class="p-5 bg-white border border-gray-200 rounded-2xl">
            <div class="px-3 mb-4 text-xs font-bold tracking-wide text-gray-400 uppercase">Cuprins</div>
            <nav>
                <ul class="space-y-1">
                    <li><a href="#introducere" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">1. Introducere</a></li>
                    <li><a href="#definitii" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">2. Definiții</a></li>
                    <li><a href="#cont" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">3. Contul de utilizator</a></li>
                    <li><a href="#achizitii" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">4. Achiziția biletelor</a></li>
                    <li><a href="#plati" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">5. Plăți și facturare</a></li>
                    <li><a href="#rambursari" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">6. Rambursări</a></li>
                    <li><a href="#obligatii" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">7. Obligații utilizator</a></li>
                    <li><a href="#proprietate" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">8. Proprietate intelectuală</a></li>
                    <li><a href="#raspundere" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">9. Limitarea răspunderii</a></li>
                    <li><a href="#carduri-cadou" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">10. Carduri cadou</a></li>
                    <li><a href="#contact" class="block px-3 py-3 text-sm font-medium text-gray-600 transition-colors rounded-lg nav-link hover:bg-gray-50 hover:text-gray-900">11. Contact</a></li>
                </ul>
            </nav>
        </div>

        <div class="pt-6 mt-6 border-t border-gray-200">
            <div class="mb-3 text-xs font-bold tracking-wide text-gray-400 uppercase">Alte documente legale</div>
            <div class="space-y-2">
                <a href="/confidentialitate" class="flex items-center gap-2.5 p-3 bg-gray-50 rounded-lg text-sm font-medium text-gray-600 hover:bg-primary hover:text-white transition-all">
                    <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                    Politica de confidențialitate
                </a>
                <a href="/cookies" class="flex items-center gap-2.5 p-3 bg-gray-50 rounded-lg text-sm font-medium text-gray-600 hover:bg-primary hover:text-white transition-all">
                    <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"/>
                        <circle cx="12" cy="12" r="4"/>
                    </svg>
                    Politica de cookies
                </a>
                <a href="/gdpr" class="flex items-center gap-2.5 p-3 bg-gray-50 rounded-lg text-sm font-medium text-gray-600 hover:bg-primary hover:text-white transition-all">
                    <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    Drepturile GDPR
                </a>
            </div>
        </div>
    </aside>

    <!-- Content -->
    <article class="bg-white rounded-[20px] p-12 border border-gray-200">
        <!-- Section 1 -->
        <section id="introducere" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">1</span>
                Introducere
            </h2>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Bine ați venit pe Ambilet! Acești Termeni și Condiții ("Termeni") guvernează utilizarea site-ului nostru web, a aplicațiilor mobile și a serviciilor conexe (colectiv, "Platforma"). Prin accesarea sau utilizarea Platformei noastre, sunteți de acord să fiți obligat de acești Termeni.</p>

            <div class="p-5 my-6 border-l-4 bg-red-50 border-primary rounded-r-xl">
                <p class="text-[15px] leading-[1.8] text-red-900 mb-0"><strong class="text-primary">Important:</strong> Dacă nu sunteți de acord cu acești Termeni, vă rugăm să nu utilizați Platforma noastră. Continuarea utilizării constituie acceptarea integrală a acestor Termeni.</p>
            </div>

            <p class="text-[15px] leading-[1.8] text-gray-600">Ambilet este o platformă de ticketing care conectează organizatorii de evenimente cu publicul, facilitând vânzarea și distribuția biletelor pentru diverse tipuri de evenimente: concerte, festivaluri, spectacole de teatru, evenimente sportive și multe altele.</p>
        </section>

        <!-- Section 2 -->
        <section id="definitii" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">2</span>
                Definiții
            </h2>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">În cadrul acestor Termeni, următorii termeni vor avea semnificațiile de mai jos:</p>

            <table class="w-full my-6 text-sm border-collapse">
                <thead>
                    <tr>
                        <th class="p-3.5 text-left border-b border-gray-200 bg-gray-50 font-semibold text-gray-900">Termen</th>
                        <th class="p-3.5 text-left border-b border-gray-200 bg-gray-50 font-semibold text-gray-900">Definiție</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="hover:bg-gray-50">
                        <td class="p-3.5 border-b border-gray-200 text-gray-600"><strong>Platformă</strong></td>
                        <td class="p-3.5 border-b border-gray-200 text-gray-600">Site-ul web Ambilet, aplicațiile mobile și toate serviciile conexe</td>
                    </tr>
                    <tr class="hover:bg-gray-50">
                        <td class="p-3.5 border-b border-gray-200 text-gray-600"><strong>Utilizator</strong></td>
                        <td class="p-3.5 border-b border-gray-200 text-gray-600">Orice persoană care accesează sau utilizează Platforma</td>
                    </tr>
                    <tr class="hover:bg-gray-50">
                        <td class="p-3.5 border-b border-gray-200 text-gray-600"><strong>Organizator</strong></td>
                        <td class="p-3.5 border-b border-gray-200 text-gray-600">Persoana fizică sau juridică care creează și gestionează evenimente pe Platformă</td>
                    </tr>
                    <tr class="hover:bg-gray-50">
                        <td class="p-3.5 border-b border-gray-200 text-gray-600"><strong>Bilet</strong></td>
                        <td class="p-3.5 border-b border-gray-200 text-gray-600">Documentul electronic care conferă dreptul de acces la un eveniment</td>
                    </tr>
                    <tr class="hover:bg-gray-50">
                        <td class="p-3.5 border-b border-gray-200 text-gray-600"><strong>Eveniment</strong></td>
                        <td class="p-3.5 border-b border-gray-200 text-gray-600">Orice activitate listată pe Platformă pentru care se vând bilete</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <!-- Section 3 -->
        <section id="cont" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">3</span>
                Contul de utilizator
            </h2>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">3.1 Crearea contului</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Pentru a achiziționa bilete, trebuie să vă creați un cont pe Platformă. Sunteți responsabil pentru:</p>
            <ul class="my-4 pl-6 list-disc space-y-2.5">
                <li class="text-[15px] leading-[1.8] text-gray-600">Furnizarea de informații exacte și actualizate</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Păstrarea confidențialității datelor de autentificare</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Toate activitățile desfășurate prin intermediul contului dumneavoastră</li>
            </ul>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">3.2 Eligibilitate</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Pentru a utiliza Platforma, trebuie să aveți cel puțin 18 ani sau vârsta majoratului în jurisdicția dumneavoastră. Minorii pot utiliza Platforma doar cu consimțământul părintelui sau tutorelui legal.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">3.3 Suspendarea contului</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600">Ne rezervăm dreptul de a suspenda sau închide contul dumneavoastră în cazul încălcării acestor Termeni sau în cazul activităților frauduloase.</p>
        </section>

        <!-- Section 4 -->
        <section id="achizitii" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">4</span>
                Achiziția biletelor
            </h2>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">4.1 Procesul de achiziție</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Achiziția biletelor se face exclusiv prin intermediul Platformei. Fiecare achiziție este supusă disponibilității și confirmării plății. Un bilet este considerat achiziționat doar după primirea confirmării prin email.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">4.2 Prețuri și taxe</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Toate prețurile afișate includ TVA acolo unde este cazul. Taxele de serviciu ale Ambilet sunt afișate separat în procesul de checkout. Prețul final include:</p>
            <ul class="my-4 pl-6 list-disc space-y-2.5">
                <li class="text-[15px] leading-[1.8] text-gray-600">Prețul biletului stabilit de organizator</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Taxa de serviciu Ambilet, cu TVA inclus</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Taxa de procesare a plății (unde este cazul)</li>
            </ul>

            <div class="p-5 my-6 border-l-4 bg-sky-50 border-sky-500 rounded-r-xl">
                <p class="text-[15px] leading-[1.8] text-sky-900 mb-0"><strong>Notă:</strong> Prețurile pot varia în funcție de tipul biletului, data achiziției și promoțiile active. Verificați întotdeauna prețul final înainte de finalizarea comenzii.</p>
            </div>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">4.3 Limitări</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600">Organizatorii pot impune limite privind numărul de bilete care pot fi achiziționate per comandă sau per utilizator. Aceste limitări sunt afișate pe pagina evenimentului.</p>
        </section>

        <!-- Section 5 -->
        <section id="plati" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">5</span>
                Plăți și facturare
            </h2>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">5.1 Metode de plată acceptate</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Acceptăm următoarele metode de plată:</p>
            <ul class="my-4 pl-6 list-disc space-y-2.5">
                <li class="text-[15px] leading-[1.8] text-gray-600">Carduri de credit/debit (Visa, Mastercard, American Express)</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Transfer bancar</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Plata în rate prin parteneri (unde este disponibil)</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Portofele digitale (Apple Pay, Google Pay)</li>
            </ul>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">5.2 Securitatea plăților</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Toate tranzacțiile sunt procesate prin protocoale securizate (SSL/TLS). Nu stocăm datele complete ale cardurilor pe serverele noastre. Plățile sunt procesate de parteneri autorizați PCI-DSS.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">5.3 Facturare</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Biletul de concert ține loc de chitanță fiscală însă dacă cumpărătorul dorește și factură fiscală este rugat să menționeze acest lucru și să introducă datele în momentul în care plasează comanda.</p>
            <p class="text-[15px] leading-[1.8] text-gray-600">După fiecare achiziție, veți primi automat pe email factura fiscală. Facturile sunt disponibile și în contul dumneavoastră, în secțiunea "Comenzile mele".</p>
        </section>

        <!-- Section 6 -->
        <section id="rambursari" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">6</span>
                Politica de rambursare
            </h2>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">6.1 Bilete nereturnabile</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Biletele achiziționate pentru eveniment sunt nereturnabile, în conformitate cu prevederile OUG nr. 34/2014, art. 16 lit. l), privind excepțiile de la dreptul de retragere pentru serviciile referitoare la activități de agrement, spectacole și concerte, atunci când contractul prevede o dată sau o perioadă specifică de executare.</p>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">În cazul în care cumpărătorul renunță, din orice motiv, la participarea la eveniment, contravaloarea biletului nu poate fi rambursată.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">6.2 Evenimente anulate</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Fac excepție situațiile în care evenimentul este anulat de organizator. În acest caz, rambursarea sumelor achitate se va realiza conform condițiilor comunicate de organizator și cu respectarea legislației aplicabile.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">6.3 Taxa de procesare</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Taxa de procesare/ticketing nu este rambursabilă, inclusiv în situația anulării evenimentului de către organizator.</p>

            <div class="p-5 my-6 border-l-4 bg-red-50 border-primary rounded-r-xl">
                <p class="text-[15px] leading-[1.8] text-red-900 mb-0"><strong class="text-primary">Atenție:</strong> Prin achiziționarea biletului, cumpărătorul declară că a luat cunoștință de prezenta <a href="/politica-retur" class="text-primary underline">politică de returnare și rambursare</a> și că este de acord cu prevederile acesteia.</p>
            </div>
        </section>

        <!-- Section 7 -->
        <section id="obligatii" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">7</span>
                Obligațiile utilizatorului
            </h2>

            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Ca utilizator al Platformei, vă angajați să:</p>
            <ul class="my-4 pl-6 list-disc space-y-2.5">
                <li class="text-[15px] leading-[1.8] text-gray-600">Furnizați informații exacte și complete la crearea contului</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Nu revândeți biletele la prețuri mai mari decât cele de achiziție</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Nu utilizați Platforma în scopuri ilegale sau neautorizate</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Nu încercați să accesați neautorizat sistemele noastre</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Respectați regulamentele specifice fiecărui eveniment</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Nu creați conturi false sau multiple pentru a eluda restricțiile</li>
            </ul>
        </section>

        <!-- Section 8 -->
        <section id="proprietate" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">8</span>
                Proprietate intelectuală
            </h2>

            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Toate elementele Platformei, inclusiv dar fără a se limita la logo-uri, texte, imagini, design, cod sursă și funcționalități, sunt proprietatea Ambilet sau a licențiatorilor săi și sunt protejate de legile privind drepturile de autor și proprietatea intelectuală.</p>

            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Nu aveți dreptul să:</p>
            <ul class="my-4 pl-6 list-disc space-y-2.5">
                <li class="text-[15px] leading-[1.8] text-gray-600">Copiați, modificați sau distribuiți conținutul Platformei</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Utilizați marca Ambilet fără autorizație scrisă</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Faceți inginerie inversă asupra software-ului nostru</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Extrageți sistematic date de pe Platformă</li>
            </ul>
        </section>

        <!-- Section 9 -->
        <section id="raspundere" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">9</span>
                Limitarea răspunderii
            </h2>

            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Ambilet acționează ca intermediar între organizatori și participanți. Nu suntem responsabili pentru:</p>
            <ul class="my-4 pl-6 list-disc space-y-2.5">
                <li class="text-[15px] leading-[1.8] text-gray-600">Calitatea sau desfășurarea evenimentelor</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Modificările sau anulările decise de organizatori</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Pierderile indirecte sau consecvențiale</li>
                <li class="text-[15px] leading-[1.8] text-gray-600">Întreruperile tehnice cauzate de factori externi</li>
            </ul>

            <p class="text-[15px] leading-[1.8] text-gray-600">Răspunderea noastră totală nu va depăși valoarea biletelor achiziționate în ultimele 12 luni.</p>
        </section>

        <!-- Section 10 -->
        <section id="carduri-cadou" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">10</span>
                Carduri cadou
            </h2>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">10.1 Ce este cardul cadou</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Cardul cadou AmBilet este emis de SC Ambilet.ro SRL (CUI RO37653424) și are o valoare în lei, între 25 și 2.000 de lei, aleasă la cumpărare. Este un bon valoric cu destinații multiple: nu e un bilet la un anumit eveniment, ci o sumă cu care plătești bilete pe ambilet.ro.</p>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Cardul se trimite pe email, la adresa destinatarului, cu un cod și un PIN. Poate pleca imediat după plată sau la data și ora alese de cumpărător. Cumpărătorul răspunde de adresa de email pe care o scrie.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">10.2 La ce se folosește</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Cardul plătește bilete la evenimentele vândute pe ambilet.ro, de la orice organizator. Nu plătește abonamente, activități sau invitații și nu se poate schimba în bani. La o comandă se folosește un singur card. Dacă biletele costă mai mult decât soldul, diferența se plătește cu cardul bancar. Dacă costă mai puțin, restul rămâne pe card pentru o comandă următoare.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">10.3 Valabilitate</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Cardul e valabil 12 luni de la cumpărare. Data de expirare apare în emailul cu cardul și în cont, la „Carduri cadou”. După expirare soldul rămas nu mai poate fi folosit și nu se returnează. Cardul nu se reîncarcă și valabilitatea nu se prelungește.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">10.4 Returnare și rambursări</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Cumpărătorul poate renunța la card în 14 zile de la cumpărare, fără motiv, dacă din card nu s-a folosit nimic. Banii se întorc pe metoda de plată folosită la cumpărare, iar cardul se anulează. Cererea se trimite la adresa de contact de mai jos.</p>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Dacă o comandă plătită cu cardul cadou se anulează sau biletele se rambursează, suma plătită din card se întoarce pe același card, cu aceeași dată de expirare. Partea plătită cu cardul bancar se întoarce pe cardul bancar.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">10.5 Codul și PIN-ul</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Oricine are codul și PIN-ul poate folosi cardul, așa că păstrează-le ca pe bani. Dacă le-ai pierdut sau crezi că le-a văzut altcineva, scrie-ne cât mai repede: verificăm comanda și, dacă soldul nu a fost folosit între timp, îl blocăm și îl mutăm pe un cod nou. Pentru sumele cheltuite înainte să ne anunți nu putem răspunde.</p>

            <h3 class="mb-3 text-lg font-bold text-gray-900 mt-7">10.6 Factură</h3>
            <p class="text-[15px] leading-[1.8] text-gray-600">Firmele pot cere factură la cumpărare, cu CUI-ul; datele firmei se iau de la ANAF, iar factura vine pe email după plată. Cardul se facturează fără TVA, pentru că TVA-ul se aplică biletelor cumpărate cu el, la folosire.</p>
        </section>

        <!-- Section 11 -->
        <section id="contact" class="mb-10">
            <h2 class="flex items-center gap-3 pb-3 mb-5 text-2xl font-bold text-gray-900 border-b-2 border-gray-100">
                <span class="inline-flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-lg bg-gradient-to-br from-primary to-primary-light">11</span>
                Contact
            </h2>

            <p class="text-[15px] leading-[1.8] text-gray-600 mb-4">Pentru întrebări sau nelămuriri privind acești Termeni, ne puteți contacta la:</p>
            <ul class="my-4 pl-6 list-disc space-y-2.5">
                <li class="text-[15px] leading-[1.8] text-gray-600"><strong>Email:</strong> <a href="mailto:legal@ambilet.ro" class="font-medium text-primary">legal@ambilet.ro</a></li>
                <li class="text-[15px] leading-[1.8] text-gray-600"><strong>Telefon:</strong> <a href="tel:<?= str_replace(' ', '', SUPPORT_PHONE) ?>" class="font-medium text-primary"><?= SUPPORT_PHONE ?></a></li>
                <li class="text-[15px] leading-[1.8] text-gray-600"><strong>Adresă:</strong> <?= COMPANY_LEGAL_NAME ?>, <?= COMPANY_ADDRESS ?></li>
            </ul>

            <p class="text-[15px] leading-[1.8] text-gray-600">Timpul mediu de răspuns este de 2-3 zile lucrătoare.</p>
        </section>

        <!-- Print Section -->
        <div class="flex flex-col items-center justify-between gap-4 pt-8 mt-8 border-t border-gray-200 sm:flex-row">
            <div class="text-[13px] text-gray-400">
                Ultima actualizare: 2 decembrie 2026 • Versiunea 2.3
            </div>
            <button onclick="window.print()" class="flex items-center gap-2 px-5 py-3 text-sm font-semibold text-gray-600 transition-all border border-gray-200 rounded-lg bg-gray-50 hover:bg-gray-900 hover:border-gray-900 hover:text-white">
                <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="6 9 6 2 18 2 18 9"/>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                    <rect x="6" y="14" width="12" height="8"/>
                </svg>
                Printează documentul
            </button>
        </div>
    </article>
</main>

<?php
// Include footer
require_once __DIR__ . '/includes/footer.php';

// Page-specific scripts
$scriptsExtra = <<<'SCRIPTS'
<script>
const TermsPage = {
    init() {
        this.initSmoothScroll();
        this.initActiveNavigation();
    },

    initSmoothScroll() {
        document.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                const targetId = link.getAttribute('href').substring(1);
                const target = document.getElementById(targetId);
                if (target) {
                    const offset = 100;
                    const top = target.getBoundingClientRect().top + window.scrollY - offset;
                    window.scrollTo({ top, behavior: 'smooth' });
                }
            });
        });
    },

    initActiveNavigation() {
        const sections = document.querySelectorAll('section[id]');
        const navLinks = document.querySelectorAll('.nav-link');

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    navLinks.forEach(link => {
                        link.classList.remove('bg-red-50', 'text-primary', 'font-semibold');
                        if (link.getAttribute('href') === `#${entry.target.id}`) {
                            link.classList.add('bg-red-50', 'text-primary', 'font-semibold');
                        }
                    });
                }
            });
        }, { rootMargin: '-20% 0px -70% 0px' });

        sections.forEach(section => observer.observe(section));
    }
};

document.addEventListener('DOMContentLoaded', () => TermsPage.init());
</script>
<style>
@media print {
    header, .lg\\:sticky, footer, .print-section button { display: none !important; }
    main { grid-template-columns: 1fr !important; padding: 0 !important; }
    article { border: none !important; box-shadow: none !important; padding: 0 !important; }
    .page-hero { background: none !important; color: #1E293B !important; padding: 20px 0 !important; }
    .page-hero h1 { color: #1E293B !important; }
    .page-hero p, .page-hero .flex { color: #64748B !important; }
}
</style>
SCRIPTS;

require_once __DIR__ . '/includes/scripts.php';
?>
