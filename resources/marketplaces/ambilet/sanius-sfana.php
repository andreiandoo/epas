<?php
/**
 * Ghid de testare Sanius pentru echipa Sf. Ana, cu coduri QR.
 * Pagina interna: protejata cu parola, fara indexare.
 */

const SANIUS_GUIDE_HASH = '$2y$10$Nk6WecY8NbCDTS0KSppHmOehKN280o32VKK5oc77It.fLeQcy.qoq';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$error = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['logout'])) {
        unset($_SESSION['sanius_sfana_ok']);
        header('Location: /sanius-sfana');
        exit;
    }
    if (password_verify((string) ($_POST['parola'] ?? ''), SANIUS_GUIDE_HASH)) {
        session_regenerate_id(true);
        $_SESSION['sanius_sfana_ok'] = true;
        header('Location: /sanius-sfana');
        exit;
    }
    $error = true;
    usleep(800000);
}

$ok = ! empty($_SESSION['sanius_sfana_ok']);
?>
<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Sanius Sf. Ana: ghid de testare</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<?php if ($ok): ?>
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<?php endif; ?>
<style>
  :root { --primary: #A51C30; --primary-dark: #8B1728; --secondary: #1E293B; --muted: #64748B; --border: #E2E8F0; --surface: #F8FAFC; --success: #10B981; --warning: #F59E0B; }
  * { box-sizing: border-box; }
  html { scroll-behavior: smooth; }
  body { margin: 0; font-family: 'Plus Jakarta Sans', sans-serif; background: var(--surface); color: var(--secondary); line-height: 1.6; -webkit-font-smoothing: antialiased; }
  a { color: var(--primary); }
  code { font-family: Consolas, Menlo, monospace; font-size: .92em; background: #fff; border: 1px solid var(--border); border-radius: 6px; padding: 1px 6px; white-space: nowrap; }
  .top { background: var(--secondary); color: #fff; }
  .top .in { max-width: 980px; margin: 0 auto; padding: 18px 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
  .brand { font-weight: 800; font-size: 18px; letter-spacing: -.01em; }
  .brand span { color: #fff; opacity: .6; font-weight: 600; margin-left: 8px; }
  .top form button { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,.35); border-radius: 10px; padding: 7px 12px; font: inherit; font-size: 14px; cursor: pointer; }
  main { max-width: 980px; margin: 0 auto; padding: 28px 24px 80px; }
  h1 { font-size: 32px; line-height: 1.2; margin: 0 0 10px; letter-spacing: -.02em; }
  h2 { font-size: 22px; margin: 0 0 12px; letter-spacing: -.01em; }
  h3 { font-size: 17px; margin: 22px 0 8px; }
  p { margin: 0 0 12px; }
  .lead { font-size: 17px; color: var(--muted); max-width: 720px; }
  section { background: #fff; border: 1px solid var(--border); border-radius: 18px; padding: 24px; margin-top: 20px; }
  .num { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; border-radius: 999px; background: var(--primary); color: #fff; font-size: 15px; font-weight: 800; margin-right: 10px; vertical-align: 2px; }
  .warn { background: #FEF3C7; border: 1px solid #FCD34D; border-radius: 16px; padding: 18px 20px; margin-top: 22px; }
  .warn h2 { font-size: 18px; margin-bottom: 8px; }
  .warn ul { margin: 0; padding-left: 20px; }
  ul, ol { margin: 0 0 12px; padding-left: 22px; }
  li { margin: 4px 0; }
  table { width: 100%; border-collapse: collapse; margin: 6px 0 14px; font-size: 15px; }
  th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid var(--border); vertical-align: top; }
  th { font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); font-weight: 700; }
  .tablewrap { overflow-x: auto; }
  .see { background: #ECFDF5; border: 1px solid #A7F3D0; border-radius: 12px; padding: 10px 14px; margin: 6px 0 10px; }
  .see b { color: #047857; }
  .toc { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 18px; }
  .toc a { text-decoration: none; color: var(--secondary); background: #fff; border: 1px solid var(--border); border-radius: 999px; padding: 6px 14px; font-size: 14px; font-weight: 600; }
  .toc a:hover { border-color: var(--primary); color: var(--primary); }
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 14px; }
  .qcard { border: 1px solid var(--border); border-radius: 16px; padding: 14px; text-align: center; background: #fff; }
  .qcard .qr { display: flex; justify-content: center; cursor: zoom-in; }
  .qcard .qr svg { width: 180px; height: 180px; }
  .qcard .label { font-weight: 800; margin-top: 6px; }
  .qcard .code { font-family: Consolas, Menlo, monospace; font-size: 14px; color: var(--muted); word-break: break-all; }
  .row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin: 8px 0 14px; }
  input[type=text], input[type=password] { font: inherit; font-size: 16px; padding: 11px 14px; border: 1px solid #CBD5E1; border-radius: 12px; width: 260px; background: #fff; color: var(--secondary); }
  input:focus { outline: 2px solid var(--primary); outline-offset: 1px; }
  .btn { font: inherit; font-size: 15px; font-weight: 700; padding: 11px 18px; border: 0; border-radius: 12px; background: var(--primary); color: #fff; cursor: pointer; }
  .btn:hover { background: var(--primary-dark); }
  .btn.quiet { background: #E2E8F0; color: var(--secondary); }
  #big { position: fixed; inset: 0; background: #fff; display: none; flex-direction: column; align-items: center; justify-content: center; z-index: 50; cursor: zoom-out; padding: 20px; }
  #big svg { width: min(82vw, 76vh); height: min(82vw, 76vh); }
  #big .label { font-size: 28px; font-weight: 800; }
  #big .code { font-size: 22px; font-family: Consolas, Menlo, monospace; color: var(--muted); }
  .login { max-width: 400px; margin: 12vh auto 0; background: #fff; border: 1px solid var(--border); border-radius: 20px; padding: 30px; }
  .login h1 { font-size: 24px; }
  .login input { width: 100%; margin: 6px 0 14px; }
  .login .btn { width: 100%; }
  .err { color: #B91C1C; font-weight: 600; margin-bottom: 10px; }
  .foot { color: var(--muted); font-size: 14px; margin-top: 28px; }
  @media (max-width: 640px) { main { padding: 20px 14px 60px; } section { padding: 18px; } h1 { font-size: 26px; } }
  @media print { .top form, .toc, #big, .noprint { display: none !important; } section { break-inside: avoid; } body { background: #fff; } }
</style>
</head>
<body>
<?php if (! $ok): ?>
  <div class="login">
    <h1>Ghid de testare Sanius</h1>
    <p style="color: var(--muted)">Pagină internă pentru echipa Sf. Ana. Introdu parola primită.</p>
    <?php if ($error): ?><div class="err">Parola nu e corectă.</div><?php endif; ?>
    <form method="post" autocomplete="off">
      <label for="parola" style="font-weight:700">Parolă</label>
      <input type="password" id="parola" name="parola" autofocus required>
      <button type="submit" class="btn">Intră</button>
    </form>
  </div>
<?php else: ?>
  <div class="top">
    <div class="in">
      <div class="brand">AmBilet<span>Sanius Sf. Ana</span></div>
      <form method="post"><button type="submit" name="logout" value="1">Ieși</button></form>
    </div>
  </div>
  <main>
    <h1>Circuitul Sanius: ghid de testare</h1>
    <p class="lead">Ghidul te duce prin tot circuitul de sănii, de la intrarea clientului până la plata de la ieșire, cu conturi și sănii de test. La fiecare pas scrie ce faci și ce trebuie să vezi. Dacă vezi altceva, notează (capitolul 11).</p>

    <nav class="toc">
      <a href="#pregatire">1. Ce îți trebuie</a>
      <a href="#conturi">2. Conturi</a>
      <a href="#setari">3. Setări de test</a>
      <a href="#coduri">4. Coduri QR</a>
      <a href="#intrare">5. Intrarea</a>
      <a href="#ghiseu">6. Ghișeul dă sania</a>
      <a href="#tractare">7. Tractarea</a>
      <a href="#returnare">8. Returnarea</a>
      <a href="#casierie">9. Casieria</a>
      <a href="#manager">10. Managerul</a>
      <a href="#raport">11. Ce notezi</a>
    </nav>

    <div class="warn">
      <h2>Important înainte de toate</h2>
      <ul>
        <li>Circuitul este pe <b>TEST</b>. În modul acesta nu se încasează nimic: plata de la ieșire e doar simulată, nu se creează comandă și nu se tipărește bon. Pe ecrane apare peste tot eticheta galbenă „TEST”.</li>
        <li><b>Nu trece circuitul pe „Activ”</b> și nu folosi bani reali. Singurele comenzi reale din test sunt biletele de acces de <b>0 lei, plătite cash</b> (le ștergem noi la final).</li>
        <li><b>Nu valida în Mohos</b> nimic din test.</li>
        <li>La final spune-ne, ca să ștergem datele de test (conturi, sănii, comenzile de 0 lei).</li>
      </ul>
    </div>

    <section id="pregatire">
      <h2><span class="num">1</span>Ce îți trebuie</h2>
      <div class="tablewrap"><table>
        <tr><th>Ce</th><th>Pentru ce</th></tr>
        <tr><td>Un PC cu panoul AmBilet deschis, logat ca organizator Sf. Ana</td><td>casa de bilete, casieria de ieșire, setări, raport</td></tr>
        <tr><td>Un telefon sau o tabletă Android cu aplicația <b>Tixello Sf. Ana</b></td><td>ghișeul de sănii</td></tr>
        <tr><td>Al doilea telefon Android (ideal)</td><td>șoferul de tractare (se poate și pe același, cu alt cont)</td></tr>
        <tr><td>Pagina aceasta deschisă pe PC, la <a href="#coduri">Coduri QR</a></td><td>codurile de scanat (sănii, tichete de parcare, bilete)</td></tr>
      </table></div>
      <p>Aplicația se descarcă de aici: <a href="https://core.tixello.com/download-android-sfana"><b>core.tixello.com/download-android-sfana</b></a> (versiunea 0.3.7 sau mai nouă). La instalare Android poate întreba de „surse necunoscute” sau Play Protect: alegi să instalezi oricum.</p>
      <h3>Paginile din panou (logat ca Sf. Ana pe ambilet.ro)</h3>
      <div class="tablewrap"><table>
        <tr><th>Pagina</th><th>Adresa</th></tr>
        <tr><td>Casa de bilete (POS)</td><td><a href="https://ambilet.ro/organizator/leisure-pos" target="_blank" rel="noopener">ambilet.ro/organizator/leisure-pos</a></td></tr>
        <tr><td>Circuit Sanius (setări, sănii, raport)</td><td><a href="https://ambilet.ro/organizator/leisure-sanius" target="_blank" rel="noopener">ambilet.ro/organizator/leisure-sanius</a></td></tr>
        <tr><td>Casierie Sanius (ieșire)</td><td><a href="https://ambilet.ro/organizator/leisure-sanius-casa" target="_blank" rel="noopener">ambilet.ro/organizator/leisure-sanius-casa</a></td></tr>
        <tr><td>Semnare contract (pe tableta de la casă)</td><td><a href="https://ambilet.ro/organizator/leisure-sanius-semnatura" target="_blank" rel="noopener">ambilet.ro/organizator/leisure-sanius-semnatura</a></td></tr>
      </table></div>
    </section>

    <section id="conturi">
      <h2><span class="num">2</span>Conturile de test</h2>
      <p>Toate se loghează în aplicația Tixello Sf. Ana (și, la nevoie, pe ambilet.ro).</p>
      <div class="tablewrap"><table>
        <tr><th>Cont</th><th>Email</th><th>Parolă</th><th>Ce face</th></tr>
        <tr><td>Demo Sanius Ghișeu</td><td><code>demo.sanius.ghiseu@example.com</code></td><td><code>ambilet2026</code></td><td>dă și primește săniile</td></tr>
        <tr><td>Demo Sanius Șofer 1</td><td><code>demo.sanius.sofer1@example.com</code></td><td><code>ambilet2026</code></td><td>scanează săniile la tractare</td></tr>
        <tr><td>Demo Sanius Șofer 2</td><td><code>demo.sanius.sofer2@example.com</code></td><td><code>ambilet2026</code></td><td>al doilea șofer (test cu doi șoferi)</td></tr>
        <tr><td>Demo Sanius Casieră</td><td><code>demo.sanius.casa@example.com</code></td><td><code>ambilet2026</code></td><td>casieria de ieșire</td></tr>
        <tr><td>Manager</td><td>contul principal Sf. Ana</td><td>parola voastră</td><td>Panoul de manager, deblocări, raport</td></tr>
      </table></div>
      <p>Conturile demo au și un rol vechi din „Echipă” (Operator închiriere sănii / Operator validare tractări). De aceea, după logare, aplicația arată două carduri. Pentru test apeși cardul de sus, <b>„CIRCUIT SANIUS, TEST”</b>. La angajații reali va rămâne un singur card și aplicația îl deschide direct.</p>
    </section>

    <section id="setari">
      <h2><span class="num">3</span>Setările de test (sunt deja puse)</h2>
      <p>Ca să nu aștepți o oră la fiecare test, regulile sunt scurtate:</p>
      <div class="tablewrap"><table>
        <tr><th>Regulă</th><th>Pe test</th><th>Pe live (se pune la final)</th></tr>
        <tr><td>Un ciclu</td><td><b>5 minute</b></td><td>60 de minute</td></tr>
        <tr><td>Toleranță</td><td>1 minut</td><td>10 minute</td></tr>
        <tr><td>Tractări incluse pe ciclu</td><td>2</td><td>1</td></tr>
      </table></div>
      <p>Prețuri de test: ciclu luni–vineri 30 lei, weekend 40 lei, tractare peste cele incluse 5 lei, avarie mică / medie / mare 20 / 50 / 150 lei, sanie pierdută 400 lei, parcare 3 lei (mașină) sau 15 lei (autobuz) pe interval.</p>
      <p>Cum se numără: o sanie returnată în 6 minute = 1 ciclu (5 + 1 toleranță); în 7 minute = 2 cicluri. Parcarea e gratuită 4 ore dacă clientul are bilet de acces legat.</p>
      <p>Săniile de test: <b>#1, #2 și #3</b>, toate disponibile.</p>
    </section>

    <section id="coduri">
      <h2><span class="num">4</span>Codurile QR</h2>
      <p>Apasă pe orice cod ca să-l vezi pe tot ecranul, apoi ține telefonul în fața monitorului. Apasă din nou ca să revii. Dacă un cod nu se scanează, la ghișeu și la casierie se poate și tasta (câmpul „sau tastează codul”). Scannerul șoferului citește doar QR.</p>

      <h3>Săniile de test</h3>
      <p>Etichetele celor 3 sănii. Le scanează ghișeul (predare și returnare), șoferul de tractare și casieria. Se pot și tipări (Ctrl+P).</p>
      <div class="grid" id="q-sleds"></div>

      <h3>Tichet de parcare (cu ora de acum)</h3>
      <p>Un tichet de parcare are 15 cifre: data și ora intrării, un număr de 4 cifre și terminalul. Codul e făcut cu <b>ora de acum</b>, deci parcarea pornește de acum. Pentru fiecare client nou apasă „Tichet nou”: fiecare client are alt tichet. (Un tichet cu ora de ieri ar ieși cu parcare de multe ore.)</p>
      <div class="row noprint">
        <input type="text" id="pk-num" maxlength="4" inputmode="numeric" placeholder="număr, 4 cifre">
        <button type="button" class="btn" id="pk-new">Tichet nou</button>
        <button type="button" class="btn quiet" id="pk-same">Refă cu numărul ales</button>
      </div>
      <div class="grid" id="q-parking"></div>

      <h3>Bilet de acces</h3>
      <p>După ce vinzi biletul de 0 lei din casa de bilete, scrie aici codul lui (10 caractere, de exemplu BMHOPWCWWS) ca să ai QR-ul de scanat la ghișeu.</p>
      <div class="row noprint">
        <input type="text" id="tk-code" maxlength="20" placeholder="codul biletului">
        <button type="button" class="btn" id="tk-make">Fă QR</button>
      </div>
      <div class="grid" id="q-ticket"></div>
    </section>

    <section id="intrare">
      <h2><span class="num">5</span>Clientul intră (casa de bilete)</h2>
      <ol>
        <li>La <a href="#coduri">Coduri QR</a> apasă <b>„Tichet nou”</b>. Notează numărul de 4 cifre (de exemplu 4821): așa îl recunoști peste tot.</li>
        <li>Deschide <b>Casa de bilete</b>. Vinde un bilet de <b>0 lei</b> (de exemplu GRATUIT-DIZABILITATI), plată <b>cash</b>. Scrie la client „Test Sanius Levente”.<br>Codul biletului îl găsești în Participanți (caută după nume). Scrie-l la Coduri QR, la „Bilet de acces”.</li>
        <li>În blocul <b>Sanius</b> din casa de bilete poți încerca și plata la intrare: scanează sau tastează tichetul de parcare (confirmi cu Enter), alege 1 sanie × 1 ciclu.</li>
      </ol>
      <div class="see"><b>Ce trebuie să vezi:</b> banda „TEST” și mesajul că săniile au fost trecute pe tichet fără încasare.</div>
      <p>Test de refuz (opțional): plata la intrare pe un tichet fără bilet legat. Trebuie să apară un mesaj clar că lipsește biletul de acces.</p>
    </section>

    <section id="ghiseu">
      <h2><span class="num">6</span>Ghișeul dă sania (telefonul Ghișeu)</h2>
      <ol>
        <li>Loghează-te cu <b>Demo Sanius Ghișeu</b>, apasă cardul „CIRCUIT SANIUS, TEST”, apoi <b>„Deschide ghișeul Sanius”</b>.</li>
        <li>Scanează <b>tichetul de parcare</b> de pe ecran.
          <div class="see"><b>Ce trebuie să vezi:</b> contul tichetului (numărul tău de 4 cifre) și pașii de făcut.</div></li>
        <li>Scanează <b>QR-ul biletului de acces</b>.
          <div class="see"><b>Ce trebuie să vezi:</b> biletul legat de tichet.</div></li>
        <li>Scanează <b>Sanie test #1</b>.
          <div class="see"><b>Ce trebuie să vezi:</b> sania predată și un ecran pentru client, cu numărul saniei, până la ce oră e un ciclu și prețurile. Butonul „Arată clientului” pune ecranul pe tot telefonul, ca să-l întorci spre client.</div></li>
        <li>Apasă <b>„Gata”</b>. Jos ai trei taburi: <b>Ghișeu</b>, <b>Stoc</b> (ce sănii sunt afară, pe tichete) și <b>Ziua</b> (cifrele zilei și „Tura ta”).</li>
      </ol>
      <p>Teste de refuz (fiecare trebuie să dea un mesaj clar, fără să dea sania):</p>
      <ul>
        <li>sanie dată pe un tichet <b>fără bilet de acces</b>;</li>
        <li><b>aceeași sanie</b> de două ori;</li>
        <li>același bilet de acces pe <b>alt tichet</b> în aceeași zi.</li>
      </ul>
    </section>

    <section id="tractare">
      <h2><span class="num">7</span>Tractarea (telefonul Șofer)</h2>
      <ol>
        <li>Loghează-te cu <b>Demo Sanius Șofer 1</b>, cardul „CIRCUIT SANIUS, TEST”, apoi <b>„Deschide tractarea”</b> și <b>„Intru în tură”</b>.</li>
        <li>Scanează <b>Sanie test #1</b> (cea dată la pasul 6).
          <div class="see"><b>Ce trebuie să vezi:</b> „Cursa 1, 1 sanie, #1”, chenar verde și sus „Sincronizat”.</div></li>
        <li>Scanează <b>imediat încă o dată</b> aceeași sanie.
          <div class="see"><b>Ce trebuie să vezi:</b> chenar roșu și „e deja în cursa asta. Nu se numără a doua oară.”</div></li>
        <li>Apasă <b>„Cursă nouă”</b> și scanează din nou #1. Mai fă încă o cursă. Din a treia tractare în primul ciclu (2 sunt incluse):
          <div class="see"><b>Ce trebuie să vezi:</b> chenar galben și „Tractările incluse s-au terminat: clientul plătește această tractare (5,00 lei)”.</div></li>
        <li><b>Test fără semnal</b> (opțional): oprește Wi-Fi și datele pe telefonul șoferului, scanează o sanie, apoi pornește-le la loc.
          <div class="see"><b>Ce trebuie să vezi:</b> sus „Fără semnal, 1 de trimis”, apoi singur „Sincronizat”.</div></li>
        <li>La final apasă <b>„Ies din tură”</b>: trei pași (semnal, tot trimis, închide tura), apoi „Tura s-a închis” cu tractările și cursele de azi.</li>
      </ol>
      <p><b>Foarte important pentru live:</b> șoferul trebuie să apese „Ies din tură” la final. O tură lăsată deschisă pe un telefon închis blochează după 30 de secunde închiderea returnărilor la ghișeu, până o deblochează managerul (capitolul 10).</p>
    </section>

    <section id="returnare">
      <h2><span class="num">8</span>Ghișeul primește sania înapoi</h2>
      <ol>
        <li>Pe telefonul Ghișeu scanează <b>Sanie test #1</b>.
          <div class="see"><b>Ce trebuie să vezi:</b> returnarea saniei, cu minutele și ciclurile.</div></li>
        <li>Alege starea: <b>Bună</b> (sania se închide) sau <b>Cu avarie</b>: alegi mică / medie / mare și faci o poză. Prețul avariei apare lângă fiecare nivel.</li>
      </ol>
      <div class="see"><b>Ce trebuie să vezi:</b> chitanța clientului, cu ciclurile, tractările (incluse sau plătite), avaria și „Restul se plătește la casierie”. Dacă tichetul mai are sănii afară, scrie care.</div>
      <p>Dacă șoferul are scanări netrimise (telefon fără semnal), returnarea rămâne „așteaptă sincronizarea” și se închide singură când ajung scanările.</p>
      <h3>Contractul (opțional)</h3>
      <ol>
        <li>În <b>Circuit Sanius</b>, la setări, bifează <b>contract obligatoriu</b>.</li>
        <li>Pe tableta de la casă deschide <b>Semnare contract</b>, stația „Casa 1”.</li>
        <li>În <b>Casa de bilete</b>, în blocul Sanius, cu tichetul încărcat, apasă <b>„Contract”</b>.
          <div class="see"><b>Ce trebuie să vezi:</b> pe tabletă apare contractul. Clientul bifează, semnează cu degetul și apasă „Semnez”. Apoi tableta revine la ecranul de așteptare.</div></li>
        <li>Pe un tichet <b>fără</b> contract semnat, ghișeul <b>refuză</b> sania („trebuie contract semnat”).</li>
        <li>La final debifează „contract obligatoriu”, cum era.</li>
      </ol>
    </section>

    <section id="casierie">
      <h2><span class="num">9</span>Casieria de ieșire (PC)</h2>
      <ol>
        <li>Deschide <b>Casierie Sanius</b>. Așteaptă să apară eticheta „TEST” lângă titlu (prima încărcare poate dura câteva secunde).</li>
        <li>Scanează sau tastează <b>tichetul de parcare</b> și apasă Enter.
          <div class="see"><b>Ce trebuie să vezi:</b> totalul mare, săniile returnate cu ciclurile, tractările și avariile, plus parcarea (mașină sau autobuz).</div></li>
        <li><b>Cu o sanie încă afară</b> (dă una la ghișeu și nu o returna):
          <div class="see"><b>Ce trebuie să vezi:</b> blocul roșu „O sanie nu a fost returnată”, cu timpul de când e afară. Butoanele de plată nu apar.</div>
          Butonul <b>„Sanie pierdută”</b> (îl vede doar managerul sau contul principal): confirmi, iar la total se adaugă 400 lei plus timpul folosit.</li>
        <li>Apasă <b>Cash</b> (sau tasta F8). Confirmi suma.
          <div class="see"><b>Ce trebuie să vezi:</b> „Achitat la HH:MM (test, simulat)”. În dreapta, „Încasările tale azi” crește.</div></li>
        <li><b>Esc</b> golește ecranul pentru clientul următor.</li>
      </ol>
      <p>Test de refuz: un tichet deja plătit nu se mai poate plăti („Contul a fost deja achitat”).</p>
      <p>După testul cu sanie pierdută, sania rămâne „pierdută”. O pui înapoi din Circuit Sanius, la Sănii.</p>
    </section>

    <section id="manager">
      <h2><span class="num">10</span>Managerul (contul principal Sf. Ana în aplicație)</h2>
      <ol>
        <li>Loghează-te în aplicație cu <b>contul principal Sf. Ana</b>. Cardul „Manager” are trei butoane: Panoul de manager, Ghișeu, Tractare.</li>
        <li><b>Panoul de manager, tabul Acum</b>: câte lucruri cer atenție, șoferii în tură și dacă vreunul blochează returnările, săniile afară de mult, săniile în reparație cu butonul <b>„Repune în circuit”</b>.</li>
        <li><b>Deblocare</b>: pornește o tură de șofer și închide aplicația pe telefonul acela fără „Ies din tură”. După aproximativ 30 de secunde șoferul apare în roșu cu „Blochează închiderea returnărilor la ghișeu”. Apasă <b>„Deblochează”</b>, alege motivul și confirmă.</li>
        <li>Tabul <b>Stoc</b>: săniile pe tichete și grila tuturor săniilor. Tabul <b>Ziua</b>: cifrele zilei (sănii, clienți, încasat la ieșire, cicluri, tractări, avarii).</li>
        <li>În panou, <b>Circuit Sanius</b> are și raportul zilei, cu turele șoferilor și deblocările cu motiv.</li>
      </ol>
    </section>

    <section id="raport">
      <h2><span class="num">11</span>Ce notezi și cum ne trimiți</h2>
      <p>Pentru fiecare lucru ciudat notează:</p>
      <ul>
        <li><b>ora</b> și <b>numărul tichetului</b> (cele 4 cifre) sau numărul saniei;</li>
        <li><b>pe ce ecran</b> erai (ghișeu, șofer, casierie, manager, casa de bilete);</li>
        <li><b>ce ai făcut</b> și <b>ce ai văzut</b>, ideal cu o poză a ecranului;</li>
        <li><b>ce te așteptai</b> să vezi.</li>
      </ul>
      <p>La final spune-ne că ai terminat. Ștergem noi datele de test și punem la loc regulile și prețurile reale (60 de minute, toleranță 10, prețurile Sf. Ana) și contractul CSOMADCOM.</p>
    </section>

    <p class="foot">Pagină internă AmBilet pentru testarea circuitului Sanius la Sf. Ana.</p>
  </main>

  <div id="big"></div>

  <script>
  (function () {
    const SLEDS = [[1, 'GOX8G4JODM'], [2, 'WCO2PSM902'], [3, 'EM8HJMUSRI']];
    const big = document.getElementById('big');

    function svgFor(text) {
      const q = qrcode(0, 'M');
      q.addData(text);
      q.make();
      return q.createSvgTag({ cellSize: 8, margin: 4, scalable: true });
    }
    function esc(s) { return String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c])); }
    function card(label, value, shown) {
      const el = document.createElement('div');
      el.className = 'qcard';
      el.innerHTML = `<div class="qr">${svgFor(value)}</div><div class="label">${esc(label)}</div><div class="code">${esc(shown || value)}</div>`;
      el.querySelector('.qr').addEventListener('click', () => {
        big.innerHTML = `${svgFor(value)}<div class="label">${esc(label)}</div><div class="code">${esc(shown || value)}</div>`;
        big.style.display = 'flex';
      });
      return el;
    }
    big.addEventListener('click', () => { big.style.display = 'none'; });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') big.style.display = 'none'; });

    const sledBox = document.getElementById('q-sleds');
    SLEDS.forEach(([n, code]) => sledBox.appendChild(card(`Sanie test #${n}`, `SANIE:${code}`)));

    const pad = n => String(n).padStart(2, '0');
    function parkingCode(num) {
      const d = new Date();
      return pad(d.getFullYear() % 100) + pad(d.getMonth() + 1) + pad(d.getDate()) + pad(d.getHours()) + pad(d.getMinutes()) + num + '1';
    }
    function showParking(num) {
      const code = parkingCode(num);
      const box = document.getElementById('q-parking');
      box.innerHTML = '';
      box.appendChild(card(`Tichet parcare ${num}`, code, `${code.slice(0, 6)} ${code.slice(6, 10)} ${code.slice(10, 14)} ${code.slice(14)}`));
    }
    document.getElementById('pk-new').addEventListener('click', () => {
      const num = String(1000 + Math.floor(Math.random() * 9000));
      document.getElementById('pk-num').value = num;
      showParking(num);
    });
    document.getElementById('pk-same').addEventListener('click', () => {
      const input = document.getElementById('pk-num');
      const num = input.value.replace(/\D/g, '').padStart(4, '0').slice(-4);
      input.value = num;
      showParking(num);
    });
    document.getElementById('tk-make').addEventListener('click', () => {
      const code = document.getElementById('tk-code').value.trim().toUpperCase();
      if (!code) return;
      const box = document.getElementById('q-ticket');
      box.innerHTML = '';
      box.appendChild(card('Bilet de acces', code));
    });
    document.getElementById('pk-new').click();
  })();
  </script>
<?php endif; ?>
</body>
</html>
