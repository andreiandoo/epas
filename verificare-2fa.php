<?php
/**
 * Pasul 2 al autentificării pentru clienții cu doi pași activi.
 * login.js trimite aici cu ?challenge=… după parola corectă.
 */
require_once __DIR__ . '/includes/config.php';

$pageTitle = 'Verificare în doi pași';
$bodyClass = 'min-h-screen flex bg-surface';
$authTitle = 'Încă un pas';
$authSubtitle = 'Contul tău e protejat cu autentificare în doi pași.';

$cssBundle = 'auth';
require_once __DIR__ . '/includes/head.php';
require_once __DIR__ . '/includes/auth-branding.php';
?>

    <div class="flex items-center justify-center flex-1 p-8">
        <div class="w-full max-w-md">
            <div class="p-8 bg-white border rounded-2xl border-border">
                <div class="mb-6 text-center">
                    <div class="flex items-center justify-center w-12 h-12 mx-auto mb-4 rounded-xl bg-primary/10 text-primary"><?= amb_icon('shield-check', 'w-6 h-6') ?></div>
                    <h2 class="text-2xl font-bold text-secondary">Verificare în doi pași</h2>
                    <p class="mt-2 text-muted" id="tfa-sub">Scrie codul de 6 cifre din aplicația de autentificare.</p>
                </div>

                <form id="tfa-form" class="space-y-5" novalidate>
                    <div>
                        <label for="tfa-code" class="block mb-2 text-sm font-medium text-secondary" id="tfa-label">Codul din aplicație</label>
                        <input type="text" id="tfa-code" class="w-full text-center input" style="font-size:22px;letter-spacing:.3em"
                               inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="123456"
                               autocapitalize="none" autocorrect="off" spellcheck="false">
                        <p id="tfa-error" class="mt-2 text-sm font-semibold text-primary" role="alert" hidden></p>
                    </div>
                    <button type="submit" id="tfa-submit" class="w-full text-white btn bg-primary btn-primary btn-lg">Confirmă</button>
                </form>

                <div class="mt-6 text-sm text-center">
                    <button type="button" id="tfa-recovery" class="font-medium text-primary">Nu ai telefonul? Folosește un cod de recuperare</button>
                </div>
                <p class="mt-4 text-sm text-center text-muted"><a href="/autentificare" class="text-primary">Înapoi la autentificare</a></p>
            </div>
        </div>
    </div>

<?php
$scriptsExtra = <<<'JS'
<script>
(function () {
    const params = new URLSearchParams(location.search);
    const challenge = params.get('challenge') || '';
    const form = document.getElementById('tfa-form');
    const input = document.getElementById('tfa-code');
    const err = document.getElementById('tfa-error');
    const btn = document.getElementById('tfa-submit');
    let recovery = false;

    const showError = (msg) => { err.textContent = msg; err.hidden = false; };

    if (!challenge) {
        showError('Sesiunea de verificare lipsește. Reia autentificarea.');
        btn.disabled = true;
    }

    input.addEventListener('input', () => {
        if (!recovery) input.value = input.value.replace(/\D/g, '').slice(0, 6);
        err.hidden = true;
    });
    input.focus();

    document.getElementById('tfa-recovery').addEventListener('click', (e) => {
        recovery = !recovery;
        input.value = '';
        input.maxLength = recovery ? 20 : 6;
        input.inputMode = recovery ? 'text' : 'numeric';
        input.placeholder = recovery ? 'XXXX-XXXX' : '123456';
        input.style.letterSpacing = recovery ? '.08em' : '.3em';
        document.getElementById('tfa-label').textContent = recovery ? 'Cod de recuperare' : 'Codul din aplicație';
        document.getElementById('tfa-sub').textContent = recovery
            ? 'Scrie unul dintre codurile de recuperare salvate. Fiecare merge o singură dată.'
            : 'Scrie codul de 6 cifre din aplicația de autentificare.';
        e.target.textContent = recovery ? 'Folosește codul din aplicație' : 'Nu ai telefonul? Folosește un cod de recuperare';
        input.focus();
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const code = input.value.trim();
        if (!recovery && code.length !== 6) { showError('Codul are 6 cifre.'); input.focus(); return; }
        if (recovery && code.length < 6) { showError('Scrie codul de recuperare complet.'); input.focus(); return; }

        btn.setAttribute('aria-busy', 'true');
        btn.disabled = true;
        btn.textContent = 'Se verifică…';
        try {
            const res = await AmbiletAPI.post('/customer/2fa/login', { challenge, code });
            const token = res.data && res.data.token;
            if (!token) throw new Error(res.message || 'Codul nu este valid.');
            const customer = res.data.customer || {};
            const role = { type: 'customer', token, display_name: customer.name || customer.full_name || customer.email || '' };
            if (typeof AmbiletMultiAuth !== 'undefined') {
                AmbiletMultiAuth.persistAllRoles([role], 'customer');
                await AmbiletMultiAuth.openSession(role);
            } else {
                AmbiletAuth.setCustomerSession(token, customer);
            }
            AmbiletNotifications.success('Conectare reușită!');
            setTimeout(() => { location.href = '/cont'; }, 400);
        } catch (error) {
            const expired = /expirat/i.test(error.message || '');
            showError(expired ? 'Sesiunea de verificare a expirat. Reia autentificarea.' : (error.message || 'Codul nu este valid. Încearcă din nou.'));
            input.value = '';
            input.focus();
            btn.removeAttribute('aria-busy');
            btn.disabled = expired;
            btn.textContent = 'Confirmă';
        }
    });
})();
</script>
JS;
require_once __DIR__ . '/includes/scripts.php';
?>
