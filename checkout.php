<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/cart-locale.php';
require_once __DIR__ . '/includes/api.php';

// Cardul cadou apare la plată doar după pornirea vânzării (sau în test, cu cheia din cookie)
$gcTestKey = preg_match('/^[a-f0-9]{24}$/', (string) ($_COOKIE['amb_pass_test'] ?? '')) ? (string) $_COOKIE['amb_pass_test'] : '';
$gcOptions = api_get('/gift-cards/shop', array_filter(['test' => $gcTestKey]));
$giftCardsOn = !empty($gcOptions['data']['open']);
$pageTitle = ct('checkout_h1');
$pageDescription = ct('checkout_subtitle');
$cssBundle = 'checkout';
require_once __DIR__ . '/includes/head.php';
require_once __DIR__ . '/includes/header.php';
?>

    <!-- Progress Steps -->
    <div class="bg-white border-b border-gray-200 mt-17 mobile:mt-18">
        <div class="px-4 py-4 mx-auto max-w-7xl">
            <div class="flex items-center justify-center gap-4">
                <div class="flex items-center gap-2">
                    <div class="flex items-center justify-center w-8 h-8 text-white bg-green-500 rounded-full">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    </div>
                    <span class="text-sm font-medium text-green-600"><?= htmlspecialchars(ct('checkout_step_cart')) ?></span>
                </div>
                <div class="w-12 h-px bg-green-500"></div>
                <div class="flex items-center gap-2">
                    <div class="flex items-center justify-center w-8 h-8 text-sm font-bold text-white rounded-full bg-primary">2</div>
                    <span class="text-sm font-semibold text-primary"><?= htmlspecialchars(ct('checkout_step_checkout')) ?></span>
                </div>
                <div class="w-12 h-px bg-gray-300"></div>
                <div class="flex items-center gap-2">
                    <div class="flex items-center justify-center w-8 h-8 text-sm font-bold text-gray-400 bg-gray-100 border border-gray-200 rounded-full">3</div>
                    <span class="text-sm text-gray-400"><?= htmlspecialchars(ct('checkout_step_confirm')) ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Reservation Timer -->
    <style>
        @media (max-width: 768px) {
            #timer-bar .timer-row { flex-wrap: wrap; column-gap: 6px; row-gap: 2px; font-size: 13px; line-height: 1.3; text-align: center; }
            #timer-bar .timer-row svg { width: 18px; height: 18px; flex-shrink: 0; color: #1E293B !important; }
            #timer-bar #countdown { color: #1E293B !important; white-space: nowrap; flex-shrink: 0; font-size: 15px; }
        }
    </style>
    <div id="timer-bar" class="hidden border-b bg-warning/10 border-warning/20 mobile:sticky mobile:top-18 mobile:bg-warning mobile:z-20">
        <div class="px-4 py-3 mx-auto max-w-7xl">
            <div class="flex items-center justify-center gap-2 text-sm timer-row">
                <svg class="w-5 h-5 text-warning" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span class="text-secondary"><?= htmlspecialchars(ct('checkout_timer_label')) ?></span>
                <span id="countdown" class="font-bold countdown text-warning tabular-nums">14:59</span>
                <span class="text-secondary"><?= htmlspecialchars(ct('timer_minutes')) ?></span>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <main class="px-4 py-8 mx-auto max-w-7xl">
        <div class="flex flex-col gap-8 lg:flex-row">
            <!-- Left Column - Checkout Form -->
            <div class="lg:w-2/3">
                <h1 class="mb-6 text-2xl font-bold md:text-3xl text-secondary"><?= htmlspecialchars(ct('checkout_h1')) ?></h1>

                <!-- In-app browser notice (Facebook / Instagram / TikTok ...): shown by checkout-page.js -->
                <div id="inapp-banner" class="hidden p-5 mb-6 border-2 rounded-2xl border-warning/40 bg-warning/10" data-lang="<?= htmlspecialchars($cartLocale) ?>">
                    <p class="mb-1 font-bold text-secondary"><?= htmlspecialchars(ct('inapp_title')) ?></p>
                    <p class="mb-4 text-sm text-secondary" id="inapp-body" data-template="<?= htmlspecialchars(ct('inapp_body')) ?>"></p>
                    <div class="flex flex-wrap gap-2">
                        <a id="inapp-open" href="#" class="inline-flex items-center justify-center px-4 py-2.5 text-sm font-bold text-white rounded-xl bg-primary" data-label-ios="<?= htmlspecialchars(ct('inapp_open_safari')) ?>" data-label-android="<?= htmlspecialchars(ct('inapp_open_chrome')) ?>"></a>
                        <button type="button" id="inapp-copy" class="px-4 py-2.5 text-sm font-semibold bg-white border-2 rounded-xl border-border text-secondary" data-copied="<?= htmlspecialchars(ct('inapp_copied')) ?>"><?= htmlspecialchars(ct('inapp_copy')) ?></button>
                        <button type="button" id="inapp-dismiss" class="px-3 py-2.5 text-sm underline text-muted"><?= htmlspecialchars(ct('inapp_dismiss')) ?></button>
                    </div>
                    <input id="inapp-link" type="text" readonly class="hidden w-full px-3 py-2 mt-3 text-xs bg-white border rounded-lg border-border text-secondary">
                    <p class="mt-3 text-xs text-muted" id="inapp-hint" data-hint-ios="<?= htmlspecialchars(ct('inapp_hint_ios')) ?>" data-hint-android="<?= htmlspecialchars(ct('inapp_hint_android')) ?>"></p>
                </div>

                <!-- Loading State -->
                <div id="checkout-loading" class="space-y-6">
                    <div class="h-48 skeleton rounded-2xl"></div>
                    <div class="h-64 skeleton rounded-2xl"></div>
                    <div class="h-48 skeleton rounded-2xl"></div>
                </div>

                <!-- Checkout Form -->
                <div id="checkout-form" class="hidden">
                    <!-- Buyer Information -->
                    <div class="p-6 mb-6 bg-white border rounded-2xl border-border">
                        <div class="flex items-center justify-between mb-4">
                            <h2 class="flex items-center gap-2 text-lg font-bold text-secondary">
                                <span class="flex items-center justify-center w-8 h-8 text-sm font-bold rounded-lg bg-primary/10 text-primary">1</span>
                                <?= htmlspecialchars(ct('buyer_info')) ?>
                            </h2>
                            <!-- Login button for guests -->
                            <button type="button" id="guest-login-btn" onclick="CheckoutPage.showLoginModal()" class="items-center hidden gap-2 px-4 py-2 text-sm font-medium transition-all border-2 rounded-xl text-primary border-primary hover:bg-primary hover:text-white" aria-label="<?= htmlspecialchars(ct('login_existing_aria')) ?>">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
                                <?= htmlspecialchars(ct('login_existing')) ?>
                            </button>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label class="block mb-2 text-sm font-medium text-secondary"><?= htmlspecialchars(ct('last_name_required')) ?></label>
                                <input type="text" id="buyer-last-name" class="w-full px-4 py-3 border-2 input-field border-border rounded-xl focus:outline-none" placeholder="Ex: Popescu" required>
                            </div>
                            <div>
                                <label class="block mb-2 text-sm font-medium text-secondary"><?= htmlspecialchars(ct('first_name_required')) ?></label>
                                <input type="text" id="buyer-first-name" class="w-full px-4 py-3 border-2 input-field border-border rounded-xl focus:outline-none" placeholder="Ex: Ion" required>
                            </div>
                            <div>
                                <label class="block mb-2 text-sm font-medium text-secondary"><?= htmlspecialchars(ct('email_required')) ?></label>
                                <input type="email" id="buyer-email" autocomplete="off" class="w-full px-4 py-3 border-2 input-field border-border rounded-xl focus:outline-none" required>
                            </div>
                            <div>
                                <label class="block mb-2 text-sm font-medium text-secondary"><?= htmlspecialchars(ct('email_confirm')) ?></label>
                                <input type="email" id="buyer-email-confirm" autocomplete="new-password" onpaste="return false;" ondrop="return false;" class="w-full px-4 py-3 border-2 input-field border-border rounded-xl focus:outline-none" required>
                                <p id="email-mismatch-error" class="hidden mt-1 text-sm text-primary"><?= htmlspecialchars(ct('email_mismatch')) ?></p>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block mb-2 text-sm font-medium text-secondary"><?= htmlspecialchars(ct('phone_required')) ?></label>
                                <input type="tel" id="buyer-phone" class="w-full px-4 py-3 border-2 input-field border-border rounded-xl focus:outline-none" required>
                            </div>
                            <!-- Auto-create account checkbox (guests only) -->
                            <div id="create-account-row" class="hidden md:col-span-2">
                                <label class="flex items-center gap-3 cursor-pointer select-none">
                                    <input type="checkbox" id="createAccountCheckbox" class="w-5 h-5 border-2 rounded accent-primary border-border">
                                    <span class="text-sm text-secondary"><?= htmlspecialchars(ct('create_account_auto')) ?></span>
                                </label>
                                <p class="mt-1 ml-8 text-xs text-muted"><?= htmlspecialchars(ct('create_account_hint')) ?></p>
                            </div>
                        </div>

                        <!-- Factură pe persoană juridică (apare doar dacă e activă în Setări) -->
                        <div id="company-invoice-section" class="hidden pt-5 mt-5 border-t border-border"
                             data-pf-note="<?= htmlspecialchars(ct('company_invoice_pf_note')) ?>"
                             data-required="<?= htmlspecialchars(ct('company_invoice_required')) ?>">
                            <label class="flex items-center gap-3 cursor-pointer select-none">
                                <input type="checkbox" id="companyInvoiceCheckbox" class="w-5 h-5 border-2 rounded accent-primary border-border" onchange="CheckoutPage.toggleCompanyInvoice()">
                                <span class="text-sm font-medium text-secondary"><?= htmlspecialchars(ct('company_invoice_toggle')) ?></span>
                            </label>
                            <div id="company-invoice-fields" class="hidden mt-4">
                                <label for="company-cui" class="block mb-2 text-sm font-medium text-secondary"><?= htmlspecialchars(ct('company_cui')) ?></label>
                                <div class="flex gap-2">
                                    <input type="text" id="company-cui" inputmode="text" autocomplete="off" maxlength="14" class="flex-1 min-w-0 px-4 py-3 uppercase border-2 input-field border-border rounded-xl focus:outline-none" placeholder="<?= htmlspecialchars(ct('company_invoice_cui_placeholder')) ?>">
                                    <button type="button" id="company-cui-btn" onclick="CheckoutPage.lookupCompany()" class="btn btn-primary px-5 py-3 text-sm rounded-xl"><?= htmlspecialchars(ct('company_invoice_check')) ?></button>
                                </div>
                                <p id="company-cui-error" class="hidden mt-2 text-sm text-primary" role="alert"></p>
                                <div id="company-card" class="hidden p-4 mt-3 text-sm border rounded-xl bg-surface border-border" aria-live="polite"></div>
                                <p id="company-pf-note" class="hidden mt-3 text-xs font-medium text-amber-600"></p>
                                <p class="mt-2 text-xs text-muted"><?= htmlspecialchars(ct('company_invoice_hint')) ?></p>
                                <!-- Doar pentru vizitatori fără cont: facturile se regăsesc în /cont/facturi -->
                                <div id="company-account-nudge" class="hidden p-4 mt-4 text-sm border rounded-xl border-primary/20 bg-primary/5">
                                    <p class="font-semibold text-secondary"><?= htmlspecialchars(ct('company_account_title')) ?></p>
                                    <p class="mt-1 text-muted"><?= htmlspecialchars(ct('company_account_text')) ?></p>
                                    <button type="button" id="company-account-btn" onclick="CheckoutPage.enableAccountForInvoices()" class="btn btn-primary px-4 py-2 mt-3 text-sm rounded-xl"><?= htmlspecialchars(ct('company_account_btn')) ?></button>
                                    <p id="company-account-done" class="hidden mt-3 text-sm font-medium text-success" aria-live="polite"><?= htmlspecialchars(ct('company_account_done')) ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Beneficiaries Section -->
                    <div class="p-6 mb-6 bg-white border rounded-2xl border-border">
                        <div class="flex items-center justify-between mb-4">
                            <h2 class="flex items-center gap-2 text-lg font-bold text-secondary">
                                <span class="flex items-center justify-center w-8 h-8 text-sm font-bold rounded-lg bg-primary/10 text-primary">2</span>
                                <?= htmlspecialchars(ct('beneficiaries_title')) ?>
                            </h2>
                            <span id="beneficiaries-count" class="text-sm text-muted">0 <?= htmlspecialchars(ct('cart_items_unit')) ?></span>
                        </div>

                        <div class="flex items-center justify-between p-4 mb-4 bg-surface rounded-xl mobile:flex-col mobile:gap-y-2">

                            <div class="flex items-start gap-3" id="allTicketsToEmail">
                                <svg class="w-5 h-5 text-success flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <div class="text-sm text-muted">
                                    <p class="font-medium text-secondary"><?= htmlspecialchars(ct('tickets_to_email')) ?></p>
                                </div>
                            </div>

                            <!-- Different beneficiaries toggle -->
                            <label class="flex items-center gap-3 cursor-pointer">
                                <input type="checkbox" id="differentBeneficiaries" class="checkbox-custom" onchange="CheckoutPage.toggleBeneficiaries()">
                                <span class="text-sm font-medium text-secondary"><?= htmlspecialchars(ct('different_beneficiaries')) ?></span>
                            </label>
                        </div>

                        <!-- Beneficiaries List (hidden by default) -->
                        <div id="beneficiariesList" class="hidden mt-6 space-y-4"></div>
                    </div>

                    <!-- Ticket Insurance (shown dynamically if enabled) -->
                    <div id="insurance-section" class="hidden mb-6 bg-white">
                        <h2 class="flex items-center gap-2 mb-4 text-lg font-bold text-secondary">
                            <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-success/10">
                                <svg class="w-5 h-5 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            </span>
                            <span id="insurance-label"><?= htmlspecialchars(ct('insurance_label')) ?></span>
                        </h2>

                        <div class="flex items-start gap-4">
                            <label class="flex items-start flex-1 gap-3 p-4 transition-all border-2 cursor-pointer rounded-xl hover:border-success" id="insurance-option">
                                <input type="checkbox" id="insuranceCheckbox" class="checkbox-custom mt-0.5">
                                <div class="flex-1">
                                    <div class="flex items-center justify-between mb-1">
                                        <span class="font-medium text-secondary" id="insurance-title"><?= htmlspecialchars(ct('insurance_protection')) ?></span>
                                        <span class="font-bold text-success" id="insurance-price">+5.00 lei</span>
                                    </div>
                                    <p class="text-sm text-muted" id="insurance-description"><?= htmlspecialchars(ct('insurance_description')) ?></p>
                                    <p class="hidden mt-2 text-xs font-medium text-amber-600" id="insurance-partial-note"></p>
                                    <a href="#" id="insurance-terms-link" class="hidden mt-2 text-xs text-primary hover:underline"><?= htmlspecialchars(ct('insurance_terms')) ?></a>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Terms -->
                    <div class="p-6 mb-6 bg-white border rounded-2xl border-border">
                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox" id="termsCheckbox" class="checkbox-custom mt-0.5" required>
                            <span class="text-sm text-muted">
                                <?= htmlspecialchars(ct('terms_full')) ?> <a href="/termeni" class="text-primary"><?= htmlspecialchars(ct('terms_link_text')) ?></a>,
                                <a href="/confidentialitate" class="text-primary"><?= htmlspecialchars(ct('privacy_link_text')) ?></a> <?= htmlspecialchars(ct('and')) ?>
                                <a href="/retur" class="text-primary"><?= htmlspecialchars(ct('return_link_text')) ?></a>.
                            </span>
                        </label>

                        <label class="flex items-start gap-3 mt-4 cursor-pointer">
                            <input type="checkbox" id="newsletterCheckbox" class="checkbox-custom mt-0.5">
                            <span class="text-sm text-muted">
                                <?= htmlspecialchars(ct('newsletter_full')) ?> <?= SITE_NAME ?> <?= htmlspecialchars(ct('newsletter_full_suffix')) ?>
                            </span>
                        </label>
                    </div>

                    <!-- Payment Method -->
                    <div class="p-6 bg-white border rounded-2xl border-border">
                        <h2 class="flex items-center gap-2 mb-4 text-lg font-bold text-secondary">
                            <span class="flex items-center justify-center w-8 h-8 text-sm font-bold rounded-lg bg-primary/10 text-primary">3</span>
                            <?= htmlspecialchars(ct('payment_method')) ?>
                        </h2>

                        <div class="space-y-3">
                            <!-- Credit Card - Netopia -->
                            <label class="flex items-center gap-4 p-4 border-2 cursor-pointer payment-option selected border-border rounded-xl">
                                <div class="payment-radio"></div>
                                <div class="flex items-center justify-between flex-1">
                                    <div class="flex items-center gap-3">
                                        <div class="flex items-center justify-center w-12 h-8 rounded bg-gradient-to-r from-blue-600 to-blue-800">
                                            <span class="text-white text-[10px] font-bold">NETOPIA</span>
                                        </div>
                                        <div>
                                            <p class="font-semibold text-secondary"><?= htmlspecialchars(ct('card_bank')) ?></p>
                                            <p class="text-xs text-muted"><?= htmlspecialchars(ct('card_bank_brands')) ?></p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 mobile:hidden">
                                        <img src="https://upload.wikimedia.org/wikipedia/commons/5/5c/Visa_Inc._logo_%282021%E2%80%93present%29.svg" alt="Visa" class="h-5">
                                        <svg class="h-5 w-auto" viewBox="0 0 38 24" role="img" aria-label="Mastercard"><circle cx="13" cy="12" r="10" fill="#EB001B"/><circle cx="25" cy="12" r="10" fill="#F79E1B"/><path d="M19 4a10 10 0 0 1 0 16 10 10 0 0 1 0-16z" fill="#FF5F00"/></svg>
                                    </div>
                                </div>
                                <input type="radio" name="payment" value="card" class="hidden" checked>
                            </label>

                            <!-- Card Cultural (hidden by default, shown by JS if enabled in payment config) -->
                            <label id="cultural-card-option" class="flex items-center hidden gap-4 p-4 border-2 cursor-pointer payment-option border-border rounded-xl">
                                <div class="payment-radio"></div>
                                <div class="flex items-center justify-between flex-1">
                                    <div class="flex items-center gap-3">
                                        <div class="flex items-center justify-center w-12 h-8 rounded bg-gradient-to-r from-purple-600 to-purple-800">
                                            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                                        </div>
                                        <div>
                                            <p class="font-semibold text-secondary"><?= htmlspecialchars(ct('card_cultural')) ?></p>
                                            <p class="text-xs text-muted"><?= htmlspecialchars(ct('card_cultural_brands')) ?></p>
                                        </div>
                                    </div>
                                </div>
                                <input type="radio" name="payment" value="card_cultural" class="hidden">
                            </label>
                        </div>

                        <!-- Accepted wallets info (informational only) -->
                        <div class="flex flex-wrap items-center gap-3 px-1 mt-4">
                            <span class="text-xs text-muted"><?= htmlspecialchars(ct('accept_also')) ?></span>
                            <div class="flex items-center gap-1.5 px-2.5 py-1 bg-white border rounded-lg border-border">
                                <svg class="h-3.5 mobile:h-5" viewBox="0 0 24 24" fill="none">
                                    <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
                                    <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
                                    <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
                                    <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
                                </svg>
                                <span class="text-[11px] font-medium text-secondary mobile:text-base">Google Pay</span>
                            </div>
                            <div class="flex items-center gap-1 px-2.5 py-1 bg-black rounded-lg">
                                <svg class="h-3 mobile:h-5" viewBox="0 0 24 24" fill="white">
                                    <path d="M17.05 20.28c-.98.95-2.05.8-3.08.35-1.09-.46-2.09-.48-3.24 0-1.44.62-2.2.44-3.06-.35C2.79 15.25 3.51 7.59 9.05 7.31c1.35.07 2.29.74 3.08.8 1.18-.24 2.31-.93 3.57-.84 1.51.12 2.65.72 3.4 1.8-3.12 1.87-2.38 5.98.48 7.13-.57 1.5-1.31 2.99-2.54 4.09l.01-.01zM12.03 7.25c-.15-2.23 1.66-4.07 3.74-4.25.29 2.58-2.34 4.5-3.74 4.25z"/>
                                </svg>
                                <span class="text-[11px] font-medium text-white mobile:text-base">Pay</span>
                            </div>
                        </div>

                        <!-- Card Form Info (shown for Card bancar) -->
                        <div id="cardForm" class="p-4 mt-4 bg-surface rounded-xl">
                            <p class="mb-4 text-sm text-muted"><?= htmlspecialchars(ct('card_form_info')) ?></p>
                            <div class="flex items-center gap-2 text-xs mobile:text-sm text-muted">
                                <svg class="w-4 h-4 text-success mobile:h-5 mobile:w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                <?= htmlspecialchars(ct('secure_processed')) ?>
                            </div>
                        </div>

                        <!-- Card Cultural: the extra fee explained before paying (the rate comes from the payment settings) -->
                        <div id="culturalCardInfo" class="p-4 mt-4 bg-surface rounded-xl" style="display:none">
                            <p class="mb-2 text-sm font-semibold text-secondary"><?= htmlspecialchars(ct('cultural_card_surcharge')) ?></p>
                            <p class="mb-3 text-sm text-muted"><?= str_replace('<strong>4%</strong>', '<strong id="cultural-card-rate">4%</strong>', ct('cultural_card_surcharge_text')) ?></p>
                            <p class="text-sm text-muted"><?= htmlspecialchars(ct('cultural_card_redirect')) ?></p>
                        </div>
                    </div>
                </div>

                <!-- Empty Cart State -->
                <div id="empty-cart" class="hidden p-12 text-center bg-white border rounded-2xl border-border">
                    <div class="flex items-center justify-center w-24 h-24 mx-auto mb-6 rounded-full bg-surface">
                        <svg class="w-12 h-12 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                    </div>
                    <h3 class="mb-2 text-xl font-bold text-secondary"><?= htmlspecialchars(ct('empty_cart_title')) ?></h3>
                    <p class="mb-6 text-muted"><?= htmlspecialchars(ct('empty_cart_short')) ?></p>
                    <a href="/evenimente<?= $cartLocale !== 'ro' ? '?lang=' . urlencode($cartLocale) : '' ?>" class="inline-flex items-center gap-2 px-6 py-3 font-bold text-white btn-primary bg-primary rounded-xl">
                        <?= htmlspecialchars(ct('discover_events')) ?>
                    </a>
                </div>
            </div>

            <!-- Right Column - Order Summary -->
            <div class="lg:w-1/3">
                <div id="summary-section" class="sticky hidden top-24">
                    <div class="overflow-hidden bg-white border rounded-2xl border-border">
                        <div class="p-6 border-b border-border">
                            <h2 class="text-xl font-bold text-secondary"><?= htmlspecialchars(ct('summary_title')) ?></h2>
                        </div>

                        <div class="p-6">
                            <!-- Event Info -->
                            <div id="event-info" class="flex gap-4 pb-6 mb-6 border-b border-border"></div>

                            <!-- Items Summary -->
                            <div id="items-summary" class="mb-6 space-y-3"></div>

                            <!-- Card cadou -->
                            <?php if ($giftCardsOn): ?>
                            <div id="gift-card-box" class="mb-6">
                                <!-- clientul logat are un card primit: îl folosește dintr-un clic -->
                                <div id="gift-card-offer" style="display:none;align-items:center;gap:12px;padding:12px 14px;margin-bottom:10px;border-radius:14px;background:#FBE9EC;border:1px solid #F3C7CF">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#A51C30" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:0 0 auto"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>
                                    <span id="gift-card-offer-text" style="flex:1 1 auto;font-size:14px;line-height:1.4;color:#1E293B"></span>
                                    <button type="button" id="gift-card-offer-use" style="flex:0 0 auto;height:36px;padding:0 14px;border:0;border-radius:10px;background:#A51C30;color:#fff;font-weight:700;font-size:13px;cursor:pointer">Folosește</button>
                                </div>
                                <button type="button" id="gift-card-toggle" class="flex items-center gap-2 text-sm font-semibold text-primary" aria-expanded="false" aria-controls="gift-card-form">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12v8H4v-8M2 7h20v5H2zM12 22V7M12 7a3 3 0 10-3-3c0 2 3 3 3 3zm0 0a3 3 0 113-3c0 2-3 3-3 3z"/></svg>
                                    Ai un card cadou?
                                </button>
                                <div id="gift-card-form" class="hidden mt-3 space-y-2">
                                    <div class="grid grid-cols-3 gap-2">
                                        <input id="gift-card-code" type="text" autocomplete="off" autocapitalize="characters" placeholder="GC-XXXX-XXXX-XXXX" aria-label="Codul cardului cadou" class="col-span-2 px-3 py-2.5 text-sm border rounded-xl border-border focus:border-primary focus:outline-none">
                                        <input id="gift-card-pin" type="text" inputmode="numeric" maxlength="6" autocomplete="off" placeholder="PIN" aria-label="PIN-ul cardului cadou" class="px-3 py-2.5 text-sm border rounded-xl border-border focus:border-primary focus:outline-none">
                                    </div>
                                    <button type="button" id="gift-card-apply" class="w-full py-2.5 text-sm font-semibold border rounded-xl border-primary text-primary">Folosește cardul</button>
                                    <p id="gift-card-msg" class="text-xs" role="status"></p>
                                </div>
                                <div id="gift-card-applied" class="hidden p-3 text-sm rounded-xl bg-success/5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-semibold text-success">Card cadou <span id="gift-card-applied-code"></span></span>
                                        <button type="button" id="gift-card-remove" class="text-xs font-semibold underline text-muted">Scoate</button>
                                    </div>
                                    <p id="gift-card-applied-note" class="mt-1 text-xs text-muted"></p>
                                </div>
                            </div>
                            <?php endif; ?>

                            <div class="pt-4 space-y-3 border-t border-border">
                                <!-- Dynamic taxes container -->
                                <div id="taxes-container" class="space-y-2">
                                    <!-- Taxes will be rendered dynamically by JS -->
                                </div>
                                
                                <!-- Subtotal: hidden (kept for the script that fills it) -->
                                <div class="flex justify-between text-sm" style="display:none">
                                    <span class="text-muted"><?= htmlspecialchars(ct('subtotal')) ?> (<span id="summary-items">0</span> <?= htmlspecialchars(ct('cart_items_unit')) ?>)</span>
                                    <span id="summary-subtotal" class="font-medium">0.00 lei</span>
                                </div>

                                <!-- Discount Row -->
                                <div id="discount-row" class="flex justify-between hidden p-2 -mx-2 text-sm rounded-lg bg-success/5">
                                    <span class="flex items-center gap-1 text-success">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                                        <span id="discount-label"><?= htmlspecialchars(ct('discount_short')) ?></span>
                                    </span>
                                    <span id="discount-amount" class="font-medium text-success">-0.00 lei</span>
                                </div>

                                <!-- Insurance Row (shown if selected) -->
                                <div id="insurance-row" class="flex justify-between hidden p-2 -mx-2 text-sm rounded-lg bg-success/5">
                                    <span class="flex items-center gap-1 text-success">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                        <span id="insurance-row-label"><?= htmlspecialchars(ct('insurance_label')) ?></span>
                                    </span>
                                    <span id="insurance-row-amount" class="font-medium text-success">+0.00 lei</span>
                                </div>

                                <!-- Card cadou -->
                                <div id="gift-card-row" class="flex justify-between hidden p-2 -mx-2 text-sm rounded-lg bg-success/5">
                                    <span class="text-success">Plătit cu cardul cadou</span>
                                    <span id="gift-card-row-amount" class="font-medium text-success">-0.00 lei</span>
                                </div>

                                <!-- Cultural Card Surcharge Row (shown if card cultural selected) -->
                                <div id="cultural-card-row" class="flex justify-between hidden p-2 -mx-2 text-sm rounded-lg bg-purple-50">
                                    <span class="flex items-center gap-1 text-purple-700">
                                        <span id="cultural-card-surcharge-label"><?= htmlspecialchars(ct('cultural_surcharge_label')) ?></span>
                                    </span>
                                    <span id="cultural-card-amount" class="font-medium text-purple-700">+0.00 lei</span>
                                </div>
                            </div>

                            <div class="pt-4 mt-4 border-t border-border">
                                <div class="flex items-center justify-between">
                                    <span class="text-lg font-bold text-secondary"><?= htmlspecialchars(ct('total_to_pay')) ?></span>
                                    <span id="summary-total" class="text-2xl font-bold text-primary">0.00 lei</span>
                                </div>
                                <p id="savings-text" class="flex items-center justify-end hidden gap-1 mt-1 text-sm text-right text-success">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span id="savings-amount"><?= htmlspecialchars(ct('savings_amount_prefix')) ?> 0 lei!</span>
                                </p>
                            </div>

                            <!-- Points to Earn -->
                            <div class="flex items-center justify-between p-3 mt-4 bg-surface rounded-xl">
                                <div class="flex items-center gap-2">
                                    <svg class="w-5 h-5 text-accent" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>
                                    <span class="text-sm font-medium text-secondary"><?= htmlspecialchars(ct('will_earn_short')) ?></span>
                                </div>
                                <span id="points-earned" class="font-bold text-accent">0 <?= htmlspecialchars(ct('points_short')) ?></span>
                            </div>

                            <button onclick="CheckoutPage.submit()" id="payBtn" class="flex items-center justify-center w-full gap-2 py-4 mt-6 text-lg font-bold text-white btn-primary rounded-xl bg-primary" disabled aria-label="<?= htmlspecialchars(ct('pay_now')) ?>">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                <span id="pay-btn-text"><?= htmlspecialchars(ct('pay_amount')) ?> 0.00 lei</span>
                            </button>

                            <p class="mt-3 text-xs text-center text-muted">
                                <?= str_replace('{terms}', '<a href="/termeni" target="_blank" rel="noopener" class="underline hover:text-primary">' . htmlspecialchars(ct('terms_link_label')) . '</a>', htmlspecialchars(ct('terms_confirm_short'))) ?>
                            </p>
                        </div>
                    </div>

                    <!-- Security Badges -->
                    <div class="p-4 mt-4 bg-white border rounded-2xl border-border">
                        <div class="flex items-center justify-center gap-6">
                            <div class="flex items-center gap-2 text-xs text-muted">
                                <svg class="w-5 h-5 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                SSL 256-bit
                            </div>
                            <div class="flex items-center gap-2 text-xs text-muted">
                                <svg class="w-5 h-5 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                PCI DSS
                            </div>
                            <div class="flex items-center gap-2 text-xs text-muted">
                                <svg class="w-5 h-5 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                3D Secure
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Login Modal -->
    <div id="login-modal" class="fixed inset-0 z-50 items-center justify-center hidden bg-black/50 backdrop-blur-sm">
        <div class="w-full max-w-md p-8 mx-4 bg-white shadow-2xl rounded-2xl">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-bold text-secondary"><?= htmlspecialchars(ct('login_title')) ?></h3>
                <button type="button" onclick="CheckoutPage.hideLoginModal()" class="p-2 transition-colors rounded-lg hover:bg-surface" aria-label="<?= htmlspecialchars(ct('login_close_aria')) ?>">
                    <svg class="w-5 h-5 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <p class="mb-6 text-sm text-muted"><?= htmlspecialchars(ct('login_intro')) ?></p>

            <form id="checkout-login-form" onsubmit="return CheckoutPage.handleLogin(event)">
                <div class="mb-4">
                    <label class="block mb-2 text-sm font-medium text-secondary"><?= htmlspecialchars(ct('email')) ?></label>
                    <input type="email" id="login-email" class="w-full px-4 py-3 border-2 input-field border-border rounded-xl focus:outline-none" placeholder="email@exemplu.ro" required>
                </div>
                <div class="mb-6">
                    <label class="block mb-2 text-sm font-medium text-secondary"><?= htmlspecialchars(ct('login_password')) ?></label>
                    <input type="password" id="login-password" class="w-full px-4 py-3 border-2 input-field border-border rounded-xl focus:outline-none" placeholder="••••••••" required>
                </div>
                <button type="submit" id="login-submit-btn" class="flex items-center justify-center w-full gap-2 py-3 font-bold text-white btn-primary rounded-xl bg-primary">
                    <span id="login-btn-text"><?= htmlspecialchars(ct('login_submit')) ?></span>
                </button>
            </form>

            <div class="flex items-center justify-between mt-4 text-sm">
                <a href="/parola-uitata" target="_blank" class="text-primary hover:underline"><?= htmlspecialchars(ct('forgot_password')) ?></a>
                <a href="/inregistrare" target="_blank" class="text-primary hover:underline"><?= htmlspecialchars(ct('create_account_link')) ?></a>
            </div>
        </div>
    </div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
$scriptsExtra = '<style>
    .btn-primary:disabled { opacity: 0.5; cursor: not-allowed; transform: none; box-shadow: none; }
    .date-badge { background: linear-gradient(135deg, var(--color-primary, #A51C30) 0%, #8B1728 100%); }
    .discount-badge { background: linear-gradient(135deg, #10B981 0%, #059669 100%); }
    .payment-option { transition: all 0.3s ease; }
    .payment-option:hover { border-color: var(--color-primary, #A51C30); }
    .payment-option.selected { border-color: var(--color-primary, #A51C30); background-color: rgba(165, 28, 48, 0.05); }
    .payment-option.selected .payment-radio { border-color: var(--color-primary, #A51C30); background-color: var(--color-primary, #A51C30); }
    .payment-option.selected .payment-radio::after { content: \'\'; position: absolute; inset: 4px; background: white; border-radius: 50%; }
    .payment-radio { position: relative; width: 20px; height: 20px; border: 2px solid #E2E8F0; border-radius: 50%; transition: all 0.2s ease; flex-shrink: 0; }
    .beneficiary-card { transition: all 0.3s ease; }
    .beneficiary-card:hover { border-color: var(--color-primary, #A51C30); }
    .input-field { transition: all 0.2s ease; }
    .input-field:focus { border-color: var(--color-primary, #A51C30); box-shadow: 0 0 0 3px rgba(165, 28, 48, 0.1); }
    .checkbox-custom { appearance: none; width: 20px; height: 20px; border: 2px solid #E2E8F0; border-radius: 6px; cursor: pointer; transition: all 0.2s ease; flex-shrink: 0; }
    .checkbox-custom:checked { background-color: var(--color-primary, #A51C30); border-color: var(--color-primary, #A51C30); background-image: url("data:image/svg+xml,%3Csvg viewBox=\'0 0 16 16\' fill=\'white\' xmlns=\'http://www.w3.org/2000/svg\'%3E%3Cpath d=\'M12.207 4.793a1 1 0 010 1.414l-5 5a1 1 0 01-1.414 0l-2-2a1 1 0 011.414-1.414L6.5 9.086l4.293-4.293a1 1 0 011.414 0z\'/%3E%3C/svg%3E"); background-size: 100% 100%; }
</style>
<script defer src="' . asset('assets/js/pages/checkout-page.js') . '"></script>';

require_once __DIR__ . '/includes/scripts.php';
?>
