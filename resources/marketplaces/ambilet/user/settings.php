<?php
require_once dirname(__DIR__) . '/includes/config.php';
$pageTitle = 'Setări';
$currentPage = 'settings';
$cssBundle = 'account';
require_once dirname(__DIR__) . '/includes/head.php';
require_once dirname(__DIR__) . '/includes/header.php';

// Județele României (valoarea salvată rămâne codul)
$judete = [
    'AB' => 'Alba', 'AR' => 'Arad', 'AG' => 'Argeș', 'BC' => 'Bacău', 'BH' => 'Bihor',
    'BN' => 'Bistrița-Năsăud', 'BT' => 'Botoșani', 'BR' => 'Brăila', 'BV' => 'Brașov',
    'B' => 'București', 'BZ' => 'Buzău', 'CL' => 'Călărași', 'CS' => 'Caraș-Severin',
    'CJ' => 'Cluj', 'CT' => 'Constanța', 'CV' => 'Covasna', 'DB' => 'Dâmbovița',
    'DJ' => 'Dolj', 'GL' => 'Galați', 'GR' => 'Giurgiu', 'GJ' => 'Gorj', 'HR' => 'Harghita',
    'HD' => 'Hunedoara', 'IL' => 'Ialomița', 'IS' => 'Iași', 'IF' => 'Ilfov',
    'MM' => 'Maramureș', 'MH' => 'Mehedinți', 'MS' => 'Mureș', 'NT' => 'Neamț',
    'OT' => 'Olt', 'PH' => 'Prahova', 'SJ' => 'Sălaj', 'SM' => 'Satu Mare',
    'SB' => 'Sibiu', 'SV' => 'Suceava', 'TR' => 'Teleorman', 'TM' => 'Timiș',
    'TL' => 'Tulcea', 'VL' => 'Vâlcea', 'VS' => 'Vaslui', 'VN' => 'Vrancea'
];
$judetOptions = function () use ($judete) {
    $html = '<option value="">Selectează județul</option>';
    foreach ($judete as $code => $name) {
        $html .= '<option value="' . $code . '">' . $name . '</option>';
    }
    return $html;
};
$sections = [
    ['date', 'Date personale', 'user'],
    ['securitate', 'Securitate', 'lock'],
    ['facturare', 'Facturare', 'file-text'],
    ['notificari', 'Notificări', 'bell'],
    ['confidentialitate', 'Confidențialitate', 'shield-check'],
    ['limba', 'Limbă și regiune', 'globe'],
    ['stergere', 'Ștergere cont', 'trash-2'],
];
?>

<link rel="stylesheet" href="<?= asset('assets/css/account-passes-tickets.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/account-settings.css') ?>">
<!-- QR pentru 2FA desenat în pagină (cheia secretă nu pleacă la un serviciu extern); aceeași bibliotecă ca aplicația de scanare -->
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js" defer></script>

<?php require_once dirname(__DIR__) . '/includes/user-wrap.php'; ?>
    <div class="ab" id="settings-root">
        <div class="ab-head">
            <div>
                <h1>Setări cont</h1>
                <p class="sub">Ce vrei să schimbi?</p>
            </div>
        </div>

        <!-- Scurtături spre ce caută lumea cel mai des -->
        <nav class="ab-jumpers" aria-label="Cele mai folosite setări">
            <a href="#securitate" data-sec="securitate"><?= amb_icon('lock', 'i') ?>Schimbă parola</a>
            <a href="#notificari" data-sec="notificari"><?= amb_icon('bell', 'i') ?>Emailuri primite</a>
            <a href="#facturare" data-sec="facturare"><?= amb_icon('file-text', 'i') ?>Adresa de facturare</a>
            <a href="#date" data-sec="date"><?= amb_icon('user', 'i') ?>Nume și telefon</a>
        </nav>

        <div class="ab-set">
            <nav class="ab-set__nav" aria-label="Secțiunile setărilor">
                <?php foreach ($sections as $i => [$key, $label, $icon]): ?>
                <a href="#<?= $key ?>" data-sec="<?= $key ?>" class="<?= $key === 'stergere' ? 'is-danger' : '' ?>" aria-current="<?= $i === 0 ? 'true' : 'false' ?>"><?= amb_icon($icon, 'i') ?><?= $label ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="ab-set__body">

                <!-- Date personale -->
                <section class="ab-card ab-sec" id="date" aria-labelledby="t-date">
                    <div>
                        <h2 id="t-date"><?= amb_icon('user', 'i') ?>Date personale</h2>
                        <p class="lede">Numele apare pe bilete și pe facturi.</p>
                    </div>
                    <div class="ab-photo">
                        <div class="ab-ava" id="avatarPreview"><span id="avatarInitials"></span></div>
                        <label class="ab-drop" for="avatarInput" id="avatarDrop">
                            <span class="ic"><?= amb_icon('camera', 'i') ?></span>
                            <span>
                                <b>Schimbă fotografia</b>
                                <small id="avatarStatus">Trage o poză aici sau alege una. JPG, PNG sau WebP, max. 2 MB.</small>
                            </span>
                            <input type="file" id="avatarInput" accept="image/jpeg,image/png,image/jpg,image/webp">
                        </label>
                    </div>
                    <form id="profileForm" class="ab-fgrid" novalidate>
                        <div class="ab-f"><label for="last_name">Nume</label><input type="text" id="last_name" name="last_name" autocomplete="family-name" placeholder="Popescu"></div>
                        <div class="ab-f"><label for="first_name">Prenume</label><input type="text" id="first_name" name="first_name" autocomplete="given-name" placeholder="Ion"></div>
                        <div class="ab-f full"><label for="email">Email</label><input type="email" id="email" name="email" disabled><span class="help"><?= amb_icon('lock', 'i') ?>Adresa de email nu poate fi modificată</span></div>
                        <div class="ab-f"><label for="birth_date">Data nașterii</label><input type="date" id="birth_date" name="birth_date"></div>
                        <div class="ab-f"><label for="gender">Sex</label>
                            <select id="gender" name="gender">
                                <option value="">Selectează</option>
                                <option value="female">Feminin</option>
                                <option value="male">Masculin</option>
                                <option value="other">Altul</option>
                            </select>
                        </div>
                        <div class="ab-f"><label for="phone">Telefon</label><input type="tel" id="phone" name="phone" inputmode="tel" autocomplete="tel" placeholder="+40 7XX XXX XXX"></div>
                        <div class="ab-f"><label for="state">Județ</label><select id="state" name="state"><?= $judetOptions() ?></select></div>
                        <div class="ab-f full"><label for="city">Oraș</label><input type="text" id="city" name="city" autocomplete="address-level2" placeholder="București"></div>
                        <div class="ab-formfoot ab-f full">
                            <span class="ab-saved" id="profileSaved" hidden><?= amb_icon('check', 'i') ?>Modificările au fost salvate</span>
                            <button type="submit" class="ab-btn primary" id="saveProfileBtn">Salvează modificările</button>
                        </div>
                    </form>
                </section>

                <!-- Securitate -->
                <section class="ab-card ab-sec" id="securitate" aria-labelledby="t-sec">
                    <h2 id="t-sec"><?= amb_icon('lock', 'i') ?>Securitate</h2>

                    <form class="ab-block" id="passwordForm" novalidate>
                        <div class="ab-block__hd"><b>Schimbare parolă</b></div>
                        <div class="ab-fgrid">
                            <div class="ab-f full"><label for="current_password">Parola curentă</label>
                                <div class="ab-pw"><input type="password" id="current_password" name="current_password" autocomplete="current-password" placeholder="Introdu parola curentă"><button type="button" data-eye="current_password" aria-label="Arată parola"><?= amb_icon('eye', 'i') ?></button></div>
                            </div>
                            <div class="ab-f"><label for="new_password">Parola nouă</label>
                                <div class="ab-pw"><input type="password" id="new_password" name="password" autocomplete="new-password" placeholder="Minim 8 caractere"><button type="button" data-eye="new_password" aria-label="Arată parola"><?= amb_icon('eye', 'i') ?></button></div>
                                <div class="ab-strength" id="passwordStrength" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
                                <div class="ab-pwrules"><span data-rule="len"><?= amb_icon('check', 'i') ?>Minim 8 caractere</span><span data-rule="mix"><?= amb_icon('check', 'i') ?>Litere și cifre</span></div>
                            </div>
                            <div class="ab-f" id="confirmField"><label for="confirm_password">Confirmă parola nouă</label>
                                <div class="ab-pw"><input type="password" id="confirm_password" name="password_confirmation" autocomplete="new-password" placeholder="Repetă parola nouă"><button type="button" data-eye="confirm_password" aria-label="Arată parola"><?= amb_icon('eye', 'i') ?></button></div>
                                <span class="err" id="confirmError" hidden><?= amb_icon('triangle-alert', 'i') ?>Parolele nu se potrivesc</span>
                            </div>
                        </div>
                        <div class="ab-formfoot">
                            <span class="ab-saved" id="passwordSaved" hidden><?= amb_icon('check', 'i') ?>Parola a fost schimbată</span>
                            <button type="submit" class="ab-btn primary" id="changePasswordBtn">Schimbă parola</button>
                        </div>
                    </form>

                    <div class="ab-block" id="twofaBlock">
                        <div class="ab-block__hd"><b><?= amb_icon('shield-check', 'i') ?>Autentificare în doi pași</b><span class="ab-chip" id="twofaChip">Se verifică…</span></div>
                        <div id="twofaBody"><p>Se încarcă…</p></div>
                    </div>

                    <div class="ab-block">
                        <div class="ab-block__hd"><b><?= amb_icon('monitor', 'i') ?>Sesiuni active</b><button type="button" class="ab-btn sm ghost" id="logoutOthersBtn" hidden>Deconectează celelalte</button></div>
                        <div id="sessionsList"><p>Se încarcă…</p></div>
                    </div>
                </section>

                <!-- Facturare -->
                <section class="ab-card ab-sec" id="facturare" aria-labelledby="t-fac">
                    <div>
                        <h2 id="t-fac"><?= amb_icon('file-text', 'i') ?>Adresa de facturare</h2>
                        <p class="lede">Această adresă va fi folosită pentru generarea facturilor.</p>
                    </div>
                    <form id="billingAddressForm" class="ab-fgrid" novalidate>
                        <div class="ab-f full"><label for="billing_address">Adresă</label><input type="text" id="billing_address" name="billing_address" autocomplete="street-address" placeholder="Strada, număr, bloc, apartament"></div>
                        <div class="ab-f"><label for="billing_city">Oraș</label><input type="text" id="billing_city" name="billing_city" autocomplete="address-level2" placeholder="București"></div>
                        <div class="ab-f"><label for="billing_state">Județ</label><select id="billing_state" name="billing_state"><?= $judetOptions() ?></select></div>
                        <div class="ab-f"><label for="billing_postal_code">Cod poștal</label><input type="text" id="billing_postal_code" name="billing_postal_code" inputmode="numeric" autocomplete="postal-code" placeholder="012345"></div>
                        <div class="ab-f"><label for="billing_country">Țara</label><select id="billing_country" name="billing_country"><option value="RO" selected>România</option></select></div>
                        <div class="ab-formfoot ab-f full">
                            <span class="ab-saved" id="billingSaved" hidden><?= amb_icon('check', 'i') ?>Adresa a fost salvată</span>
                            <button type="submit" class="ab-btn primary" id="saveBillingBtn">Salvează adresa</button>
                        </div>
                    </form>
                </section>

                <!-- Notificări -->
                <section class="ab-card ab-sec" id="notificari" aria-labelledby="t-notif">
                    <div>
                        <h2 id="t-notif"><?= amb_icon('bell', 'i') ?>Notificări email</h2>
                        <p class="lede">Se salvează pe loc, când schimbi un comutator.</p>
                    </div>
                    <div>
                        <div class="ab-swrow">
                            <div><b id="lbl-orders">Confirmare comenzi</b><p>Primește email cu detaliile comenzii și biletele</p></div>
                            <div style="display:flex;align-items:center;gap:10px"><span class="st is-busy">Obligatoriu</span><button type="button" class="ab-switch-btn" role="switch" aria-checked="true" aria-labelledby="lbl-orders" disabled></button></div>
                        </div>
                        <div class="ab-swrow">
                            <div><b id="lbl-reminders">Remindere evenimente</b><p>Primește reminder cu 24h înainte de eveniment</p></div>
                            <div style="display:flex;align-items:center;gap:10px"><span class="st" data-st="reminders"></span><button type="button" class="ab-switch-btn" role="switch" aria-checked="false" aria-labelledby="lbl-reminders" data-pref="reminders"></button></div>
                        </div>
                        <div class="ab-swrow">
                            <div><b id="lbl-newsletter">Newsletter și oferte</b><p>Află despre evenimente noi și oferte speciale</p></div>
                            <div style="display:flex;align-items:center;gap:10px"><span class="st" data-st="newsletter"></span><button type="button" class="ab-switch-btn" role="switch" aria-checked="false" aria-labelledby="lbl-newsletter" data-pref="newsletter"></button></div>
                        </div>
                        <div class="ab-swrow">
                            <div><b id="lbl-favorites">Actualizări favorite</b><p>Primește notificări când evenimentele favorite se apropie</p></div>
                            <div style="display:flex;align-items:center;gap:10px"><span class="st" data-st="favorites"></span><button type="button" class="ab-switch-btn" role="switch" aria-checked="false" aria-labelledby="lbl-favorites" data-pref="favorites"></button></div>
                        </div>
                    </div>
                </section>

                <!-- Confidențialitate și date -->
                <section class="ab-card ab-sec" id="confidentialitate" aria-labelledby="t-priv">
                    <h2 id="t-priv"><?= amb_icon('shield-check', 'i') ?>Confidențialitate și datele tale</h2>
                    <div>
                        <div class="ab-swrow">
                            <div><b id="lbl-public">Profil public</b><p>Permite altor utilizatori să vadă pagina ta de profil cu gusturile muzicale și statisticile tale</p></div>
                            <div style="display:flex;align-items:center;gap:10px"><span class="st" data-st="public"></span><button type="button" class="ab-switch-btn" role="switch" aria-checked="false" aria-labelledby="lbl-public" data-public></button></div>
                        </div>
                        <div class="ab-swrow">
                            <div><b id="lbl-history">Istoric navigare</b><p>Salvează evenimentele vizualizate pentru recomandări personalizate</p></div>
                            <div style="display:flex;align-items:center;gap:10px"><span class="st" data-st="history"></span><button type="button" class="ab-switch-btn" role="switch" aria-checked="false" aria-labelledby="lbl-history" data-pref="history"></button></div>
                        </div>
                        <div class="ab-swrow">
                            <div><b id="lbl-marketing">Cookie-uri marketing</b><p>Permite afișarea de reclame personalizate</p></div>
                            <div style="display:flex;align-items:center;gap:10px"><span class="st" data-st="marketing"></span><button type="button" class="ab-switch-btn" role="switch" aria-checked="false" aria-labelledby="lbl-marketing" data-pref="marketing"></button></div>
                        </div>
                    </div>
                    <div class="ab-block">
                        <div class="ab-block__hd"><b><?= amb_icon('download', 'i') ?>Descarcă datele tale</b></div>
                        <p>Pregătim o arhivă cu datele contului, comenzile, biletele, punctele și preferințele. Durează câteva minute, apoi o descarci de aici.</p>
                        <div id="exportBody" class="ab-actions"><button type="button" class="ab-btn sm" id="exportBtn">Cere arhiva</button></div>
                    </div>
                </section>

                <!-- Limbă și regiune -->
                <section class="ab-card ab-sec" id="limba" aria-labelledby="t-lang">
                    <h2 id="t-lang"><?= amb_icon('globe', 'i') ?>Limbă și regiune</h2>
                    <div class="ab-fgrid">
                        <div class="ab-f"><label for="language">Limba</label>
                            <select id="language">
                                <option value="ro" selected>Română</option>
                                <option value="en">English</option>
                            </select>
                            <span class="help" id="languageHelp">Biletele și emailurile comenzilor noi vin în limba aleasă, unde evenimentul are traducere.</span>
                        </div>
                        <div class="ab-f"><label for="currency">Moneda</label>
                            <select id="currency" disabled>
                                <option value="RON" selected>RON (Lei)</option>
                                <option value="EUR">EUR (Euro)</option>
                            </select>
                            <span class="help">Moneda este determinată automat</span>
                        </div>
                    </div>
                </section>

                <!-- Ștergere cont -->
                <section class="ab-card ab-sec is-danger" id="stergere" aria-labelledby="t-del">
                    <h2 id="t-del"><?= amb_icon('trash-2', 'i') ?>Ștergere cont</h2>
                    <p style="font-size:14px">Odată ce contul este șters, toate datele tale vor fi șterse permanent. Această acțiune este ireversibilă.</p>
                    <div class="ab-lock" id="deleteLock"><?= amb_icon('triangle-alert', 'i') ?><span id="deleteLockText">Dacă ai bilete pentru evenimente viitoare, nu vei putea șterge contul până când acestea nu au loc.</span></div>
                    <div><button type="button" class="ab-btn danger" id="deleteAccountBtn"><?= amb_icon('trash-2', 'i') ?>Șterge contul meu</button></div>
                </section>
            </div>
        </div>
    </div>

    <!-- Confirmare ștergere cont -->
    <div class="ab-dlg-bg" id="deleteModal" hidden>
        <form class="ab-dlg" id="deleteAccountForm" role="dialog" aria-modal="true" aria-labelledby="deleteTitle" novalidate>
            <h3 id="deleteTitle">Confirmă ștergerea contului</h3>
            <p>Această acțiune este <strong style="color:#1E293B">permanentă și ireversibilă</strong>. Pentru a confirma, introdu parola ta.</p>
            <div class="ab-f"><label for="delete_password">Parola</label>
                <div class="ab-pw"><input type="password" id="delete_password" name="password" autocomplete="current-password" placeholder="Introdu parola ta"><button type="button" data-eye="delete_password" aria-label="Arată parola"><?= amb_icon('eye', 'i') ?></button></div>
            </div>
            <div class="ab-f"><label for="delete_reason">Motiv (opțional)</label>
                <select id="delete_reason" name="reason">
                    <option value="">Selectează un motiv</option>
                    <option value="Nu mai am nevoie de cont">Nu mai am nevoie de cont</option>
                    <option value="Am un alt cont">Am un alt cont</option>
                    <option value="Primesc prea multe emailuri">Primesc prea multe emailuri</option>
                    <option value="Probleme de confidențialitate">Probleme de confidențialitate</option>
                    <option value="Alt motiv">Alt motiv</option>
                </select>
            </div>
            <div class="row">
                <button type="button" class="ab-btn" data-close-delete>Anulează</button>
                <button type="submit" class="ab-btn primary" id="confirmDeleteBtn">Șterge definitiv</button>
            </div>
        </form>
    </div>
<?php
require_once dirname(__DIR__) . '/includes/user-wrap-end.php';
require_once dirname(__DIR__) . '/includes/user-footer.php';
?>

<?php
$scriptsExtra = '<script defer src="' . asset('assets/js/pages/user-settings.js') . '"></script>';
require_once dirname(__DIR__) . '/includes/scripts.php';
?>
