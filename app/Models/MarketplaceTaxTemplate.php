<?php

namespace App\Models;

use App\Models\Event;
use App\Models\Invoice;
use App\Models\MarketplaceAdmin;
use App\Models\MarketplacePayout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MarketplaceTaxTemplate extends Model
{
    protected $table = 'marketplace_tax_templates';

    protected $fillable = [
        'marketplace_client_id',
        'name',
        'slug',
        'description',
        'html_content',
        'page_orientation',
        'html_content_page_2',
        'page_2_orientation',
        'type',
        'trigger',
        'is_default',
        'is_active',
        'by_proxy',
        'general_tax_ids',
    ];

    protected $attributes = [
        'html_content' => '',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'by_proxy' => 'boolean',
        'general_tax_ids' => 'array',
    ];

    /**
     * Template triggers
     */
    public const TRIGGERS = [
        'after_event_published' => 'After Event is Published',
        'after_event_finished' => 'After Event is Finished',
        'after_organizer_registered' => 'After Organizer is Registered',
        'after_payout_completed' => 'After Payout is Completed',
    ];

    /**
     * Page orientations
     */
    public const ORIENTATIONS = [
        'portrait' => 'Portrait (A4 Vertical)',
        'landscape' => 'Landscape (A4 Horizontal)',
    ];

    /**
     * Template types
     */
    public const TYPES = [
        'invoice' => 'Invoice',
        'receipt' => 'Receipt',
        'fiscal_receipt' => 'Fiscal Receipt',
        'proforma' => 'Proforma Invoice',
        'credit_note' => 'Credit Note',
        'cerere_avizare' => 'Cerere avizare',
        'declaratie_impozite' => 'Declaratie impozite',
        'organizer_contract' => 'Organizer Contract',
        'decont' => 'Decont',
        'decont_ontop' => 'Decont On-Top',
        'decont_inclus' => 'Decont Inclus',
        'pv_distrugere' => 'PV Distrugere',
        'other' => 'Other',
    ];

    /**
     * Available template variables organized by section
     */
    public const TEMPLATE_VARIABLES = [
        'Tax Registry' => [
            '{{tax_registry_country}}' => 'Country',
            '{{tax_registry_county}}' => 'County',
            '{{tax_registry_city}}' => 'City',
            '{{tax_registry_commune}}' => 'Comună',
            '{{tax_registry_name}}' => 'Name',
            '{{tax_registry_subname}}' => 'Subname',
            '{{tax_registry_address}}' => 'Address',
            '{{tax_registry_directions}}' => 'Indicații',
            '{{tax_registry_phone}}' => 'Phone',
            '{{tax_registry_email}}' => 'Email',
            '{{tax_registry_email2}}' => 'Email 2',
            '{{tax_registry_website_url}}' => 'Website URL',
            '{{tax_registry_cif}}' => 'CIF / Tax ID',
            '{{tax_registry_iban}}' => 'IBAN',
            '{{tax_registry_siruta_code}}' => 'Cod SIRUTA',
            '{{tax_registry_coat_of_arms}}' => 'Stema (tag img complet)',
            '{{tax_registry_tax_rate}}' => 'Cotă impozit (ex: 2%)',
        ],
        'Marketplace' => [
            '{{marketplace_legal_name}}' => 'Legal Company Name',
            '{{marketplace_vat}}' => 'CUI / VAT Number',
            '{{marketplace_trade_register}}' => 'Trade Register',
            '{{marketplace_address}}' => 'Street Address',
            '{{marketplace_city}}' => 'City',
            '{{marketplace_state}}' => 'State/County',
            '{{marketplace_email}}' => 'Contact Email',
            '{{marketplace_phone}}' => 'Contact Phone',
            '{{marketplace_website}}' => 'Website',
            '{{marketplace_bank_name}}' => 'Bank Name',
            '{{marketplace_iban}}' => 'IBAN',
            '{{marketplace_contract_number}}' => 'Contract Number (incremental)',
            '{{marketplace_signature_image}}' => 'Signature Image',
            '{{marketplace_logo_url}}' => 'Logo (tag img complet, se inserează direct)',
            '{{marketplace_invoice_preparer}}' => 'Persoana care completează factura',
            '{{proxy_signature_image}}' => 'Semnătura împuternicit (tag img complet, din admin curent)',
        ],
        'Organizer' => [
            '{{organizer_name}}' => 'Name',
            '{{organizer_email}}' => 'Email',
            '{{organizer_phone}}' => 'Phone',
            '{{organizer_company_name}}' => 'Company Name',
            '{{organizer_tax_id}}' => 'Tax ID / VAT (CIF pentru PJ, CNP pentru PF)',
            '{{organizer_tax_id_label}}' => 'Etichetă Tax ID ("C.I.F." pentru PJ, "CNP" pentru PF)',
            '{{organizer_registration_number}}' => 'Registration Number (Reg.Com. pentru PJ, Serie & nr buletin pentru PF)',
            '{{organizer_registration_label}}' => 'Etichetă Registration ("Reg. Com. Nr." pentru PJ, "Serie & nr buletin" pentru PF)',
            '{{organizer_address}}' => 'Company Address',
            '{{organizer_city}}' => 'Company City',
            '{{organizer_county}}' => 'Company County/State',
            '{{organizer_vat_status}}' => 'VAT Status (platitor/neplatitor TVA cota %)',
            '{{organizer_work_mode}}' => 'Work Mode (Exclusiv/Neexclusiv)',
            '{{organizer_bank_name}}' => 'Bank Name',
            '{{organizer_iban}}' => 'IBAN',
            '{{organizer_signature_image}}' => 'Semnătura organizator (tag img complet, desenată în cont)',
            '{{organizer_signed_name}}' => 'Nume semnatar organizator',
            '{{organizer_signed_date}}' => 'Data semnării de către organizator',
        ],
        'Organizer Guarantor' => [
            '{{guarantor_first_name}}' => 'Guarantor First Name (Prenume)',
            '{{guarantor_last_name}}' => 'Guarantor Last Name (Nume)',
            '{{guarantor_cnp}}' => 'Guarantor CNP',
            '{{guarantor_id_type}}' => 'ID Type (BI/CI)',
            '{{guarantor_id_series}}' => 'ID Series (Serie)',
            '{{guarantor_id_number}}' => 'ID Number (Numar)',
            '{{guarantor_id_issued_by}}' => 'ID Issued By (Eliberat de)',
            '{{guarantor_id_issued_date}}' => 'ID Issue Date (La data de)',
            '{{guarantor_address}}' => 'Guarantor Address',
            '{{guarantor_city}}' => 'Guarantor City',
        ],
        'Împuternicit (admin sau organizator)' => [
            '{{proxy_full_name}}' => 'Nume și prenume împuternicit',
            '{{proxy_role}}' => 'Calitate (ex: Administrator)',
            '{{proxy_address}}' => 'Adresa împuternicit',
            '{{proxy_country}}' => 'Țara',
            '{{proxy_county}}' => 'Județ',
            '{{proxy_city}}' => 'Oraș',
            '{{proxy_sector}}' => 'Sector (doar București)',
            '{{proxy_id_series}}' => 'Serie CI',
            '{{proxy_id_number}}' => 'Număr CI',
            '{{proxy_cnp}}' => 'CNP',
            '{{proxy_phone}}' => 'Telefon',
        ],
        'Event' => [
            '{{event_name}}' => 'Event Name',
            '{{event_date}}' => 'Event Date',
            '{{event_city}}' => 'Event City (from venue)',
            '{{venue_name}}' => 'Venue Name',
            '{{venue_address}}' => 'Venue Address',
            '{{event_has_monument_tax}}' => 'Eveniment plătitor de Taxa Monument (Da/Nu)',
            '{{event_manifestation_type}}' => 'Tip manifestare (ex: "Manifestare Muzicală", "Manifestare - Altele")',
            '{{ticket_types_table}}' => 'Ticket Types Table (with names, prices, available, sold)',
            '{{ticket_types_series}}' => 'Ticket Types with Series (Name: START - END)',
            '{{ticket_types_rows}}' => 'Ticket Types Table Rows (legacy — name, stock, price, value, series; uses quota_total for every row)',
            '{{ticket_types_total_row}}' => 'Ticket Types Total Row (TOTAL, stock, X, value, X)',
            '{{ticket_types_with_series_rows}}' => 'Phase B: Cerere avizare rânduri din EventTicketTypePromoSeries (qty_allocated respectă usage_limit pe coduri; un rând per (tip × cod) inclusiv coupons + RED + parent)',
            '{{ticket_types_with_series_total_row}}' => 'Phase B: TOTAL <tr> pentru rândurile de mai sus (aceeași structură ca ticket_types_total_row)',
            '{{ticket_types_with_series_total_tickets_qty}}' => 'Phase B: Total qty alocată pentru rândurile non-abonament',
            '{{ticket_types_with_series_total_tickets_value}}' => 'Phase B: Total valoare alocată pentru rândurile non-abonament',
            '{{ticket_types_with_series_total_subscriptions_qty}}' => 'Phase B: Total qty alocată pentru abonamente',
            '{{ticket_types_with_series_total_subscriptions_value}}' => 'Phase B: Total valoare alocată pentru abonamente',
            '{{total_tickets_for_sale}}' => 'Total Tickets For Sale (cumulative — abonamente + bilete)',
            '{{total_value_for_sale}}' => 'Total Value of Tickets For Sale (cumulative)',
            '{{total_subscriptions_for_sale}}' => 'Total Abonamente — only is_subscription tickets (line 1 of form)',
            '{{total_subscriptions_value_for_sale}}' => 'Total Value of Abonamente (line 1 of form)',
            '{{total_non_subscription_tickets_for_sale}}' => 'Total Bilete (non-subscription) — line 2 of form',
            '{{total_non_subscription_value_for_sale}}' => 'Total Value of Bilete (line 2 of form)',
            '{{total_tickets_available}}' => 'Total Tickets Available (Initial)',
            '{{total_tickets_sold}}' => 'Total Tickets Sold',
            '{{total_sales_value}}' => 'Total Sales Value',
            '{{music_stamp_value}}' => 'Valoare cumulată timbre muzicale/culturale (fără monument)',
            '{{music_stamp_percent}}' => 'Sumă procente timbre muzicale/culturale (ex: 5.00)',
            '{{monument_stamp_percent}}' => 'Procent timbru monumente (2.00 dacă venue e monument, altfel gol)',
            '{{monument_stamp_value}}' => 'Valoare timbru monumente (gol dacă venue nu e monument)',
            '{{has_monument_stamp}}' => '1 dacă venue e monument istoric, 0 altfel',
            '{{total_stamps_value}}' => 'Total timbre (muzical + monument)',
            '{{stamps_column_count}}' => 'Câte sub-coloane are secțiunea Timbre (folosit ca colspan)',
            '{{stamps_column_headers_html}}' => 'HTML: <th> per timbru activ, cu nume + procent',
            '{{stamps_column_values_html}}' => 'HTML: <td> per timbru activ, cu valoarea calculată',
            '{{stamps_music_percents_joined}}' => 'Procente timbre culturale/muzicale (fără monument), ex: "5%"',
            '{{stamps_monument_header_suffix}}' => 'Sufix header monument, ex: " + 2% Timbru Monument" sau gol',
            '{{stamps_percents_joined}}' => 'Toate procentele concat., ex: "5%" sau "5% + 2%"',
            '{{stamps_formula_label}}' => 'Formula col 3 numerotare, ex: "3 = 2 x (5% + 2%)"',
            '{{stamps_numbering_html}}' => 'HTML: un <td colspan=N> cu formula combinată pentru row numerotare',
            '{{tax_registry_tax_rate_percent}}' => 'Cota registry cu semnul %, ex: "2%"',
            '{{total_sales_value_gross}}' => 'Valoare vânzări BRUT (cu TVA), înainte de deducere',
            '{{event_organizer_is_vat_payer}}' => '"1" dacă organizatorul e plătitor TVA, "0" altfel',
            '{{event_organizer_vat_rate}}' => 'Cota TVA organizator (default 21.00)',
            '{{event_organizer_vat_rate_percent}}' => 'Cota TVA organizator cu semn %, ex: "21%"',
            '{{vat_amount}}' => 'Valoare TVA dedusă din vânzări (0 dacă nu e plătitor)',
            '{{tax_situation_vat_row_html}}' => 'Rând "TVA BILETE (X%)" pentru tabel page 2 — gol când organizator nu e plătitor TVA',
            '{{tax_situation_net_row_html}}' => 'Rând "VALOARE BILETE VANDUTE FARA TVA" cu valoarea netă — gol când organizator nu e plătitor TVA',
            '{{humanitarian_percent}}' => 'Procent umanitar (default 0.00)',
            '{{humanitarian_amount}}' => 'Sume cedate în scopuri umanitare (default 0)',
            '{{event_manifestation_adjective}}' => 'Adjectiv tip manifestare pentru declarație (muzicala/teatrala/etc.)',
            '{{event_date_full}}' => 'Data eveniment expansă: multi_day listează toate datele; range/recurring păstrează spanul',
            '{{tax_declaration_row_description}}' => 'Descriere rând pentru col 1 (manifestare {tip}: {nume} / data: {data} / la locatia: {venue}, {adresa} / {oras} / calcul conf. Legii ...)',
            '{{taxable_income}}' => 'Încasări supuse impozitului (col 5 = 2 - 3 - 4)',
            '{{tax_due}}' => 'Impozit datorat (col 7 = col 5 × cotă registry)',
            '{{tax_paid}}' => 'Impozit plătit (default 0)',
            '{{tax_difference_to_receive}}' => 'Diferență de primit (col 9 = max(0, plătit - datorat))',
            '{{tax_difference_to_pay}}' => 'Diferență de plătit (col 10 = max(0, datorat - plătit))',
            '{{tax_situation_table_rows}}' => 'Rânduri tabel "Situația biletelor" (Page 2 — un rând per tip × preț, inclusiv variante reduse)',
            '{{tax_situation_total_tickets}}' => 'Total bilete vândute pentru tabel Situația',
            '{{tax_situation_total_value}}' => 'Total valoare pentru tabel Situația',
            '{{total_sales_currency}}' => 'Sales Currency',
            '{{unsold_tickets_rows}}' => 'PV Distrugere: rânduri bilete nevândute (exclude abonamente)',
            '{{total_unsold_tickets}}' => 'PV Distrugere: total bilete nevândute (exclude abonamente)',
            '{{total_unsold_value}}' => 'PV Distrugere: valoare totală bilete nevândute (exclude abonamente)',
            '{{unsold_subscriptions_rows}}' => 'PV Distrugere: rânduri abonamente nevândute',
            '{{total_unsold_subscriptions}}' => 'PV Distrugere: total abonamente nevândute',
            '{{total_unsold_subscriptions_value}}' => 'PV Distrugere: valoare totală abonamente nevândute',
        ],
        'Order' => [
            '{{order_number}}' => 'Order Number',
            '{{order_date}}' => 'Order Date',
            '{{order_total}}' => 'Order Total',
            '{{order_currency}}' => 'Currency',
            '{{customer_name}}' => 'Customer Name',
            '{{customer_email}}' => 'Customer Email',
        ],
        'Contract' => [
            '{{contract_number_series}}' => 'Contract Number & Series',
            '{{contract_date}}' => 'Contract Date',
        ],
        'Invoice' => [
            '{{invoice_number}}' => 'Invoice Number',
            '{{invoice_issue_date}}' => 'Issue Date (DD.MM.YYYY)',
            '{{invoice_due_date}}' => 'Due Date (DD.MM.YYYY)',
            '{{invoice_period}}' => 'Invoice Period (e.g., Ianuarie 2026)',
            '{{invoice_currency}}' => 'Currency (RON, EUR, etc.)',
            '{{invoice_subtotal}}' => 'Subtotal (without VAT)',
            '{{invoice_vat_rate}}' => 'VAT Rate (%)',
            '{{invoice_vat_amount}}' => 'VAT Amount',
            '{{invoice_total}}' => 'Total Amount (with VAT)',
            '{{invoice_status}}' => 'Status (Achitată/Neachitată)',
            '{{invoice_items_rows}}' => 'Invoice Items Table Rows (HTML <tr> elements)',
            '{{invoice_commission_rate}}' => 'Commission Rate (%)',
            '{{invoice_order_count}}' => 'Number of Orders',
            '{{invoice_total_sales}}' => 'Total Sales Amount',
            '{{issuer_name}}' => 'Issuer Company Name',
            '{{issuer_cui}}' => 'Issuer CUI/CIF',
            '{{issuer_reg_com}}' => 'Issuer Trade Register',
            '{{issuer_address}}' => 'Issuer Address',
            '{{issuer_bank_name}}' => 'Issuer Bank Name',
            '{{issuer_iban}}' => 'Issuer IBAN',
            '{{issuer_email}}' => 'Issuer Email',
            '{{issuer_phone}}' => 'Issuer Phone',
            '{{issuer_website}}' => 'Issuer Website',
            '{{issuer_vat_payer}}' => 'Issuer VAT Payer Status',
            '{{client_name}}' => 'Client Company Name',
            '{{client_cui}}' => 'Client CUI/CIF',
            '{{client_reg_com}}' => 'Client Trade Register',
            '{{client_address}}' => 'Client Address',
        ],
        'Payout' => [
            '{{payout_number}}' => 'Payout Reference Number (serie decont dacă există, altfel referința PAY-...)',
            '{{decont_series}}' => 'Serie decont (DECAMB1, DECAMB2... — gol pentru deconturi vechi)',
            '{{payout_date}}' => 'Payout Completion Date',
            '{{payout_amount}}' => 'Net Payout Amount (de plată)',
            '{{payout_currency}}' => 'Payout Currency',
            '{{payout_gross_amount}}' => 'Gross Amount (sumă brută)',
            '{{payout_commission_amount}}' => 'Commission Amount',
            '{{payout_commission_percent}}' => 'Commission Percentage (ex: 6%)',
            '{{payout_vat_rate}}' => 'Cota TVA (ex: 19% sau 0%)',
            '{{payout_vat_amount}}' => 'Valoare TVA calculată',
            '{{payout_amount_without_vat}}' => 'Total fără TVA (bază impozabilă)',
            '{{payout_total_with_vat}}' => 'Total de plată cu TVA',
            '{{payout_fees_amount}}' => 'Fees Amount (taxe)',
            '{{payout_adjustments_amount}}' => 'Adjustments Amount (ajustări)',
            '{{payout_adjustments_note}}' => 'Adjustments Note',
            '{{payout_mentions}}' => 'Mențiuni decont (text adăugat de operator; gol dacă nu există)',
            '{{payout_period_start}}' => 'Period Start Date',
            '{{payout_period_end}}' => 'Period End Date',
            '{{payout_payment_reference}}' => 'Payment/Transfer Reference',
            '{{payout_payment_method}}' => 'Payment Method',
            '{{payout_bank_name}}' => 'Payout Bank Name',
            '{{payout_iban}}' => 'Payout IBAN',
            '{{payout_account_holder}}' => 'Payout Account Holder',
            '{{payout_sequence_number}}' => 'Nr. ordine decont per eveniment (1, 2, 3...)',
            '{{payout_advance_amount}}' => 'Sumă decontată în avans (lei)',
            '{{payout_advance_date}}' => 'Data avansurilor compensate pe decont',
            '{{payout_advance_reference}}' => 'Referințele avansurilor compensate (AV-...)',
            '{{payout_advance_details}}' => 'Avansuri compensate: referință / dată: sumă (câte unul pe rând)',
        ],
        'Payout - Bilete' => [
            '{{tickets_breakdown_label}}' => 'Detaliu bilete vândute (ex: 50lei*2+60lei*16)',
            '{{total_tickets_sold}}' => 'Total bilete vândute',
            '{{total_tickets_refunded}}' => 'Total bilete returnate',
            '{{total_refunded_amount}}' => 'Valoarea totală bilete returnate (lei)',
            '{{total_refunded_commission}}' => 'Comision returnat pentru biletele rambursate (lei)',
            '{{refunded_tickets_breakdown_label}}' => 'Detaliu bilete returnate (ex: 120lei*1)',
            '{{total_discount_amount}}' => 'Total discounturi aplicate (lei)',
            '{{promo_codes_used}}' => 'Coduri promo folosite (ex: " — coduri: SUMMER25 (x3), VIP10")',
            '{{sales_breakdown_rows}}' => 'Bloc HTML cu rândurile 1a/1b (+ 1c/1d, etc.) grupate per regulă de comision',
            '{{refund_breakdown_rows}}' => 'Bloc HTML cu rândurile 2a/2b (+ 2c/2d, etc.) grupate per regulă de comision',
        ],
        'Payout - Bilete Pretipărite' => [
            '{{payout_preprinted_ticket_fee}}' => 'Taxă per bilet pretipărit (lei/buc)',
            '{{total_preprinted_tickets}}' => 'Nr. bilete pretipărite',
            '{{payout_preprinted_amount}}' => 'Valoare bilete pretipărite (lei)',
            '{{payout_preprinted_shipping_date}}' => 'Data expediție curier',
            '{{payout_shipping_amount}}' => 'Taxă curierat (lei)',
        ],
        'Înregistrare la primărie' => [
            '{{document_registration_number}}' => 'Nr. înregistrare primit de document (linie punctată până se completează)',
            '{{document_registration_date}}' => 'Data înregistrării documentului (linie punctată până se completează)',
        ],
        'Date/Time' => [
            '{{current_day}}' => 'Current Day (01-31)',
            '{{current_month}}' => 'Current Month (01-12)',
            '{{current_month_name}}' => 'Current Month Name',
            '{{current_year}}' => 'Current Year',
            '{{current_date}}' => 'Current Date (DD.MM.YYYY)',
            '{{current_datetime}}' => 'Current Date & Time',
        ],
    ];

    /**
     * Whether an HTML chunk has any visible content. Empty string, null, and
     * stub markup like '<p></p>' or '<p>&nbsp;</p>' (left behind by the
     * RichEditor when the user clears a textarea) all return false. Used to
     * gate page 2 inclusion so an empty page doesn't generate a phantom
     * trailing PDF page after a forced page-break.
     */
    public static function hasMeaningfulContent(?string $html): bool
    {
        if ($html === null) {
            return false;
        }
        return trim(strip_tags(str_replace('&nbsp;', ' ', $html))) !== '';
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($template) {
            if (empty($template->slug)) {
                $baseSlug = Str::slug($template->name);
                $slug = $baseSlug;
                $counter = 1;

                while (static::where('marketplace_client_id', $template->marketplace_client_id)
                    ->where('slug', $slug)
                    ->exists()) {
                    $slug = $baseSlug . '-' . $counter++;
                }

                $template->slug = $slug;
            }
        });

        // Ensure only one default per type
        static::saving(function ($template) {
            if ($template->is_default) {
                static::where('marketplace_client_id', $template->marketplace_client_id)
                    ->where('type', $template->type)
                    ->where('id', '!=', $template->id ?? 0)
                    ->update(['is_default' => false]);
            }
        });
    }

    // =========================================
    // Relationships
    // =========================================

    public function marketplaceClient(): BelongsTo
    {
        return $this->belongsTo(MarketplaceClient::class);
    }

    // =========================================
    // Scopes
    // =========================================

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    public function scopeForMarketplace($query, $marketplaceClientId)
    {
        return $query->where('marketplace_client_id', $marketplaceClientId);
    }

    // =========================================
    // Template Processing
    // =========================================

    /**
     * Process template with given variables
     */
    public function processTemplate(array $variables): string
    {
        $content = $this->html_content;

        foreach ($variables as $key => $value) {
            // Skip array values - they can't be used in string replacement
            if (is_array($value)) {
                continue;
            }

            // Handle both {{variable}} and {{ variable }} formats
            $content = preg_replace(
                '/\{\{\s*' . preg_quote($key, '/') . '\s*\}\}/',
                (string) ($value ?? ''),
                $content
            );
        }

        return $content;
    }

    /**
     * Get all variables for a specific context
     */
    public static function getVariablesForContext(
        ?MarketplaceTaxRegistry $taxRegistry = null,
        ?MarketplaceClient $marketplace = null,
        ?MarketplaceOrganizer $organizer = null,
        MarketplaceEvent|Event|null $event = null,
        ?Order $order = null,
        bool $incrementContractNumber = false,
        ?MarketplacePayout $payout = null,
        ?MarketplaceAdmin $generatedBy = null,
        ?self $template = null
    ): array {
        $variables = [];

        // Tax Registry variables
        if ($taxRegistry) {
            $variables = array_merge($variables, $taxRegistry->toTemplateVariables());
        }

        // Marketplace variables
        if ($marketplace) {
            $variables['marketplace_legal_name'] = $marketplace->company_name ?? $marketplace->name ?? '';
            $variables['marketplace_vat'] = $marketplace->cui ?? $marketplace->vat_number ?? '';
            $variables['marketplace_trade_register'] = $marketplace->reg_com ?? $marketplace->trade_register ?? '';
            $variables['marketplace_address'] = $marketplace->address ?? '';
            $variables['marketplace_city'] = $marketplace->city ?? '';
            $variables['marketplace_state'] = $marketplace->state ?? '';
            $variables['marketplace_email'] = $marketplace->contact_email ?? '';
            $variables['marketplace_phone'] = $marketplace->contact_phone ?? '';
            $variables['marketplace_website'] = $marketplace->website ?? $marketplace->domain ?? '';
            $variables['marketplace_bank_name'] = $marketplace->bank_name ?? '';
            $variables['marketplace_iban'] = $marketplace->bank_account ?? '';
            $variables['marketplace_contract_number'] = $incrementContractNumber
                ? $marketplace->getNextContractNumber()
                : $marketplace->getCurrentContractNumber();

            // Invoice preparer (Settings → Personalization → Emitere facturi Oblio).
            // Set HERE (unconditional) so event-scoped documents (PV distrugere,
            // Impozit spectacole, Cerere vizare) get it too. There is a
            // duplicate assignment inside the if($payout) block below at line
            // ~2347 that keeps decont docs working the same as before — that
            // one is harmless because it re-sets the same value. Kept for
            // rollback safety; can be removed later.
            $variables['marketplace_invoice_preparer'] = $marketplace->settings['invoice_preparer'] ?? $marketplace->contact_name ?? '';

            // Signature image
            if ($marketplace->signature_image && \Illuminate\Support\Facades\Storage::disk('public')->exists($marketplace->signature_image)) {
                $content = \Illuminate\Support\Facades\Storage::disk('public')->get($marketplace->signature_image);
                $mime = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($marketplace->signature_image) ?: 'image/png';
                // Convert WebP to PNG for DomPDF compatibility
                if (str_contains($mime, 'webp') && function_exists('imagecreatefromwebp')) {
                    $img = @imagecreatefromwebp(\Illuminate\Support\Facades\Storage::disk('public')->path($marketplace->signature_image));
                    if ($img) {
                        ob_start();
                        imagepng($img);
                        $content = ob_get_clean();
                        imagedestroy($img);
                        $mime = 'image/png';
                    }
                }
                $b64 = 'data:' . $mime . ';base64,' . base64_encode($content);
                $variables['marketplace_signature_image'] = '<img src="' . $b64 . '" alt="Semnătura" style="max-height:100px;max-width:250px;display:block;" />';
            } else {
                $variables['marketplace_signature_image'] = '';
            }

            // Proxy signature image (from currently authenticated admin)
            $variables['proxy_signature_image'] = '';
            $admin = \Illuminate\Support\Facades\Auth::guard('marketplace_admin')->user();
            if ($admin && $admin->proxy_signature_image
                && \Illuminate\Support\Facades\Storage::disk('public')->exists($admin->proxy_signature_image)) {
                $sigContent = \Illuminate\Support\Facades\Storage::disk('public')->get($admin->proxy_signature_image);
                $sigMime = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($admin->proxy_signature_image) ?: 'image/png';
                $sigB64 = 'data:' . $sigMime . ';base64,' . base64_encode($sigContent);
                $variables['proxy_signature_image'] = '<img src="' . $sigB64 . '" alt="Semnătura împuternicit" style="max-height:100px;max-width:250px;display:block;" />';
            }
        }

        // Organizer variables
        if ($organizer) {
            $variables['organizer_name'] = $organizer->name ?? '';
            $variables['organizer_email'] = $organizer->email ?? '';

            // Organizer's drawn e-signature (SES) — same base64 <img> pattern as
            // the marketplace signature above so DomPDF embeds it. Empty until the
            // organizer signs; the same image fills both signing spots via the
            // {{organizer_signature_image}} placeholder.
            $variables['organizer_signature_image'] = '';
            if ($organizer->signature_image
                && \Illuminate\Support\Facades\Storage::disk('public')->exists($organizer->signature_image)) {
                $orgSig = \Illuminate\Support\Facades\Storage::disk('public')->get($organizer->signature_image);
                $orgSigMime = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($organizer->signature_image) ?: 'image/png';
                if (str_contains($orgSigMime, 'webp') && function_exists('imagecreatefromwebp')) {
                    $img = @imagecreatefromwebp(\Illuminate\Support\Facades\Storage::disk('public')->path($organizer->signature_image));
                    if ($img) {
                        ob_start();
                        imagepng($img);
                        $orgSig = ob_get_clean();
                        imagedestroy($img);
                        $orgSigMime = 'image/png';
                    }
                }
                $orgSigB64 = 'data:' . $orgSigMime . ';base64,' . base64_encode($orgSig);
                $variables['organizer_signature_image'] = '<img src="' . $orgSigB64 . '" alt="Semnătura organizator" style="max-height:100px;max-width:250px;display:block;" />';
            }
            // Persoana Fizica (individual) vs Persoana Juridica (legal entity)
            // branch. When person_type === 'pf', all identity fields resolve
            // from individual_* columns instead of company_* — organizer 600
            // (Imre Emeric) is the canonical PF test row.
            $isPF = ($organizer->person_type ?? null) === 'pf';

            $variables['organizer_signed_name'] = $organizer->contract_signed_at
                ? ($isPF
                    ? ($organizer->individual_full_name ?: $organizer->name ?: '')
                    : ($organizer->company_name ?: $organizer->name ?: ''))
                : '';
            $variables['organizer_signed_date'] = $organizer->contract_signed_at
                ? \Illuminate\Support\Carbon::parse($organizer->contract_signed_at)->format('d.m.Y')
                : '';

            if ($isPF) {
                $variables['organizer_company_name'] = $organizer->individual_full_name ?? '';
                $variables['organizer_tax_id'] = $organizer->individual_cnp ?? '';
                $variables['organizer_registration_number'] = $organizer->individual_id_series_number ?? '';
                $variables['organizer_address'] = $organizer->individual_address ?? '';
                $variables['organizer_city'] = $organizer->individual_city ?? '';
                $variables['organizer_county'] = $organizer->individual_county ?? '';
            } else {
                $variables['organizer_company_name'] = $organizer->company_name ?? '';
                $variables['organizer_tax_id'] = $organizer->tax_id ?? $organizer->company_tax_id ?? '';
                $variables['organizer_registration_number'] = $organizer->registration_number ?? $organizer->company_registration ?? '';
                $variables['organizer_address'] = $organizer->company_address ?? $organizer->address ?? '';
                $variables['organizer_city'] = $organizer->company_city ?? $organizer->city ?? '';
                $variables['organizer_county'] = $organizer->company_county ?? $organizer->state ?? '';
            }

            // Labels that differ between PJ and PF — use these in templates
            // instead of hardcoding "C.I.F." / "Reg. Com. Nr." so the same
            // template renders correctly for both. Template edits are needed
            // in the DB rows once (see marketplace_tax_templates) to switch
            // to {{organizer_tax_id_label}} / {{organizer_registration_label}}.
            $variables['organizer_tax_id_label'] = $isPF ? 'CNP' : 'C.I.F.';
            $variables['organizer_registration_label'] = $isPF ? 'Serie & nr buletin' : 'Reg. Com. Nr.';

            // VAT status. The organizer UI "VAT Payer" toggle writes
            // vat_payer / primary_vat_payer — NOT tax_settings.is_vat_payer — so
            // reading tax_settings alone printed "Neplătitor de TVA" for
            // organizers that ARE VAT payers (organizer 449). Use the same
            // robust any-flag check as event_organizer_is_vat_payer below
            // (primary defaults to false, so `!== null` alone would pick the
            // wrong value); keep tax_settings.is_vat_payer as a last fallback.
            // Persoana Fizica is never a VAT payer under RO law → forced false
            // regardless of any flag that may have been toggled by mistake.
            $taxSettings = $organizer->tax_settings ?? [];
            $isVatPayer = $isPF ? false : (
                (bool) ($organizer->primary_vat_payer ?? false)
                || (bool) ($organizer->secondary_vat_payer ?? false)
                || (bool) ($organizer->vat_payer ?? false)
                || (bool) ($taxSettings['is_vat_payer'] ?? false)
            );
            $vatRate = $organizer->primary_vat_rate
                ?? ($taxSettings['vat_rate'] ?? ($marketplace?->settings['tax']['vat_rate'] ?? 21));
            $variables['organizer_vat_status'] = $isVatPayer
                ? "plătitor TVA bilete (cota {$vatRate}%)"
                : "Neplătitor de TVA";

            // Work mode (exclusiv/neexclusiv)
            $workMode = $organizer->work_mode ?? '';
            $variables['organizer_work_mode'] = match ($workMode) {
                'exclusive' => 'Exclusiv',
                'non_exclusive', 'nonexclusive' => 'Neexclusiv',
                default => $workMode,
            };

            // Bank details — pulled from the primary row of
            // marketplace_organizer_bank_accounts (the source of truth
            // shown on /marketplace/organizers/{id}?tab=financiar and
            // snapshot-persisted on new payouts as payout_method.iban).
            // The legacy `organizer.bank_name` / `organizer.iban` columns
            // stay for backwards compat but stopped being kept in sync
            // once the bank_accounts table shipped — organizer 384 still
            // had "RO17…" on organizer.iban while their actual banking
            // config was "RO02…" from bank_accounts row 354, and every
            // decont PDF read the stale legacy value. Prefer the primary
            // bank account when present; fall back to the legacy columns
            // for organizers who never migrated (mostly imported records).
            $primaryBankAccount = \DB::table('marketplace_organizer_bank_accounts')
                ->where('marketplace_organizer_id', $organizer->id)
                ->orderByDesc('is_primary')
                ->orderByDesc('id')
                ->first();
            $variables['organizer_bank_name'] = $primaryBankAccount->bank_name ?? $organizer->bank_name ?? '';
            $variables['organizer_iban'] = $primaryBankAccount->iban ?? $organizer->iban ?? '';

            // Per-issuing-company override: a settlement (decont) tagged with the
            // organizer's SECONDARY society must carry that company's legal
            // identity + its own bank account — not the primary's. Primary-tagged
            // or untagged (legacy) payouts keep the defaults above, which already
            // source the primary bank account from the bank_accounts table (the
            // getIssuerData('primary') legacy iban would reintroduce the stale-IBAN
            // bug the primary block above guards against, so we do NOT touch it).
            if ($payout && ($payout->issuing_company ?? null) === 'secondary' && $organizer->has_secondary_issuer) {
                $issuerData = $organizer->getIssuerData('secondary');
                $variables['organizer_company_name'] = $issuerData['name'] ?: $variables['organizer_company_name'];
                $variables['organizer_tax_id'] = $issuerData['tax_id'] ?: $variables['organizer_tax_id'];
                $variables['organizer_registration_number'] = $issuerData['registration'] ?: $variables['organizer_registration_number'];
                $variables['organizer_address'] = $issuerData['address'] ?: $variables['organizer_address'];
                $variables['organizer_city'] = $issuerData['city'] ?: $variables['organizer_city'];
                $variables['organizer_county'] = $issuerData['county'] ?: $variables['organizer_county'];

                $secBank = \DB::table('marketplace_organizer_bank_accounts')
                    ->where('marketplace_organizer_id', $organizer->id)
                    ->where('issuing_company', 'secondary')
                    ->orderByDesc('is_primary')
                    ->orderByDesc('id')
                    ->first();
                $variables['organizer_bank_name'] = $secBank->bank_name ?? $issuerData['bank_name'] ?? $variables['organizer_bank_name'];
                $variables['organizer_iban'] = $secBank->iban ?? $issuerData['iban'] ?? $variables['organizer_iban'];
            }

            // Guarantor variables
            $variables['guarantor_first_name'] = $organizer->guarantor_first_name ?? '';
            $variables['guarantor_last_name'] = $organizer->guarantor_last_name ?? '';
            $variables['guarantor_cnp'] = $organizer->guarantor_cnp ?? '';
            $variables['guarantor_id_type'] = $organizer->guarantor_id_type ?? 'CI';
            $variables['guarantor_id_series'] = $organizer->guarantor_id_series ?? '';
            $variables['guarantor_id_number'] = $organizer->guarantor_id_number ?? '';
            $variables['guarantor_id_issued_by'] = $organizer->guarantor_id_issued_by ?? '';
            $variables['guarantor_id_issued_date'] = $organizer->guarantor_id_issued_date
                ? (is_string($organizer->guarantor_id_issued_date)
                    ? $organizer->guarantor_id_issued_date
                    : $organizer->guarantor_id_issued_date->format('d.m.Y'))
                : '';
            $variables['guarantor_address'] = $organizer->guarantor_address ?? '';
            $variables['guarantor_city'] = $organizer->guarantor_city ?? '';

            // Organizer phone
            $variables['organizer_phone'] = $organizer->phone ?? $organizer->contact_phone ?? '';
        }

        // Proxy (împuternicit) variables — prefer organizer's assigned proxy admin
        $proxyAdmin = null;
        if ($organizer && $organizer->proxy_admin_id) {
            $proxyAdmin = MarketplaceAdmin::find($organizer->proxy_admin_id);
        }
        // Fallback: explicit generatedBy or current authenticated admin
        if (!$proxyAdmin) {
            $proxyAdmin = $generatedBy ?? \Illuminate\Support\Facades\Auth::guard('marketplace_admin')->user();
        }

        if ($proxyAdmin instanceof MarketplaceAdmin && $proxyAdmin->proxy_full_name) {
            // Use marketplace admin proxy data
            $variables['proxy_full_name'] = $proxyAdmin->proxy_full_name ?? '';
            $variables['proxy_role'] = $proxyAdmin->proxy_role ?? '';
            $variables['proxy_address'] = $proxyAdmin->proxy_address ?? '';
            $variables['proxy_country'] = $proxyAdmin->proxy_country ?? '';
            $variables['proxy_county'] = $proxyAdmin->proxy_county ?? '';
            $variables['proxy_city'] = $proxyAdmin->proxy_city ?? '';
            $variables['proxy_sector'] = $proxyAdmin->proxy_sector ?? '';
            $variables['proxy_id_series'] = $proxyAdmin->proxy_id_series ?? '';
            $variables['proxy_id_number'] = $proxyAdmin->proxy_id_number ?? '';
            $variables['proxy_cnp'] = $proxyAdmin->proxy_cnp ?? '';
            $variables['proxy_phone'] = $proxyAdmin->proxy_phone ?? '';
        } elseif ($organizer) {
            // Fallback to organizer guarantor data
            $variables['proxy_full_name'] = trim(($organizer->guarantor_first_name ?? '') . ' ' . ($organizer->guarantor_last_name ?? ''));
            $variables['proxy_role'] = '';
            $variables['proxy_address'] = $organizer->guarantor_address ?? '';
            $variables['proxy_country'] = '';
            $variables['proxy_county'] = '';
            $variables['proxy_city'] = $organizer->guarantor_city ?? '';
            $variables['proxy_sector'] = '';
            $variables['proxy_id_series'] = $organizer->guarantor_id_series ?? '';
            $variables['proxy_id_number'] = $organizer->guarantor_id_number ?? '';
            $variables['proxy_cnp'] = $organizer->guarantor_cnp ?? '';
            $variables['proxy_phone'] = $organizer->phone ?? $organizer->contact_phone ?? '';
        } else {
            // Empty defaults
            $variables['proxy_full_name'] = '';
            $variables['proxy_role'] = '';
            $variables['proxy_address'] = '';
            $variables['proxy_country'] = '';
            $variables['proxy_county'] = '';
            $variables['proxy_city'] = '';
            $variables['proxy_sector'] = '';
            $variables['proxy_id_series'] = '';
            $variables['proxy_id_number'] = '';
            $variables['proxy_cnp'] = '';
            $variables['proxy_phone'] = '';
        }

        // Event variables
        if ($event) {
            // Handle translatable title
            $title = $event->title ?? $event->name ?? '';
            if (is_array($title)) {
                $title = $title['ro'] ?? $title['en'] ?? reset($title) ?: '';
            }
            $variables['event_name'] = $title;

            // Event date — handles all four duration modes. For multi-day
            // festivals (range / multi_day) the operator explicitly asked
            // for a "start - end" period instead of a single date, so the
            // decont header shows the actual span of the event rather than
            // a misleading single anchor.
            $eventDateStr = '';
            $mode = $event->duration_mode ?? null;
            if ($mode === 'range' && $event->range_start_date) {
                $start = $event->range_start_date->format('d.m.Y');
                $end = $event->range_end_date?->format('d.m.Y');
                $eventDateStr = $end && $end !== $start ? "{$start} - {$end}" : $start;
            } elseif ($mode === 'multi_day' && ! empty($event->multi_slots)) {
                $dates = collect($event->multi_slots)
                    ->pluck('date')
                    ->filter()
                    ->sort()
                    ->values();
                if ($dates->isNotEmpty()) {
                    $start = \Carbon\Carbon::parse($dates->first())->format('d.m.Y');
                    $end = \Carbon\Carbon::parse($dates->last())->format('d.m.Y');
                    $eventDateStr = $end !== $start ? "{$start} - {$end}" : $start;
                }
            } elseif ($mode === 'recurring' && $event->recurring_start_date) {
                $start = \Carbon\Carbon::parse($event->recurring_start_date)->format('d.m.Y');
                $end = $event->recurring_end_date
                    ? \Carbon\Carbon::parse($event->recurring_end_date)->format('d.m.Y')
                    : null;
                $eventDateStr = $end && $end !== $start ? "{$start} - {$end}" : $start;
            }
            if ($eventDateStr === '') {
                // Fallback to single_day or legacy: prefer start_date, then event_date.
                $eventDateStr = $event->start_date
                    ? $event->start_date->format('d.m.Y')
                    : ($event->event_date ? $event->event_date->format('d.m.Y') : '');
            }
            $variables['event_date'] = $eventDateStr;

            // Event city (from venue)
            $variables['event_city'] = $event->venue?->city ?? $event->venue_city ?? '';

            // Venue info - handle translatable names
            if ($event->venue) {
                $venueName = $event->venue->name ?? '';
                if (is_array($venueName)) {
                    $venueName = $venueName['ro'] ?? $venueName['en'] ?? reset($venueName) ?: '';
                }
                $variables['venue_name'] = $venueName;
                $variables['venue_address'] = $event->venue->address ?? '';
            } else {
                $variables['venue_name'] = $event->suggested_venue_name ?? $event->venue_name ?? '';
                $variables['venue_address'] = $event->venue_address ?? '';
            }

            // Historical monument tax flag — sourced from the venue first,
            // with an event-level override (event->has_historical_monument_tax)
            // taking precedence when explicitly set. Returns "Da" / "Nu" so it
            // can be dropped straight into the form text.
            $eventOverride = $event->has_historical_monument_tax ?? null;
            if ($eventOverride !== null) {
                $hasMonumentTax = (bool) $eventOverride;
            } else {
                $hasMonumentTax = (bool) ($event->venue?->has_historical_monument_tax ?? false);
            }
            $variables['event_has_monument_tax'] = $hasMonumentTax ? 'Da' : 'Nu';

            // Manifestation type — "Manifestare {label}" with the Romanian
            // label of the event's `manifestation_type` enum. The "altele"
            // value gets a dash separator: "Manifestare - Altele". Falls back
            // to empty string when the event has no value set.
            $manifestationLabels = [
                'muzicala' => 'Muzicală',
                'artistica' => 'Artistică',
                'teatrala' => 'Teatrală',
                'standup' => 'Stand-up',
                'sportiva' => 'Sportivă',
                'altele' => 'Altele',
            ];
            $manifestationKey = $event->manifestation_type ?? null;
            if ($manifestationKey && isset($manifestationLabels[$manifestationKey])) {
                $variables['event_manifestation_type'] = $manifestationKey === 'altele'
                    ? 'Manifestare - Altele'
                    : 'Manifestare ' . $manifestationLabels[$manifestationKey];
            } else {
                $variables['event_manifestation_type'] = '';
            }

            // Lowercase adjective form used by the declaratie_impozite row
            // description ("manifestare {adjective}: ..."). Nulls / altele
            // collapse to "" so the row reads "manifestare: ..." without a
            // dangling adjective.
            $manifestationAdjectives = [
                'muzicala' => 'muzicala',
                'artistica' => 'artistica',
                'teatrala' => 'teatrala',
                'standup' => 'stand-up',
                'sportiva' => 'sportiva',
            ];
            $variables['event_manifestation_adjective'] = $manifestationAdjectives[$manifestationKey] ?? '';

            // Event date — expanded form for the declaratie_impozite row
            // description. Range / recurring keep the "start - end" span as
            // in {{event_date}}, but multi_day EXPANDS to a comma-separated
            // list of every slot date (operator request 2026-08-17: on
            // multi-day festivals every date must appear in the row so the
            // registry sees exactly which shows the declaration covers).
            $eventDateFullStr = $eventDateStr;
            if ($mode === 'multi_day' && !empty($event->multi_slots)) {
                $allDates = collect($event->multi_slots)
                    ->pluck('date')
                    ->filter()
                    ->sort()
                    ->map(fn ($d) => \Carbon\Carbon::parse($d)->format('d.m.Y'))
                    ->unique()
                    ->values()
                    ->all();
                if (!empty($allDates)) {
                    $eventDateFullStr = implode(', ', $allDates);
                }
            }
            $variables['event_date_full'] = $eventDateFullStr;

            // Row description for the declaratie_impozite main table (col 1).
            // Layout:
            //   <strong>manifestare {adjective}: {name}</strong> / data: {date}
            //     / la locatia: {venue}, {address} / {city}
            //   <br>calcul conf. Legii nr. 227/2015 …
            //
            // - "manifestare X: name" is bolded (operator emphasis on the show
            //   header so the fiscal registry can scan the row).
            // - The legal footer goes on a new line via <br> so it sits
            //   visually under the fact block instead of running on.
            // - Empty fragments collapse cleanly (no orphan separators) so the
            //   string stays legible for events without a venue city or with
            //   manifestation_type = altele.
            $rowVenueName = $variables['venue_name'] ?? '';
            $rowVenueAddress = $variables['venue_address'] ?? '';
            $rowVenueCity = $variables['event_city'] ?? '';
            $rowAdjective = $variables['event_manifestation_adjective'] ?? '';
            $rowDescPrefix = $rowAdjective !== ''
                ? "manifestare {$rowAdjective}: "
                : 'manifestare: ';
            $rowNameBold = '<strong>' . rtrim($rowDescPrefix . ($variables['event_name'] ?? '')) . '</strong>';

            $rowFactParts = [$rowNameBold];
            if ($eventDateFullStr !== '') {
                $rowFactParts[] = 'data: ' . $eventDateFullStr;
            }
            $venueSegments = array_filter([$rowVenueName, $rowVenueAddress], fn ($s) => trim((string) $s) !== '');
            if (!empty($venueSegments)) {
                $venueLine = 'la locatia: ' . implode(', ', $venueSegments);
                if (trim((string) $rowVenueCity) !== '') {
                    $venueLine .= ' / ' . $rowVenueCity;
                }
                $rowFactParts[] = $venueLine;
            }
            $legalFooter = 'calcul conf. Legii nr. 227/2015 privind Codul fiscal, CAPITOLUL VII. Impozitul pe spectacole, ART. 481, alineat (2) pct. a';
            $variables['tax_declaration_row_description'] = implode(' / ', $rowFactParts)
                . '<br><span style="font-size:6.5pt;">' . $legalFooter . '</span>';

            // Calculate totals
            $totalAvailable = 0;
            $totalSold = 0;
            $totalSalesValue = 0;
            $totalForSale = 0;
            $totalValueForSale = 0;
            // Split totals — line 1 of the tax form ("S-au înregistrat … abonamente")
            // and line 2 ("S-au înregistrat … bilete") need separate counts.
            // Determined by ticket_types.is_subscription on the parent row;
            // RED + promo variants inherit the parent's classification.
            $totalSubscriptionsForSale = 0;
            $totalSubscriptionsValueForSale = 0;
            $totalNonSubscriptionTicketsForSale = 0;
            $totalNonSubscriptionValueForSale = 0;
            $currency = 'RON';

            // Build ticket types table with available column
            $ticketTypesHtml = '<table style="width:100%; border-collapse: collapse;">';
            $ticketTypesHtml .= '<thead><tr>';
            $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:left;">Ticket Type</th>';
            $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:right;">Price</th>';
            $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:right;">Available</th>';
            $ticketTypesHtml .= '<th style="border:1px solid #ddd; padding:8px; text-align:right;">Sold</th>';
            $ticketTypesHtml .= '</tr></thead><tbody>';

            // Arrays for new variables
            $ticketSeriesList = [];
            $ticketRowsHtml = '';

            // PV Distrugere: unsold tickets rows (NON-subscription)
            $unsoldRowsHtml = '';
            $totalUnsold = 0;
            $totalUnsoldValue = 0;

            // PV Distrugere: unsold subscriptions rows
            $unsoldSubscriptionsRowsHtml = '';
            $totalUnsoldSubscriptions = 0;
            $totalUnsoldSubscriptionsValue = 0;

            // Cerere vizare, impozit și PV distrugere: tipurile de bilete apar
            // în ordinea din admin (tab Bilete, sort_order). Deconturile și
            // restul documentelor rămân pe ordinea veche.
            $useAdminTicketOrder = $event && $template
                && in_array($template->type, ['cerere_avizare', 'declaratie_impozite', 'pv_distrugere'], true);
            $ttRank = [];
            if ($useAdminTicketOrder) {
                $event->setRelation('ticketTypes', $event->ticketTypes
                    ->sortBy([fn ($a, $b) => [(int) $a->sort_order, (int) $a->id] <=> [(int) $b->sort_order, (int) $b->id]])
                    ->values());
                foreach ($event->ticketTypes as $i => $tt) {
                    $ttRank[(int) $tt->id] = $i;
                }
            }
            $ttRankOf = fn ($ttId) => $ttRank[(int) $ttId] ?? PHP_INT_MAX;

            // PV distrugere: seriile derivate (cod promo / cupon / lot) își
            // numără singure vânzările. Ce s-a vândut pe ele nu mai stă pe
            // seria părinte, altfel aceleași bilete apar vândute de două ori.
            // Sync o singură dată aici, refolosit și de Phase B mai jos.
            $pvAllocations = collect();
            $pvCodeSoldByTt = [];
            if ($event) {
                try {
                    app(\App\Services\Marketplace\SeriesAllocator::class)->syncForEvent($event);
                    $pvAllocations = app(\App\Services\Marketplace\SeriesAllocator::class)
                        ->getForEvent($event);
                } catch (\Throwable $e) {
                    $pvAllocations = collect();
                }
                foreach ($pvAllocations as $pvAlloc) {
                    if (($pvAlloc->discount_code ?? '') === '' || $pvAlloc->is_intrinsic_red) {
                        continue;
                    }
                    $pvTtId = (int) $pvAlloc->ticket_type_id;
                    $pvCodeSoldByTt[$pvTtId] = ($pvCodeSoldByTt[$pvTtId] ?? 0) + (int) $pvAlloc->qty_sold;
                }
            }

            if ($event->ticketTypes) {
                // Helper: build the underline-blue series cell text. Reuses the
                // parent's series prefix and numeric range, but injects an
                // optional discount label between the prefix and the numbers
                // (RED for intrinsic discount, the promo code itself for
                // promo-driven rows). Falls back to plain label or "-" when
                // the parent has no parseable series range.
                $buildSeriesDisplay = function (string $seriesStart, string $seriesEnd, string $labelSuffix): string {
                    if ($seriesStart && $seriesEnd
                        && preg_match('/^(.*?)(\d+)$/', $seriesStart, $sm)
                        && preg_match('/^(.*?)(\d+)$/', $seriesEnd, $em)
                        && trim($sm[1]) === trim($em[1])) {
                        $prefix = trim($sm[1]);
                        $effective = $labelSuffix === ''
                            ? $prefix
                            : ($prefix !== '' ? $prefix . '-' . $labelSuffix : $labelSuffix);
                        return ($effective !== '' ? $effective . '&nbsp;&nbsp;' : '')
                            . $sm[2] . ' &gt; ' . $em[2];
                    }
                    if ($labelSuffix !== '') {
                        return $labelSuffix;
                    }
                    if ($seriesStart || $seriesEnd) {
                        return $seriesStart . ' &gt; ' . $seriesEnd;
                    }
                    return '-';
                };

                // Helper: emit one tax-table row + advance the running totals.
                // The grand total ($totalForSale / $totalValueForSale) keeps
                // cumulative behavior. The split totals (subscription vs not)
                // feed the form's two-line breakdown ("abonamente" vs "bilete").
                $appendTicketRow = function (string $rowName, int $rowStock, float $rowPrice, string $seriesText, bool $isSubscription = false)
                    use (
                        &$ticketRowsHtml,
                        &$totalForSale,
                        &$totalValueForSale,
                        &$totalSubscriptionsForSale,
                        &$totalSubscriptionsValueForSale,
                        &$totalNonSubscriptionTicketsForSale,
                        &$totalNonSubscriptionValueForSale,
                    ) {
                    $ticketRowsHtml .= '<tr>';
                    $ticketRowsHtml .= '<td class="left-align">' . $rowName . '</td>';
                    $ticketRowsHtml .= '<td>' . $rowStock . '</td>';
                    $ticketRowsHtml .= '<td>' . number_format($rowPrice, 2) . '</td>';
                    $ticketRowsHtml .= '<td>' . number_format($rowStock * $rowPrice, 2) . '</td>';
                    $ticketRowsHtml .= '<td><span class="underline-blue">' . $seriesText . '</span></td>';
                    $ticketRowsHtml .= '</tr>';
                    $rowValue = $rowStock * $rowPrice;
                    $totalForSale += $rowStock;
                    $totalValueForSale += $rowValue;
                    if ($isSubscription) {
                        $totalSubscriptionsForSale += $rowStock;
                        $totalSubscriptionsValueForSale += $rowValue;
                    } else {
                        $totalNonSubscriptionTicketsForSale += $rowStock;
                        $totalNonSubscriptionValueForSale += $rowValue;
                    }
                };

                foreach ($event->ticketTypes as $ticketType) {
                    // Skip non-declarable ticket types for document generation
                    if (isset($ticketType->is_declarable) && $ticketType->is_declarable === false) {
                        continue;
                    }
                    // Test POS nu se declara niciodata (randurile vechi, create
                    // doar cu numele, nu au is_declarable = false).
                    if ($ticketType->isTestPos()) {
                        continue;
                    }
                    // Skip invitations — no series, no price, not part of fiscal
                    // declaration. Detected the same way as the EventResource
                    // breakdown: by exact name "Invitatie" or meta flag.
                    $meta = is_array($ticketType->meta ?? null) ? $ticketType->meta : [];
                    $isInvitation = ($ticketType->name === 'Invitatie') || ($meta['is_invitation'] ?? false);
                    if ($isInvitation) {
                        continue;
                    }
                    $isSubscription = (bool) ($ticketType->is_subscription ?? false);
                    $available = (int) ($ticketType->quota_total ?? $ticketType->capacity ?? 0);
                    $sold = (int) ($ticketType->quota_sold ?? 0);
                    $price = static::fiscalUnitPrice($ticketType);
                    $currency = $ticketType->currency ?? 'RON';
                    $seriesStart = $ticketType->series_start ?? '';
                    $seriesEnd = $ticketType->series_end ?? '';
                    $ticketName = htmlspecialchars($ticketType->name ?? '');

                    $totalAvailable += $available;
                    $totalSold += $sold;
                    $totalSalesValue += ($sold * $price);

                    // Original table
                    $ticketTypesHtml .= '<tr>';
                    $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px;">' . $ticketName . '</td>';
                    $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px; text-align:right;">' . number_format($price, 2) . ' ' . $currency . '</td>';
                    $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px; text-align:right;">' . $available . '</td>';
                    $ticketTypesHtml .= '<td style="border:1px solid #ddd; padding:8px; text-align:right;">' . $sold . '</td>';
                    $ticketTypesHtml .= '</tr>';

                    // Series format: "VIP: ABC001 - ABC100"
                    if ($seriesStart || $seriesEnd) {
                        $ticketSeriesList[] = $ticketName . ': ' . $seriesStart . ' - ' . $seriesEnd;
                    }

                    // Row 1 — normal (full) price.
                    $appendTicketRow(
                        $ticketName,
                        $available,
                        $price,
                        $buildSeriesDisplay($seriesStart, $seriesEnd, ''),
                        $isSubscription
                    );

                    // Row 2 — intrinsic earlybird discount on the ticket type
                    // (column `discount_percent`). Same physical stock as the
                    // parent — the row declares max value at that price point.
                    $discountPercent = (float) ($ticketType->discount_percent ?? 0);
                    if ($discountPercent > 0) {
                        $reducedPrice = max(0.0, $price - ($price * $discountPercent / 100));
                        $appendTicketRow(
                            $ticketName . ' - RED',
                            $available,
                            $reducedPrice,
                            $buildSeriesDisplay($seriesStart, $seriesEnd, 'RED'),
                            $isSubscription
                        );
                    }

                    // Row 3+ — promo codes that apply to this ticket type.
                    // A code is relevant if EITHER:
                    //   - ticket_type_id matches this exact ticket type
                    //     (per-tt scoped code, applies only here), OR
                    //   - marketplace_event_id matches the current event AND
                    //     ticket_type_id is NULL (event-scoped code, applies
                    //     to every ticket type of the event — generates one
                    //     row per ticket type).
                    // Active codes only (status='active', within start/end
                    // window). Chronological order on created_at.
                    $promoCodes = \App\Models\MarketplaceOrganizerPromoCode::where('status', 'active')
                        ->where(function ($q) {
                            $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                        })
                        ->where(function ($q) {
                            $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
                        })
                        ->where(function ($q) use ($ticketType, $event) {
                            $q->where('ticket_type_id', $ticketType->id)
                              ->orWhere(function ($q2) use ($event) {
                                  $q2->where('marketplace_event_id', $event->id)
                                     ->whereNull('ticket_type_id');
                              });
                        })
                        ->orderBy('created_at')
                        ->get();

                    foreach ($promoCodes as $promo) {
                        $codeValue = (float) $promo->value;
                        $reducedPrice = match ($promo->type) {
                            'percentage' => $price - ($price * $codeValue / 100),
                            'fixed' => $price - $codeValue,
                            default => null,
                        };
                        if ($reducedPrice === null) {
                            continue;
                        }
                        $reducedPrice = max(0.0, $reducedPrice);
                        $codeText = htmlspecialchars(strtoupper($promo->code));

                        $appendTicketRow(
                            $ticketName . ' - ' . $codeText,
                            $available,
                            $reducedPrice,
                            $buildSeriesDisplay($seriesStart, $seriesEnd, $codeText),
                            $isSubscription
                        );
                    }

                    // PV Distrugere: calculate unsold tickets with series range.
                    // Seria părinte = doar ce s-a vândut fără cod; vânzările cu
                    // cod sunt scăzute pe rândurile lor derivate (Phase B).
                    $parentSold = max(0, $sold - (int) ($pvCodeSoldByTt[(int) $ticketType->id] ?? 0));
                    $unsold = max(0, $available - $parentSold);
                    if ($unsold > 0) {
                        $unsoldValue = $unsold * $price;
                        $unsoldSeriesDisplay = '-';

                        if ($seriesStart && $seriesEnd && preg_match('/^(.+-)(\d+)$/', $seriesEnd, $mEnd)) {
                            $seriesPrefix = $mEnd[1];
                            $unsoldStartNum = $parentSold + 1;
                            $padLen = strlen($mEnd[2]);
                            $unsoldSeriesStart = $seriesPrefix . str_pad($unsoldStartNum, $padLen, '0', STR_PAD_LEFT);
                            $unsoldSeriesDisplay = $unsoldSeriesStart . ' — ' . $seriesEnd;
                        }

                        $rowHtml = '<tr>';
                        $rowHtml .= '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . $unsoldSeriesDisplay . '</td>';
                        $rowHtml .= '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . $unsold . '</td>';
                        $rowHtml .= '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . number_format($price, 2) . '</td>';
                        $rowHtml .= '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . number_format($unsoldValue, 2) . '</td>';
                        $rowHtml .= '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . $ticketName . '</td>';
                        $rowHtml .= '</tr>';

                        if ($isSubscription) {
                            $totalUnsoldSubscriptions += $unsold;
                            $totalUnsoldSubscriptionsValue += $unsoldValue;
                            $unsoldSubscriptionsRowsHtml .= $rowHtml;
                        } else {
                            $totalUnsold += $unsold;
                            $totalUnsoldValue += $unsoldValue;
                            $unsoldRowsHtml .= $rowHtml;
                        }
                    }
                }
            }

            // Phase B: also emit promo / coupon / RED tier unsold rows
            // for PV distrugere. These mirror what was declared in cerere
            // avizare (one row per allocation), so the destruction document
            // accounts for every series the organizer declared upfront —
            // even if those tickets are fabricated (no physical paper).
            if ($event) {
                // $pvAllocations was synced before the ticket types loop.

                // Same discount-source lookup the cerere-avizare generator
                // already does — we need the reduced unit price per tier
                // to compute the unsold value. Build the lookup once.
                $pvOrgPromosByCode = collect();
                $pvCouponsByCode = collect();
                if ($event->marketplace_client_id) {
                    try {
                        $pvOrgPromosByCode = \App\Models\MarketplaceOrganizerPromoCode::query()
                            ->where('marketplace_client_id', $event->marketplace_client_id)
                            ->get(['id', 'code', 'type', 'value'])
                            ->keyBy(fn ($p) => strtoupper((string) $p->code));
                    } catch (\Throwable $e) {}
                    try {
                        $pvCouponsByCode = \App\Models\Coupon\CouponCode::query()
                            ->where('marketplace_client_id', $event->marketplace_client_id)
                            ->get(['id', 'code', 'discount_type', 'discount_value'])
                            ->keyBy(fn ($c) => strtoupper((string) $c->code));
                    } catch (\Throwable $e) {}
                }
                $pvBatchesByKey = static::couponBatchesByKey($event);

                foreach ($pvAllocations as $pvAlloc) {
                    // Skip the parent (full-price) row — already emitted by the
                    // main ticketTypes loop above using quota_total/quota_sold.
                    if (($pvAlloc->discount_code ?? '') === '' && !$pvAlloc->is_intrinsic_red) {
                        continue;
                    }
                    $pvQtyAllocated = (int) $pvAlloc->qty_allocated;
                    $pvQtySold = (int) $pvAlloc->qty_sold;
                    $pvUnsold = max(0, $pvQtyAllocated - $pvQtySold);
                    if ($pvUnsold <= 0) continue;

                    $pvTt = $pvAlloc->ticketType;
                    if (!$pvTt) continue;
                    if ($pvTt->isTestPos()) continue;
                    $pvTtMeta = is_array($pvTt->meta ?? null) ? $pvTt->meta : [];
                    $pvIsInvitation = ($pvTt->name === 'Invitatie') || ((bool) ($pvTtMeta['is_invitation'] ?? false));
                    if ($pvIsInvitation) continue;

                    // Reduced unit price lookup. Reused from cerere avizare.
                    $pvBasePrice = static::fiscalUnitPrice($pvTt);
                    $pvUnitPrice = $pvBasePrice;
                    $pvCodeLabel = '';

                    if ($pvAlloc->is_intrinsic_red) {
                        $pvPercent = (float) ($pvTt->discount_percent ?? 0);
                        if ($pvPercent > 0) {
                            $pvUnitPrice = max(0.0, $pvBasePrice - ($pvBasePrice * $pvPercent / 100));
                        }
                        $pvCodeLabel = 'RED';
                    } elseif ($pvAlloc->discount_source === 'organizer_promo') {
                        $pvK = strtoupper((string) ($pvAlloc->discount_code ?? ''));
                        $pvP = $pvOrgPromosByCode->get($pvK);
                        if ($pvP) {
                            $pvUnitPrice = match($pvP->type) {
                                'percentage' => max(0.0, $pvBasePrice - ($pvBasePrice * (float) $pvP->value / 100)),
                                'fixed'      => max(0.0, $pvBasePrice - (float) $pvP->value),
                                default      => $pvBasePrice,
                            };
                        }
                        $pvCodeLabel = (string) $pvAlloc->discount_code;
                    } elseif ($pvAlloc->discount_source === 'coupon') {
                        $pvK = strtoupper((string) ($pvAlloc->discount_code ?? ''));
                        $pvC = $pvCouponsByCode->get($pvK);
                        if ($pvC) {
                            $pvUnitPrice = match($pvC->discount_type) {
                                'percentage' => max(0.0, $pvBasePrice - ($pvBasePrice * (float) $pvC->discount_value / 100)),
                                'fixed'      => max(0.0, $pvBasePrice - (float) $pvC->discount_value),
                                default      => $pvBasePrice,
                            };
                        }
                        $pvCodeLabel = (string) $pvAlloc->discount_code;
                    } elseif ($pvAlloc->discount_source === 'coupon_batch') {
                        $pvUnitPrice = static::couponBatchUnitPrice($pvBatchesByKey->get((string) $pvAlloc->discount_code), $pvBasePrice);
                        $pvCodeLabel = (string) $pvAlloc->discount_code;
                    }

                    $pvUnsoldValue = $pvUnsold * $pvUnitPrice;

                    // Series range for the unsold slice = (qty_sold + 1) .. qty_allocated.
                    $pvPadLen = 3;
                    if ($pvTt->series_start && preg_match('/^.*?(\d+)$/', (string) $pvTt->series_start, $pvSm)) {
                        $pvPadLen = strlen($pvSm[1]);
                    }
                    $pvStartUnsold = $pvQtySold + 1;
                    $pvEndUnsold = $pvQtyAllocated;
                    $pvSeriesDisplay = ((string) $pvAlloc->series_prefix)
                        . str_pad((string) $pvStartUnsold, $pvPadLen, '0', STR_PAD_LEFT)
                        . ' &mdash; ' . ((string) $pvAlloc->series_prefix)
                        . str_pad((string) $pvEndUnsold, $pvPadLen, '0', STR_PAD_LEFT);

                    $pvTicketName = htmlspecialchars(
                        (string) ($pvTt->name ?? '') . ($pvCodeLabel !== '' ? ' - ' . $pvCodeLabel : '')
                    );

                    $pvIsSubscription = (bool) ($pvTt->is_subscription ?? false);

                    $pvRowHtml = '<tr>'
                        . '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . $pvSeriesDisplay . '</td>'
                        . '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . $pvUnsold . '</td>'
                        . '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . number_format($pvUnitPrice, 2) . '</td>'
                        . '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . number_format($pvUnsoldValue, 2) . '</td>'
                        . '<td style="border:1.5px solid #111; padding:3px 5px; font-size:9px; text-align:center; vertical-align:middle;">' . $pvTicketName . '</td>'
                        . '</tr>';

                    if ($pvIsSubscription) {
                        $totalUnsoldSubscriptions += $pvUnsold;
                        $totalUnsoldSubscriptionsValue += $pvUnsoldValue;
                        $unsoldSubscriptionsRowsHtml .= $pvRowHtml;
                    } else {
                        $totalUnsold += $pvUnsold;
                        $totalUnsoldValue += $pvUnsoldValue;
                        $unsoldRowsHtml .= $pvRowHtml;
                    }
                }
            }

            $ticketTypesHtml .= '</tbody></table>';

            // Total row
            $totalRowHtml = '<tr class="total-row">';
            $totalRowHtml .= '<td><span class="bold">TOTAL</span></td>';
            $totalRowHtml .= '<td>' . $totalForSale . '</td>';
            $totalRowHtml .= '<td>X</td>';
            $totalRowHtml .= '<td>' . number_format($totalValueForSale, 2) . '</td>';
            $totalRowHtml .= '<td>X</td>';
            $totalRowHtml .= '</tr>';

            $variables['ticket_types_table'] = $ticketTypesHtml;
            $variables['ticket_types_series'] = implode("\n", $ticketSeriesList);
            $variables['ticket_types_rows'] = $ticketRowsHtml;
            $variables['ticket_types_total_row'] = $totalRowHtml;
            $variables['total_tickets_for_sale'] = $totalForSale;
            $variables['total_value_for_sale'] = number_format($totalValueForSale, 2);
            // Split totals — for the form's two-line breakdown:
            //  line 1: '… abonamente' uses the subscription pair
            //  line 2: '… bilete'     uses the non-subscription pair
            $variables['total_subscriptions_for_sale'] = $totalSubscriptionsForSale;
            $variables['total_subscriptions_value_for_sale'] = number_format($totalSubscriptionsValueForSale, 2);
            $variables['total_non_subscription_tickets_for_sale'] = $totalNonSubscriptionTicketsForSale;
            $variables['total_non_subscription_value_for_sale'] = number_format($totalNonSubscriptionValueForSale, 2);
            $variables['total_tickets_available'] = $totalAvailable;
            $variables['total_tickets_sold'] = $totalSold;
            // Subtract discounts applied across the event's paid orders so
            // total_sales_value reflects what was actually collected, not the
            // catalog (price * qty_sold) gross. Cascades into music_stamp_value
            // and taxable_income below. Lifetime sum — matches the existing
            // quota_sold-based totalSalesValue scope (no period filter).
            if ($event) {
                $eventDiscountSum = (float) \App\Models\Order::query()
                    ->where(fn ($q) => $q->where('event_id', $event->id)
                                          ->orWhere('marketplace_event_id', $event->id))
                    ->whereIn('status', ['paid', 'confirmed', 'completed'])
                    ->where('source', '!=', 'external_import')
                    ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q))
                    ->sum('discount_amount');
                if ($eventDiscountSum > 0) {
                    $totalSalesValue = max(0.0, $totalSalesValue - $eventDiscountSum);
                }
            }
            $variables['total_sales_value'] = number_format($totalSalesValue, 2);
            $variables['total_sales_currency'] = $currency;

            // ⚠️ SCOPED FIX for declaratie_impozite ONLY.
            //
            // ticket_types.quota_sold is a denormalized counter that drifts
            // in production for a bunch of reasons (POS test orders, cancels
            // that didn't decrement, legacy imports, race conditions).
            // Fiscal declarations MUST use the real ticket count so the
            // organizer isn't declaring phantom revenue.
            //
            // We recompute $totalSalesValue from the `tickets` table
            // (status IN valid/used/checked_in) × current price, subtract
            // the same discount sum, and override the total_sales_value
            // variable. All downstream declaratie_impozite variables
            // (music_stamp_value, taxable_income, tax_due) inherit the
            // corrected number automatically.
            //
            // Other templates (cerere_avizare, PV distrugere, decont-uri)
            // keep the quota_sold-based calculation to avoid changing
            // their output as a side-effect.
            // VAT deduction default state — used by every event so the
            // dependent variables (vat_amount, gross vs net) exist even for
            // non-declaratie_impozite templates.
            $isVatPayer = false;
            $vatRate = 0.0;
            $vatAmount = 0.0;
            $grossSalesValue = (float) $totalSalesValue;

            if ($template && $template->type === 'declaratie_impozite' && $event) {
                // Încasările reale = suma prețurilor efectiv plătite pe bilet
                // (aceeași sursă ca tabelul de pe pagina 2). Vechiul calcul
                // „nr. bilete × preț de catalog − discount comenzi” declara 120
                // pentru biletele vândute redus după ce expire-sales ștergea
                // sale_price_cents (ev. 4628: 15.900 în loc de 14.175).
                // Prețul efectiv include deja codurile de reducere, deci nu se
                // mai scade discount_amount.
                try {
                    $impozitSplitRows = app(\App\Services\Marketplace\SalesBreakdownService::class)
                        ->buildPayoutSplitTable($event, null, null, excludePos: false);
                } catch (\Throwable $e) {
                    report($e);
                    $impozitSplitRows = [];
                }
                $realSalesValue = 0.0;
                foreach ($impozitSplitRows as $splitRow) {
                    $rowPrice = (float) ($splitRow['price'] ?? 0);
                    if ($rowPrice > 0) {
                        $realSalesValue += $rowPrice * (int) ($splitRow['qty'] ?? 0);
                    }
                }
                $realSalesValue = round($realSalesValue, 2);
                $totalSalesValue = $realSalesValue;
                $grossSalesValue = $realSalesValue;

                // VAT deduction — when the organizer is a VAT payer, the
                // fiscal declaration works with the NET sales (excluding
                // VAT). Divide gross by (1 + rate/100), keep the delta as
                // the VAT amount for page-2 disclosure.
                //
                // Uses the primary company's VAT settings by default —
                // handles the vast majority of events. Sf. Ana-style events
                // with a per-payout issuing_company can carry primary vs
                // secondary rates; support for those is a follow-up.
                $org = $event->marketplaceOrganizer;
                if ($org) {
                    // Fix (2026-08-17): organizatorii cu o singură companie
                    // au vat_payer=true în UI-ul Date Legale dar
                    // primary_vat_payer=false (default) — nu multi-company.
                    // Vechiul check `primary_vat_payer !== null` picka false
                    // explicit și bloca fallback-ul, așa că declarația
                    // rămânea pe brut. Acum: ORICARE flag adevărat → plătitor.
                    $isVatPayer = (bool) ($org->primary_vat_payer ?? false)
                        || (bool) ($org->secondary_vat_payer ?? false)
                        || (bool) ($org->vat_payer ?? false);
                    if ($isVatPayer) {
                        $vatRate = $org->primary_vat_rate !== null
                            ? (float) $org->primary_vat_rate
                            : ($org->secondary_vat_rate !== null
                                ? (float) $org->secondary_vat_rate
                                : (isset($org->tax_settings['vat_rate']) ? (float) $org->tax_settings['vat_rate'] : 21.0));
                    }
                } elseif ($event->tenant_id && ! $event->marketplace_client_id) {
                    // Eveniment de tenant: organizatorul e tenantul însuși. Plătitor de TVA după
                    // tenants.vat_payer, cu cota din settings.fiscal.vat_rate (implicit 21%).
                    $tenant = $event->tenant;
                    $isVatPayer = (bool) ($tenant?->vat_payer ?? false);
                    if ($isVatPayer) {
                        $tenantSettings = is_array($tenant->settings) ? $tenant->settings : [];
                        $vatRate = isset($tenantSettings['fiscal']['vat_rate']) && (float) $tenantSettings['fiscal']['vat_rate'] > 0
                            ? (float) $tenantSettings['fiscal']['vat_rate']
                            : 21.0;
                    }
                }
                if ($isVatPayer && $vatRate > 0) {
                    $netSalesValue = $realSalesValue / (1 + $vatRate / 100);
                    $vatAmount = round($realSalesValue - $netSalesValue, 2);
                    $totalSalesValue = round($netSalesValue, 2);
                }

                $variables['total_sales_value'] = number_format($totalSalesValue, 2);
            }

            // VAT-related variables surfaced for the declaratie_impozite
            // template — Page 1 col 2 shows the NET (excl VAT) value; Page
            // 2 gets a dedicated "TVA BILETE (X%)" row to declare the VAT
            // portion of gross sales separately.
            $variables['total_sales_value_gross'] = number_format($grossSalesValue, 2);
            $variables['event_organizer_is_vat_payer'] = $isVatPayer ? '1' : '0';
            $variables['event_organizer_vat_rate'] = number_format($vatRate, 2);
            $variables['event_organizer_vat_rate_percent'] = $isVatPayer && $vatRate > 0
                ? rtrim(rtrim(number_format($vatRate, 2), '0'), '.') . '%'
                : '';
            $variables['vat_amount'] = number_format($vatAmount, 2);

            // === Calcule pentru decont impozit pe spectacole ===
            // Per-stamp breakdown (Q6 variant B). Each active general_tax
            // that applies to this event's types becomes its own sub-column
            // in the "Încasările reprezentând contravaloarea timbrelor"
            // parent column. Monument stamp (venue.has_historical_monument_tax
            // = true) is appended as one more sub-column, but only when the
            // venue actually carries the flag.
            $stampsBreakdown = []; // ordered list of ['name','percent','value','is_percent']
            $musicStampValue = 0.0;
            $musicStampPercentSum = 0.0;
            $generalTaxIds = $template?->general_tax_ids ?? [];

            if (!empty($generalTaxIds) && $event) {
                $eventTypeIds = $event->relationLoaded('eventTypes')
                    ? $event->eventTypes->pluck('id')->toArray()
                    : $event->eventTypes()->pluck('event_types.id')->toArray();

                $applicableTaxes = \App\Models\Tax\GeneralTax::whereIn('id', $generalTaxIds)
                    ->where('is_active', true)
                    ->with('eventTypes:id')
                    ->orderByDesc('priority')
                    ->get();

                // „Tip manifestare” al evenimentului (Teatrală, Muzicală…) decide
                // timbrele, nu taxonomia publică (Tipuri eveniment). Se aplică doar
                // când evenimentul are tipul setat și există timbre etichetate cu
                // tipuri de manifestare; altfel rămâne potrivirea pe Tipuri eveniment.
                $eventManifestation = (string) ($event->manifestation_type ?? '');
                $byManifestation = $eventManifestation !== ''
                    && $applicableTaxes->contains(fn ($t) => !empty($t->manifestation_types));

                foreach ($applicableTaxes as $tax) {
                    $taxEventTypeIds = $tax->eventTypes->pluck('id')->toArray();
                    $taxManifestations = (array) ($tax->manifestation_types ?? []);
                    if ($byManifestation) {
                        // etichetat → după tipul de manifestare; neetichetat → doar
                        // dacă e global (fără Tipuri eveniment), ca să nu se dubleze
                        $applies = !empty($taxManifestations)
                            ? in_array($eventManifestation, $taxManifestations, true)
                            : empty($taxEventTypeIds);
                    } else {
                        $applies = empty($taxEventTypeIds) || !empty(array_intersect($taxEventTypeIds, $eventTypeIds));
                    }
                    if (!$applies) continue;

                    // Bug fix (2026-08-17): GeneralTax::value_type is stored
                    // as 'percent' / 'fixed' (see GeneralTax::isPercent()).
                    // The old check for 'percentage' always fell through to
                    // the else branch and added the raw value (e.g. 5.00
                    // instead of 5% × totalSales).
                    if ($tax->isPercent()) {
                        $taxValue = round($totalSalesValue * (float) $tax->value / 100, 2);
                        $taxPercent = (float) $tax->value;
                        $musicStampPercentSum += $taxPercent;
                    } else {
                        $taxValue = (float) $tax->value;
                        $taxPercent = 0.0;
                    }
                    $musicStampValue += $taxValue;

                    // Tax name may be scalar or translatable array — unwrap.
                    $taxName = $tax->name;
                    if (is_array($taxName)) {
                        $taxName = $taxName['ro'] ?? $taxName['en'] ?? reset($taxName) ?: 'Timbru';
                    }

                    $stampsBreakdown[] = [
                        'name' => (string) $taxName,
                        'percent' => $taxPercent,
                        'value' => $taxValue,
                        'is_percent' => $tax->isPercent(),
                    ];
                }
            }

            // Monument stamp — 2% of totalSalesValue when venue is a historical
            // monument. Kept SEPARATE from $musicStampValue so the template
            // can render it as its own column (Q5 variant A + Q6 variant B).
            $monumentStampPercent = 2.0;
            $monumentStampValue = 0.0;
            $hasMonumentStamp = (bool) ($event->venue?->has_historical_monument_tax ?? false);
            if ($hasMonumentStamp) {
                $monumentStampValue = round($totalSalesValue * $monumentStampPercent / 100, 2);
                $stampsBreakdown[] = [
                    'name' => 'Timbru monumente',
                    'percent' => $monumentStampPercent,
                    'value' => $monumentStampValue,
                    'is_percent' => true,
                ];
            }

            // Sum across ALL stamps (music + monument) used by the fiscal
            // computation below. Kept for taxable_income = sales − stamps − hum.
            $totalStampsValue = round($musicStampValue + $monumentStampValue, 2);

            // Col 4 — Sume cedate in scopuri umanitare. Q4 confirmed 2026-08-17
            // to stay at 0 for now; the marketplace-level configuration will
            // land later. The variables exist so templates can already
            // reference them without a follow-up template edit.
            $humanitarianPercent = 0.0;
            $humanitarianAmount = 0.0;

            // Încasări supuse impozitului = total vânzări − Σ timbre − umanitare
            $taxableIncome = round($totalSalesValue - $totalStampsValue - $humanitarianAmount, 2);

            // Impozit datorat = cota tax registry * încasări supuse impozitului (col 7 = col 5 × col 6)
            $taxRate = $taxRegistry?->tax_rate !== null ? (float) $taxRegistry->tax_rate : 0;
            $taxDue = round($taxableIncome * $taxRate / 100, 2);

            // Col 8 — Impozit plătit. No payment-tracking system yet, default 0.
            // Col 9 — Diferență de primit (= max(0, plătit - datorat)) shows
            //   what the registry owes back when payments exceed the due amount.
            // Col 10 — Diferență de plătit (= max(0, datorat - plătit)) shows
            //   the outstanding amount the organizer still owes.
            $taxPaid = 0.0;
            $taxDifferenceToReceive = max(0.0, round($taxPaid - $taxDue, 2));
            $taxDifferenceToPay = max(0.0, round($taxDue - $taxPaid, 2));

            // Legacy single-stamp variables (retained for backward compat with
            // older templates that still reference {{music_stamp_value}}).
            // music_stamp_value now excludes monument — see monument_stamp_*.
            $variables['music_stamp_value'] = number_format($musicStampValue, 2);
            $variables['music_stamp_percent'] = number_format($musicStampPercentSum, 2);

            // Monument stamp column (empty strings when venue is not a monument
            // so the template can safely render `{{monument_stamp_value}}` in
            // an always-present column without showing "0.00" for non-monument
            // venues — pair with {{has_monument_stamp}} for conditional layout).
            $variables['monument_stamp_percent'] = $hasMonumentStamp ? number_format($monumentStampPercent, 2) : '';
            $variables['monument_stamp_value'] = $hasMonumentStamp ? number_format($monumentStampValue, 2) : '';
            $variables['has_monument_stamp'] = $hasMonumentStamp ? '1' : '0';

            // Humanitarian (Q4 — placeholder at 0 for now).
            $variables['humanitarian_percent'] = number_format($humanitarianPercent, 2);
            $variables['humanitarian_amount'] = number_format($humanitarianAmount, 2);

            // Total across all stamps (music + monument).
            $variables['total_stamps_value'] = number_format($totalStampsValue, 2);

            $variables['taxable_income'] = number_format($taxableIncome, 2);
            $variables['tax_due'] = number_format($taxDue, 2);
            $variables['tax_paid'] = number_format($taxPaid, 2);
            $variables['tax_difference_to_receive'] = number_format($taxDifferenceToReceive, 2);
            $variables['tax_difference_to_pay'] = number_format($taxDifferenceToPay, 2);

            // HTML fragments the template can paste directly to render
            // one <th>/<td> per active stamp (Q6 variant B). The parent column
            // "Încasările reprezentând contravaloarea timbrelor" wraps them
            // with {{stamps_column_count}} used for the colspan attribute.
            $stampsColumnCount = count($stampsBreakdown);
            $variables['stamps_column_count'] = (string) max(1, $stampsColumnCount);

            $headersHtml = '';
            $valuesHtml = '';
            $musicPercentLabels = []; // only general_taxes (Q6 header: "5% (cinema…)")
            $allPercentLabels = [];   // music + monument (formula: "5% + 2%")
            $thStyle = 'border:1.5px solid #111; text-align:center; vertical-align:middle; padding:3px; font-size:6.5pt; line-height:1.15; font-weight:bold;';
            $tdStyle = 'border:1.5px solid #111; text-align:right; padding:5px 4px; font-size:7pt;';
            foreach ($stampsBreakdown as $idx => $s) {
                $isMonument = ($s['name'] ?? '') === 'Timbru monumente';
                $labelPct = $s['is_percent']
                    ? rtrim(rtrim(number_format($s['percent'], 2), '0'), '.') . '%'
                    : number_format($s['value'], 2) . ' lei fix';
                $headersHtml .= '<th style="' . $thStyle . '">' . e($s['name']) . '<br>' . $labelPct . '</th>';
                $valuesHtml .= '<td style="' . $tdStyle . '">' . number_format($s['value'], 2) . '</td>';
                if ($s['is_percent']) {
                    $allPercentLabels[] = $labelPct;
                    if (!$isMonument) {
                        $musicPercentLabels[] = $labelPct;
                    }
                }
            }
            // When no stamps apply at all, emit one empty placeholder cell so
            // colspan="1" stays visually consistent with the parent header.
            if ($stampsColumnCount === 0) {
                $headersHtml = '<th style="' . $thStyle . '">—</th>';
                $valuesHtml = '<td style="' . $tdStyle . '">0.00</td>';
            }
            $variables['stamps_column_headers_html'] = $headersHtml;
            $variables['stamps_column_values_html'] = $valuesHtml;

            // Music-only percents (general_taxes, without monument) — for
            // the parent Timbre header prefix ("Timbre: 5% (cinema…)").
            $variables['stamps_music_percents_joined'] = !empty($musicPercentLabels)
                ? implode(' + ', $musicPercentLabels)
                : '0%';

            // Monument header suffix ("+ 2% Timbru Monument") — empty when
            // the venue is not a monument, so the parent Timbre header
            // reads naturally without a dangling " + " when the venue
            // is not a monument.
            $variables['stamps_monument_header_suffix'] = $hasMonumentStamp
                ? ' + ' . rtrim(rtrim(number_format($monumentStampPercent, 2), '0'), '.') . '% Timbru Monument'
                : '';

            // Full percent-list joined (music + monument) — used in the
            // formula for the col-3 numbering row: "5% + 2%".
            $variables['stamps_percents_joined'] = !empty($allPercentLabels)
                ? implode(' + ', $allPercentLabels)
                : '0%';

            // Formula string for the col-3 numbering row: single label
            // covering ALL stamp columns as one accounting concept.
            $variables['stamps_formula_label'] = '3 = 2 x (' . $variables['stamps_percents_joined'] . ')';

            // Numbering-row cell for the stamp columns: ONE <td> with
            // colspan spanning every stamp sub-column, showing the
            // combined formula "3 = 2 x (5% + 2%)". Body row still has
            // one <td> per stamp (via stamps_column_values_html) so the
            // numbering colspan and the body value cells align.
            $stampsNumberingHtml = '<td colspan="' . max(1, $stampsColumnCount) . '" '
                . 'style="border:1.5px solid #111; text-align:center; padding:2px 0; font-size:6pt;">'
                . $variables['stamps_formula_label']
                . '</td>';
            $variables['stamps_numbering_html'] = $stampsNumberingHtml;

            // tax_registry_tax_rate is already exposed as a raw number (e.g.
            // "2.00"). Provide a display-formatted "2%" variant so the col-6
            // cell reads naturally without hand-appending the sign in the
            // template.
            $rawRate = (float) ($taxRegistry?->tax_rate ?? 0);
            $variables['tax_registry_tax_rate_percent'] = rtrim(rtrim(number_format($rawRate, 2), '0'), '.') . '%';

            // Tax-situation table rows for page 2 of monthly tax declarations
            // ("Situatia biletelor si abonamentelor la spectacole, vandute").
            //
            // Phase B: series_prefix and qty_allocated come from the persisted
            // event_ticket_type_promo_series table (synced by
            // SeriesAllocator + the promo observer). qty_sold for the actual
            // declaration comes from buildPayoutSplitTable so the number
            // reflects current live sales without depending on the
            // refreshQtySold cache freshness. The combination keeps the
            // series_prefix identical across cerere avizare / declaratie /
            // PV distrugere while letting the qty column stay live.
            //
            // Skips invitations (price=0) — not declarable income.
            $taxSituationRowsHtml = '';
            $taxSituationTotalQty = 0;
            $taxSituationTotalValue = 0.0;
            if ($event) {
                // Always re-sync allocations before reading them. syncForEvent
                // is idempotent (updateOrCreate: qty_allocated = quota_total,
                // series recomputed from the current series_start) so this both
                // populates Phase B on a fresh environment AND keeps the numbers
                // live. The previous "only sync when no rows exist yet" guard
                // FROZE the allocation at its first-generated value: after the
                // initial cerere was generated (e.g. stock 25), later stock/price
                // edits never propagated — a regenerated document kept showing
                // the original stock. See event 4802 (stock 25 → 20 still printed
                // 25). Doc generation is admin-triggered/occasional, so the extra
                // sync cost is irrelevant.
                try {
                    app(\App\Services\Marketplace\SeriesAllocator::class)->syncForEvent($event);
                } catch (\Throwable $e) {
                    // Non-fatal — fall back to the on-the-fly derivation below.
                }

                // Index persisted allocations by (ticket_type_id, discount_code, is_intrinsic_red).
                // discount_code is the universal lookup — empty string for
                // parent rows, the code value for promo / coupon tiers.
                $allocationByKey = [];
                try {
                    $allocations = \App\Models\EventTicketTypePromoSeries::query()
                        ->whereIn('ticket_type_id', $event->ticketTypes->pluck('id'))
                        ->get();
                    foreach ($allocations as $a) {
                        $key = $a->ticket_type_id . '|' . ((string) ($a->discount_code ?? '')) . '|' . ($a->is_intrinsic_red ? 'RED' : 'STD');
                        $allocationByKey[$key] = $a;
                    }
                } catch (\Throwable $e) {
                    $allocationByKey = [];
                }

                try {
                    // Page-2 "Situația biletelor" table. For declaratie_impozite
                    // POS sales are impozitabile fiscal and MUST be included
                    // otherwise the declared income undercounts POS revenue.
                    // Other templates (cerere_avizare pre-sale registration,
                    // etc.) keep POS excluded because their scope is
                    // pre-issued online series only.
                    $splitExcludePos = !($template && $template->type === 'declaratie_impozite');
                    $splitRows = (!$splitExcludePos && !empty($impozitSplitRows))
                        ? $impozitSplitRows
                        : app(\App\Services\Marketplace\SalesBreakdownService::class)
                            ->buildPayoutSplitTable($event, null, null, excludePos: $splitExcludePos);
                } catch (\Throwable $e) {
                    $splitRows = [];
                }
                // Invitations never go into cerere vizare / impozit spectacol /
                // PV distrugere — drop them together with any other zero-priced row.
                $ttIndex = $event->ticketTypes->keyBy('id');
                $isInvitationRow = function ($row) use ($ttIndex) {
                    $tt = $ttIndex->get($row['ticket_type_id'] ?? null);
                    if (!$tt) return false;
                    $m = is_array($tt->meta ?? null) ? $tt->meta : [];
                    return ($tt->name === 'Invitatie') || ((bool) ($m['is_invitation'] ?? false));
                };
                $splitRows = array_values(array_filter($splitRows, function ($r) use ($isInvitationRow) {
                    return (float) ($r['price'] ?? 0) > 0 && !$isInvitationRow($r);
                }));
                // Sort by type (admin order on fiscal docs, else name), non-reduced
                // before reduced, price desc.
                usort($splitRows, function ($a, $b) use ($useAdminTicketOrder, $ttRankOf) {
                    $cmp = $useAdminTicketOrder
                        ? $ttRankOf($a['ticket_type_id'] ?? null) <=> $ttRankOf($b['ticket_type_id'] ?? null)
                        : 0;
                    if ($cmp !== 0) return $cmp;
                    $cmp = strcmp((string) ($a['ticket_type_name'] ?? ''), (string) ($b['ticket_type_name'] ?? ''));
                    if ($cmp !== 0) return $cmp;
                    $aRed = (bool) ($a['is_reduced'] ?? false);
                    $bRed = (bool) ($b['is_reduced'] ?? false);
                    if ($aRed !== $bRed) return $aRed ? 1 : -1;
                    return (float) ($b['price'] ?? 0) <=> (float) ($a['price'] ?? 0);
                });

                // Inline fallback for events that pre-date Phase B and didn't
                // get sync'd (or for promos that aren't persisted yet because
                // the observer fires only on save).
                $deriveFallbackRange = function (string $seriesStart, string $codeSuffix, int $qtyInTier): array {
                    if ($qtyInTier <= 0 || $seriesStart === '') {
                        return ['', ''];
                    }
                    if (!preg_match('/^(.*?)(\d+)$/', $seriesStart, $sm)) {
                        return [$seriesStart, $seriesStart];
                    }
                    $prefix = trim($sm[1]);
                    $startNum = (int) $sm[2];
                    $padLen = strlen($sm[2]);
                    $effectivePrefix = $codeSuffix === ''
                        ? $prefix
                        : ($prefix !== '' ? $prefix . '-' . $codeSuffix : $codeSuffix);
                    $firstNum = $codeSuffix === '' ? $startNum : 1;
                    $lastNum = $firstNum + $qtyInTier - 1;
                    return [
                        $effectivePrefix . str_pad((string) $firstNum, $padLen, '0', STR_PAD_LEFT),
                        $effectivePrefix . str_pad((string) $lastNum, $padLen, '0', STR_PAD_LEFT),
                    ];
                };

                $rowNum = 1;
                foreach ($splitRows as $row) {
                    $ttId = $row['ticket_type_id'] ?? null;
                    $ttName = (string) ($row['ticket_type_name'] ?? '');
                    $isReduced = (bool) ($row['is_reduced'] ?? false);
                    $promoCode = (string) ($row['promo_code'] ?? '');
                    $qty = (int) ($row['qty'] ?? 0);
                    $price = (float) ($row['price'] ?? 0);
                    $total = $price * $qty;

                    $deLa = '';
                    $panaLa = '';

                    // Look up persisted allocation by discount_code (universal
                    // key across organizer promos + coupons + parent).
                    $lookupCode = $isReduced ? ($promoCode !== '' ? $promoCode : 'RED') : '';
                    $isRedTier = $isReduced && $promoCode === '';
                    $allocKey = $ttId . '|' . $lookupCode . '|' . ($isRedTier ? 'RED' : 'STD');
                    $allocation = $allocationByKey[$allocKey] ?? null;

                    if ($allocation && $allocation->series_prefix !== '') {
                        // Determine padding from the parent series_start if
                        // available; default to 3 digits otherwise. The split
                        // table doesn't carry padding info on its own.
                        $padLen = 3;
                        $seriesStart = '';
                        if ($ttId) {
                            $ttRow = $event->ticketTypes->firstWhere('id', $ttId);
                            if ($ttRow) {
                                $seriesStart = (string) ($ttRow->series_start ?? '');
                                if ($seriesStart !== '' && preg_match('/^.*?(\d+)$/', $seriesStart, $m)) {
                                    $padLen = strlen($m[1]);
                                }
                            }
                        }
                        // Parent (non-reduced, no code) rows continue the
                        // existing numbering from series_start. Promo /
                        // coupon / RED rows start a fresh counter from 1.
                        $startNum = 1;
                        if (!$isReduced && ($allocation->discount_code ?? '') === '' && !$allocation->is_intrinsic_red) {
                            if ($seriesStart !== '' && preg_match('/^.*?(\d+)$/', $seriesStart, $m)) {
                                $startNum = (int) $m[1];
                            }
                        }
                        $endNum = $startNum + max(0, $qty - 1);
                        $deLa = $allocation->series_prefix . str_pad((string) $startNum, $padLen, '0', STR_PAD_LEFT);
                        $panaLa = $allocation->series_prefix . str_pad((string) $endNum, $padLen, '0', STR_PAD_LEFT);
                    } else {
                        // No persisted allocation — fall back to on-the-fly
                        // derivation from the ticket type's series_start.
                        $seriesStart = '';
                        if ($ttId) {
                            $ttRow = $event->ticketTypes->firstWhere('id', $ttId);
                            if ($ttRow) {
                                $seriesStart = (string) ($ttRow->series_start ?? '');
                            }
                        }
                        $codeSuffix = $isReduced
                            ? ($promoCode !== '' ? strtoupper($promoCode) : 'RED')
                            : '';
                        [$deLa, $panaLa] = $deriveFallbackRange($seriesStart, $codeSuffix, $qty);
                    }

                    // Fallback to type name + code when nothing else resolves.
                    if ($deLa === '' && $panaLa === '') {
                        $deLa = $ttName . ($isReduced ? ' - ' . ($promoCode ?: 'redus') : '');
                        $panaLa = '';
                    }

                    $taxSituationTotalQty += $qty;
                    $taxSituationTotalValue += $total;

                    $taxSituationRowsHtml .= '<tr>'
                        . '<td style="border:1px solid #000; padding:3px 4px; text-align:center;">' . $rowNum . '</td>'
                        . '<td style="border:1px solid #000; padding:3px 4px; text-align:left;">' . htmlspecialchars($ttName) . '</td>'
                        . '<td style="border:1px solid #000; padding:3px 4px; text-align:center;">' . htmlspecialchars($deLa) . '</td>'
                        . '<td style="border:1px solid #000; padding:3px 4px; text-align:center;">' . htmlspecialchars($panaLa) . '</td>'
                        . '<td style="border:1px solid #000; padding:3px 4px; text-align:right;">' . $qty . '</td>'
                        . '<td style="border:1px solid #000; padding:3px 4px; text-align:right;">' . number_format($price, 2) . '</td>'
                        . '<td style="border:1px solid #000; padding:3px 4px; text-align:right;">' . number_format($total, 2) . '</td>'
                        . '</tr>';
                    $rowNum++;
                }
            }
            $variables['tax_situation_table_rows'] = $taxSituationRowsHtml;
            $variables['tax_situation_total_tickets'] = $taxSituationTotalQty;
            $variables['tax_situation_total_value'] = number_format($taxSituationTotalValue, 2);

            // TVA row for page 2 — placed BEFORE the TOTAL row. Renders as
            // "TVA BILETE (21%) ... amount" only when the organizer is a
            // VAT payer; otherwise the variable is empty so the template's
            // <tbody> collapses back to the previous layout without a
            // blank row. colspan="6" matches the 7-column table (Nr, Nume,
            // De la, Pana la, Qty, Valoare unitară, Valoare totală) so the
            // amount lands in the last column.
            if ($isVatPayer && $vatAmount > 0) {
                $vatLabel = 'TVA BILETE (' . $variables['event_organizer_vat_rate_percent'] . ')';
                $variables['tax_situation_vat_row_html'] = '<tr>'
                    . '<td colspan="6" style="border:1px solid #000; padding:3px 4px; text-align:right; font-weight:700;">' . htmlspecialchars($vatLabel) . '</td>'
                    . '<td style="border:1px solid #000; padding:3px 4px; text-align:right; font-weight:700;">' . number_format($vatAmount, 2) . '</td>'
                    . '</tr>';
                // "VALOARE BILETE VANDUTE FARA TVA" — net after VAT
                // subtraction. Comes right after the VAT row so the
                // accountant sees gross → VAT → net at a glance.
                // Empty when the organizer is not a VAT payer so the
                // layout collapses back to the standard totals block.
                $variables['tax_situation_net_row_html'] = '<tr>'
                    . '<td colspan="6" style="border:1px solid #000; padding:3px 4px; text-align:right; font-weight:700;">VALOARE BILETE VANDUTE FARA TVA</td>'
                    . '<td style="border:1px solid #000; padding:3px 4px; text-align:right; font-weight:700;">' . number_format($totalSalesValue, 2) . '</td>'
                    . '</tr>';
            } else {
                $variables['tax_situation_vat_row_html'] = '';
                $variables['tax_situation_net_row_html'] = '';
            }

            // PV Distrugere variables — unsold tickets (excluding subscriptions)
            $variables['unsold_tickets_rows'] = $unsoldRowsHtml;
            $variables['total_unsold_tickets'] = $totalUnsold;
            $variables['total_unsold_value'] = number_format($totalUnsoldValue, 2);

            // PV Distrugere variables — unsold subscriptions
            $variables['unsold_subscriptions_rows'] = $unsoldSubscriptionsRowsHtml;
            $variables['total_unsold_subscriptions'] = $totalUnsoldSubscriptions;
            $variables['total_unsold_subscriptions_value'] = number_format($totalUnsoldSubscriptionsValue, 2);

            // === Phase B: ticket_types_with_series_rows ===
            // Cerere de avizare generator backed by EventTicketTypePromoSeries.
            // Emits one row per active allocation (parent + RED + each
            // applicable promo / coupon). qty per row uses the PERSISTED
            // qty_allocated (which respects usage_limit / max_uses_total on
            // discount codes) rather than the legacy ticket_types_rows that
            // hard-coded quota_total for every row.
            //
            // Reduced-tier prices are computed at render time by looking up
            // the discount source (MarketplaceOrganizerPromoCode for
            // 'organizer_promo', Coupon\CouponCode for 'coupon', or the
            // ticket type's discount_percent for 'intrinsic_red').
            //
            // Series ranges use the persisted series_prefix + qty so the
            // cerere avizare allocations stay consistent with the
            // declaratie impozite tax_situation_table_rows.
            $ttsRowsHtml = '';
            $ttsTotalTicketsQty = 0;
            $ttsTotalTicketsValue = 0.0;
            $ttsTotalSubscriptionsQty = 0;
            $ttsTotalSubscriptionsValue = 0.0;

            if ($event) {
                $eventTtIds = $event->ticketTypes->pluck('id');

                // Always re-sync so qty_allocated / series reflect the CURRENT
                // ticket-type stock & price (idempotent). This table prints
                // $alloc->qty_allocated directly, so the old "sync only if no
                // rows exist" guard is exactly what made stock edits invisible
                // in a regenerated cerere avizare (event 4802: 25 → 20 kept
                // printing 25).
                try {
                    app(\App\Services\Marketplace\SeriesAllocator::class)->syncForEvent($event);
                } catch (\Throwable $e) {
                    // Non-fatal — fall through to a possibly empty allocation list.
                }

                try {
                    $allocations = app(\App\Services\Marketplace\SeriesAllocator::class)
                        ->getForEvent($event);
                } catch (\Throwable $e) {
                    $allocations = collect();
                }
                if ($useAdminTicketOrder) {
                    // Stable sort: inside a type, keeps base row first, then codes.
                    $allocations = $allocations->sortBy(fn ($r) => $ttRankOf($r->ticket_type_id))->values();
                }

                // Bulk-preload discount sources by uppercased code for fast
                // unit-price resolution per row.
                $orgPromosByCode = collect();
                $couponsByCode = collect();
                if ($event->marketplace_client_id) {
                    try {
                        $orgPromosByCode = \App\Models\MarketplaceOrganizerPromoCode::query()
                            ->where('marketplace_client_id', $event->marketplace_client_id)
                            ->get(['id', 'code', 'type', 'value'])
                            ->keyBy(fn ($p) => strtoupper((string) $p->code));
                    } catch (\Throwable $e) {}
                    try {
                        $couponsByCode = \App\Models\Coupon\CouponCode::query()
                            ->where('marketplace_client_id', $event->marketplace_client_id)
                            ->get(['id', 'code', 'discount_type', 'discount_value'])
                            ->keyBy(fn ($c) => strtoupper((string) $c->code));
                    } catch (\Throwable $e) {}
                }
                $batchesByKey = static::couponBatchesByKey($event);

                foreach ($allocations as $alloc) {
                    $qty = (int) $alloc->qty_allocated;
                    if ($qty <= 0) continue; // Skip stale / zeroed rows.

                    $ttRow = $alloc->ticketType;
                    if (!$ttRow) continue;

                    // Skip invitations + non-declarable types — same filter as
                    // the legacy ticket_types_rows.
                    if (isset($ttRow->is_declarable) && $ttRow->is_declarable === false) continue;
                    $ttRowMeta = is_array($ttRow->meta ?? null) ? $ttRow->meta : [];
                    $isInvitation = ($ttRow->name === 'Invitatie') || ($ttRowMeta['is_invitation'] ?? false);
                    if ($isInvitation) continue;

                    $basePrice = static::fiscalUnitPrice($ttRow);
                    $unitPrice = $basePrice;
                    $rowLabel = (string) ($ttRow->name ?? '');
                    $isSubscription = (bool) ($ttRow->is_subscription ?? false);

                    if ($alloc->is_intrinsic_red) {
                        $percent = (float) ($ttRow->discount_percent ?? 0);
                        if ($percent > 0) {
                            $unitPrice = max(0.0, $basePrice - ($basePrice * $percent / 100));
                        }
                        $rowLabel .= ' - RED';
                    } elseif ($alloc->discount_source === 'organizer_promo') {
                        $codeKey = strtoupper((string) ($alloc->discount_code ?? ''));
                        $promo = $orgPromosByCode->get($codeKey);
                        if ($promo) {
                            $unitPrice = match($promo->type) {
                                'percentage' => max(0.0, $basePrice - ($basePrice * (float) $promo->value / 100)),
                                'fixed'      => max(0.0, $basePrice - (float) $promo->value),
                                default      => $basePrice,
                            };
                        }
                        $rowLabel .= ' - ' . $alloc->discount_code;
                    } elseif ($alloc->discount_source === 'coupon') {
                        $codeKey = strtoupper((string) ($alloc->discount_code ?? ''));
                        $coupon = $couponsByCode->get($codeKey);
                        if ($coupon) {
                            $unitPrice = match($coupon->discount_type) {
                                'percentage' => max(0.0, $basePrice - ($basePrice * (float) $coupon->discount_value / 100)),
                                'fixed'      => max(0.0, $basePrice - (float) $coupon->discount_value),
                                default      => $basePrice,
                            };
                        }
                        $rowLabel .= ' - ' . $alloc->discount_code;
                    } elseif ($alloc->discount_source === 'coupon_batch') {
                        $unitPrice = static::couponBatchUnitPrice($batchesByKey->get((string) $alloc->discount_code), $basePrice);
                        $rowLabel .= ' - ' . $alloc->discount_code;
                    }

                    // Series range from persisted prefix. Parent rows
                    // continue the parent series_start numbering; reduced
                    // rows start a fresh fabricated counter at 1.
                    $padLen = 3;
                    if ($ttRow->series_start && preg_match('/^.*?(\d+)$/', (string) $ttRow->series_start, $sm)) {
                        $padLen = strlen($sm[1]);
                    }
                    $startNum = 1;
                    if (((string) ($alloc->discount_code ?? '')) === '' && !$alloc->is_intrinsic_red) {
                        if ($ttRow->series_start && preg_match('/^.*?(\d+)$/', (string) $ttRow->series_start, $sm2)) {
                            $startNum = (int) $sm2[1];
                        }
                    }
                    $endNum = $startNum + max(0, $qty - 1);
                    $seriesFrom = ((string) $alloc->series_prefix) . str_pad((string) $startNum, $padLen, '0', STR_PAD_LEFT);
                    $seriesTo = ((string) $alloc->series_prefix) . str_pad((string) $endNum, $padLen, '0', STR_PAD_LEFT);
                    $seriesDisplay = $startNum === $endNum
                        ? $seriesFrom
                        : $seriesFrom . ' &gt; ' . $seriesTo;

                    $rowValue = $qty * $unitPrice;
                    if ($isSubscription) {
                        $ttsTotalSubscriptionsQty += $qty;
                        $ttsTotalSubscriptionsValue += $rowValue;
                    } else {
                        $ttsTotalTicketsQty += $qty;
                        $ttsTotalTicketsValue += $rowValue;
                    }

                    // Match the existing ticket_types_rows column layout so
                    // the new variable can drop into the same template
                    // structure (5 cells: name, qty, price, value, series).
                    $ttsRowsHtml .= '<tr>'
                        . '<td class="left-align">' . htmlspecialchars($rowLabel) . '</td>'
                        . '<td>' . $qty . '</td>'
                        . '<td>' . number_format($unitPrice, 2) . '</td>'
                        . '<td>' . number_format($rowValue, 2) . '</td>'
                        . '<td><span class="underline-blue">' . $seriesDisplay . '</span></td>'
                        . '</tr>';
                }
            }

            $variables['ticket_types_with_series_rows'] = $ttsRowsHtml;
            $variables['ticket_types_with_series_total_tickets_qty'] = $ttsTotalTicketsQty;
            $variables['ticket_types_with_series_total_tickets_value'] = number_format($ttsTotalTicketsValue, 2);
            $variables['ticket_types_with_series_total_subscriptions_qty'] = $ttsTotalSubscriptionsQty;
            $variables['ticket_types_with_series_total_subscriptions_value'] = number_format($ttsTotalSubscriptionsValue, 2);

            // Build the matching TOTAL <tr> for Phase B so templates that
            // include it as a single variable (like the cerere avizare
            // layout) don't have to be restructured at the HTML level.
            $ttsGrandQty = $ttsTotalTicketsQty + $ttsTotalSubscriptionsQty;
            $ttsGrandValue = $ttsTotalTicketsValue + $ttsTotalSubscriptionsValue;
            $ttsTotalRowHtml = '<tr class="total-row">'
                . '<td><span class="bold">TOTAL</span></td>'
                . '<td>' . $ttsGrandQty . '</td>'
                . '<td>X</td>'
                . '<td>' . number_format($ttsGrandValue, 2) . '</td>'
                . '<td>X</td>'
                . '</tr>';
            $variables['ticket_types_with_series_total_row'] = $ttsTotalRowHtml;

            // Auto-override the legacy variables when Phase B produced
            // actual rows. This lets templates keep their existing
            // {{ticket_types_total_row}} / {{total_subscriptions_for_sale}}
            // placeholders unchanged while still benefiting from the
            // corrected qty_allocated math (and coupon coverage) introduced
            // by Phase B. Legacy generator output is silently replaced —
            // both halves now align so totals match the rows displayed.
            if ($ttsRowsHtml !== '') {
                $variables['ticket_types_rows'] = $ttsRowsHtml;
                $variables['ticket_types_total_row'] = $ttsTotalRowHtml;
                $variables['total_subscriptions_for_sale'] = $ttsTotalSubscriptionsQty;
                $variables['total_subscriptions_value_for_sale'] = number_format($ttsTotalSubscriptionsValue, 2);
                $variables['total_non_subscription_tickets_for_sale'] = $ttsTotalTicketsQty;
                $variables['total_non_subscription_value_for_sale'] = number_format($ttsTotalTicketsValue, 2);
                $variables['total_tickets_for_sale'] = $ttsGrandQty;
                $variables['total_value_for_sale'] = number_format($ttsGrandValue, 2);
            }
        }

        // Order variables
        if ($order) {
            $variables['order_number'] = $order->order_number ?? $order->id ?? '';
            $variables['order_date'] = $order->created_at ? $order->created_at->format('d.m.Y H:i') : '';
            $variables['order_total'] = number_format($order->total ?? 0, 2);
            $variables['order_currency'] = $order->currency ?? 'RON';
            $variables['customer_name'] = $order->customer_name ?? ($order->customer->full_name ?? '');
            $variables['customer_email'] = $order->customer_email ?? ($order->customer->email ?? '');
        }

        // Contract variables (from organizer). A society-tagged decont/invoice
        // (leisure secondary issuer) prints THAT society's own contract number +
        // date; primary / untagged documents keep the organizer's main contract.
        if ($organizer) {
            $contractSeries = $organizer->contract_number_series ?? '';
            $contractDate = $organizer->contract_date;
            if ($payout && ($payout->issuing_company ?? null) === 'secondary' && $organizer->has_secondary_issuer) {
                $issuerData = $organizer->getIssuerData('secondary');
                $contractSeries = $issuerData['contract_number_series'] ?: $contractSeries;
                $contractDate = $issuerData['contract_date'] ?: $contractDate;
            }
            $variables['contract_number_series'] = $contractSeries;
            $variables['contract_date'] = $contractDate
                ? (is_string($contractDate) ? $contractDate : $contractDate->format('d.m.Y'))
                : '';
        }

        // Payout variables
        if ($payout) {
            // Compute POS-excluded totals once. All amount-like variables below must
            // use these, since POS/app sales never flow through marketplace — their
            // money and commission are settled separately between organizer and
            // customer, and billed to the organizer via a dedicated POS invoice.
            $posTypeIds = method_exists($payout, 'getPosTicketTypeIds') ? $payout->getPosTicketTypeIds() : [];
            $posTypeIdsSet = array_flip($posTypeIds);
            $grossExclPos = 0.0;
            $commissionExclPos = 0.0;
            $netExclPos = 0.0;
            $hasBreakdown = !empty($payout->ticket_breakdown);
            foreach ($payout->ticket_breakdown ?? [] as $item) {
                $ttId = $item['ticket_type_id'] ?? null;
                if ($ttId && isset($posTypeIdsSet[$ttId])) {
                    continue;
                }
                $price = (float) ($item['price'] ?? $item['unit_price'] ?? 0);
                $qty = (int) ($item['quantity'] ?? $item['tickets'] ?? $item['qty'] ?? 0);
                $commPer = (float) ($item['commission_per_ticket'] ?? 0);
                $commission = isset($item['commission_amount'])
                    ? (float) $item['commission_amount']
                    : ($commPer * $qty);
                $itemMode = $item['commission_mode'] ?? null;
                // Prefer stored gross / net (single source of truth, same
                // precedence as MarketplacePayout::getBreakdownTotals() +
                // the payout-ticket-breakdown blade). Recomputing price × qty
                // drifts when `price` is a weighted-average rounded to 4
                // decimals — e.g. payout 3296 ADULT stored gross=9102 vs
                // recompute 28.27 × 322 = 9102.94, cumulating to +1.37 lei on
                // the total "Total fără TVA" and "Total de plată" lines
                // against the 23,226 already printed on row 1a (which uses
                // the stored value).
                $gross = isset($item['gross'])
                    ? (float) $item['gross']
                    : ($price * $qty + ($itemMode === 'added_on_top' ? $commission : 0));
                $net = isset($item['net'])
                    ? (float) $item['net']
                    : ($gross - $commission);

                $grossExclPos += $gross;
                $commissionExclPos += $commission;
                $netExclPos += $net;
            }
            // Fall back to stored values if no breakdown (e.g. legacy payouts)
            $payoutGross = $hasBreakdown ? $grossExclPos : (float) ($payout->gross_amount ?? 0);
            $payoutCommission = $hasBreakdown ? $commissionExclPos : (float) ($payout->commission_amount ?? 0);
            $payoutAmount = $hasBreakdown ? $netExclPos : (float) ($payout->amount ?? 0);

            // Leisure per-society decont on commission-INCLUDED tickets settles
            // the GROSS the society collected (the marketplace invoices its
            // commission to the society separately). So the decont's headline
            // amount = gross, not net. Scoped to issuing_company-tagged payouts so
            // ordinary (net) deconturi are unaffected. payout_gross_amount /
            // payout_commission_amount remain available for the template to show
            // the commission line that gets invoiced back.
            if (($payout->issuing_company ?? null) && ($payout->commission_mode ?? 'included') !== 'added_on_top') {
                $payoutAmount = $payoutGross;
            }

            // Prefer the configurable decont series; fall back to the
            // PAY-... reference for older payouts that have no series.
            $variables['decont_series'] = $payout->decont_series ?? '';
            $variables['payout_number'] = $payout->decont_series ?: ($payout->reference ?? '');
            // payout_date follows the payout's created_at (the operator-set
            // "Creat la" override on the manual-create modal) so the printed
            // decont date matches the official date the operator chose, not
            // the moment the PDF was generated.
            $variables['payout_date'] = ($payout->created_at ?? now())->format('d.m.Y');
            $variables['payout_amount'] = number_format($payoutAmount, 2);
            $variables['payout_currency'] = $payout->currency ?? 'RON';
            $variables['payout_gross_amount'] = number_format($payoutGross, 2);
            $variables['payout_commission_amount'] = number_format($payoutCommission, 2);

            // Commission percentage shown in the section-1 header. Skip
            // invitation/fixed-only/zero rows when scanning the breakdown —
            // invitations carry commission_rate=null and would short-circuit
            // the lookup to 0%, even though paid tickets do have a real rate.
            $commissionPercent = null;
            $ticketBreakdownForRate = $payout->ticket_breakdown ?? [];
            if (!empty($ticketBreakdownForRate)) {
                foreach ($ticketBreakdownForRate as $item) {
                    $rate = $item['commission_rate'] ?? $item['commission_percent'] ?? null;
                    if ($rate !== null && (float) $rate > 0) {
                        $commissionPercent = $rate;
                        break;
                    }
                }
            }
            if ($commissionPercent === null && $event) {
                // Try per-ticket-type commission from DB — pick first type
                // with a non-zero rate (invitation types and fixed-only
                // types have commission_rate=null and must be skipped).
                $firstTt = $event->ticketTypes()
                    ->whereNotNull('commission_rate')
                    ->where('commission_rate', '>', 0)
                    ->first();
                if ($firstTt) {
                    $commissionPercent = $firstTt->commission_rate;
                }
            }
            if ($commissionPercent === null && $organizer) {
                $commissionPercent = $organizer->commission_rate;
            }
            if ($commissionPercent === null && $payout->gross_amount > 0) {
                $commissionPercent = round(($payout->commission_amount / $payout->gross_amount) * 100, 2);
            }
            $variables['payout_commission_percent'] = ($commissionPercent ?? 0) . '%';

            $variables['payout_fees_amount'] = number_format($payout->fees_amount ?? 0, 2);
            $variables['payout_adjustments_amount'] = number_format($payout->adjustments_amount ?? 0, 2);
            $variables['payout_net_amount'] = number_format($payoutAmount, 2);
            $variables['payout_commission_mode'] = $payout->commission_mode ?? 'included';

            // VAT calculations — use POS-excluded commission so the VAT on the decont
            // only reflects the online-commission portion.
            //
            // Per-issuing-company VAT: a society-tagged decont (leisure) uses THAT
            // society's VAT status (getIssuerData), so e.g. a non-VAT-payer
            // primary (Asociația) prints 0% while a VAT-payer secondary (Csomadcom)
            // prints its rate. issuing_company-null (ordinary/non-leisure) payouts
            // keep the exact legacy behaviour: the organizer's vat_payer flag.
            // Unified VAT (leisure + non-leisure, any commission mode): TVA is
            // computed on the amount the organizer actually settles — the value
            // shown in the "Preț" column / VALOARE TOTALA de achitat (E):
            //   - added_on_top: the base price (commission is billed on top) → payout amount
            //   - inclus:       the (VAT-inclusive) gross ticket revenue     → payout gross
            // Split as: fără TVA + TVA = de plată,  TVA = rate% × baza.
            // Payer + rate come from the issuing company's config
            // (getIssuerData) — for ordinary payouts (issuing_company null) that
            // resolves to the organizer's PRIMARY VAT status/rate, never a
            // hardcoded rate. A non-VAT-payer → rate 0 → fără TVA = baza, TVA = 0.
            if ($payout->issuing_company) {
                // Leisure per-society: the organizer has these set explicitly.
                $issuerVat = $organizer ? $organizer->getIssuerData($payout->issuing_company) : [];
                $vatPayer = (bool) ($issuerVat['vat_payer'] ?? false);
                $vatRate = $vatPayer ? (float) ($issuerVat['vat_rate'] ?? 21) : 0;
            } else {
                // Ordinary organizer: the (legacy) vat_payer flag — NOT
                // getIssuerData('primary'), whose primary_vat_payer defaults to
                // false and would ignore a real VAT payer. There is no per-
                // organizer VAT-rate field, so use the marketplace's configured
                // rate (RO default 21).
                $vatPayer = (bool) ($organizer?->vat_payer ?? false);
                $vatRate = $vatPayer ? (float) data_get($marketplace?->settings, 'tax.vat_rate', 21) : 0;
            }

            $vatMode = $payout->commission_mode ?: 'included';
            // For on-top, the taxable base / "Total de plată" is the organizer's
            // final net. When an admin pinned net_override, THAT is the final
            // (row E) — the pre-override $payoutAmount computed above can be a
            // few/108 lei higher (it still carries the refund the override
            // already netted). Using it here printed "Total de plată 6.856"
            // while row E showed 6.748 on payout 3442. Honor the override so
            // both surfaces agree.
            $vatBase = in_array($vatMode, ['added_on_top', 'on_top'], true)
                ? (float) ($payout->net_override !== null ? $payout->net_override : $payoutAmount)
                : (float) $payoutGross;
            // TVA is INCLUDED in the settled price, so it is EXTRACTED, not added:
            //   Total fără TVA = PREȚ / (1 + cotă)   (e.g. 1860 / 1.21 = 1537.19)
            //   Valoare TVA    = PREȚ − Total fără TVA (e.g. 1860 − 1537.19 = 322.81)
            //   Total de plată = PREȚ
            if ($vatPayer && $vatRate > 0) {
                $baseWithoutVat = round($vatBase / (1 + $vatRate / 100), 2);
                $vatAmount = round($vatBase - $baseWithoutVat, 2);
            } else {
                $baseWithoutVat = $vatBase;
                $vatAmount = 0.0;
            }

            $variables['payout_vat_rate'] = $vatRate > 0 ? ($vatRate . '%') : '0%';
            $variables['payout_vat_amount'] = number_format($vatAmount, 2);
            $variables['payout_amount_without_vat'] = number_format($baseWithoutVat, 2);
            $variables['payout_total_with_vat'] = number_format($vatBase, 2);
            $variables['payout_adjustments_note'] = $payout->adjustments_note ?? '';
            $mentions = trim((string) ($payout->decont_mentions ?? ''));
            // $ și \ ar fi citite ca referințe de preg_replace în processTemplate().
            $variables['payout_mentions'] = $mentions === ''
                ? ''
                : '<div style="margin-top:3px; font-size:7pt; color:#333;"><strong>Mențiuni:</strong> '
                    . str_replace(['$', '\\'], ['&#36;', '&#92;'], nl2br(e($mentions), false)) . '</div>';
            $variables['payout_period_start'] = $payout->period_start
                ? $payout->period_start->format('d.m.Y')
                : '';
            $variables['payout_period_end'] = $payout->period_end
                ? $payout->period_end->format('d.m.Y')
                : '';
            $variables['payout_payment_reference'] = $payout->payment_reference ?? '';
            $variables['payout_payment_method'] = $payout->payment_method ?? '';

            // Payout method (bank details) — snapshot on the payout row
            // is authoritative (captured at creation from the operator's
            // bank_accounts pick). Fallback prefers the primary
            // bank_account row over the legacy organizer.iban column for
            // exactly the same reason the {{organizer_iban}} branch above
            // does — organizer 384 had stale RO17… on the model.
            $payoutMethod = $payout->payout_method ?? [];
            if (!isset($primaryBankAccount) && $organizer) {
                $primaryBankAccount = \DB::table('marketplace_organizer_bank_accounts')
                    ->where('marketplace_organizer_id', $organizer->id)
                    ->orderByDesc('is_primary')
                    ->orderByDesc('id')
                    ->first();
            }
            $variables['payout_bank_name'] = $payoutMethod['bank_name']
                ?? ($primaryBankAccount->bank_name ?? null)
                ?? $organizer?->bank_name
                ?? '';
            $variables['payout_iban'] = $payoutMethod['iban']
                ?? ($primaryBankAccount->iban ?? null)
                ?? $organizer?->iban
                ?? '';
            $variables['payout_account_holder'] = $payoutMethod['account_holder']
                ?? ($primaryBankAccount->account_holder ?? null)
                ?? '';

            // === NEW VARIABLES FOR DECONT TEMPLATE ===

            // Payout sequence number: how many payouts exist for same event+organizer before this one
            $sequenceNumber = 1;
            if ($payout->event_id && $payout->marketplace_organizer_id) {
                $sequenceNumber = MarketplacePayout::where('event_id', $payout->event_id)
                    ->where('marketplace_organizer_id', $payout->marketplace_organizer_id)
                    ->where('id', '<=', $payout->id)
                    ->whereIn('status', ['approved', 'completed'])
                    ->count();
            }
            $variables['payout_sequence_number'] = $sequenceNumber;

            // Tickets breakdown label: (50lei*2+60lei*16) format — exclude POS/app rows.
            // Prices keep their decimals when they have any (e.g. 59.50 stays as
            // 59.50, not rounded to 60); integer prices stay clean (60 not 60.00).
            $formatPrice = fn (float $p): string => fmod($p, 1.0) === 0.0
                ? number_format($p, 0, '.', '')
                : number_format($p, 2, '.', '');
            $breakdownParts = [];
            $ticketBreakdown = $payout->ticket_breakdown ?? [];
            $totalTicketsSold = 0;
            $totalTicketsRefunded = 0;

            // Source: ticket_breakdown JSON (the operator's actual selection
            // after the edit-tickets action). Previously this used
            // SalesBreakdownService::buildPayoutSplitTable with period
            // bounds, which re-queried the DB and returned every ticket sold
            // in that window — including the rows the operator removed when
            // they shrank a decont to a subset. The label and totals are
            // now in lock-step with the per-payout snapshot used everywhere
            // else.
            // Also track a priceKey→qty map alongside $breakdownParts so the
            // included-mode Fix 4 block below can merge refunded tickets into
            // 1b (matching 1a's "gross including refunded" semantic) without
            // reparsing the rendered label string.
            $priceQtyMap = [];
            foreach ($ticketBreakdown as $item) {
                $ttId = $item['ticket_type_id'] ?? null;
                if ($ttId && isset($posTypeIdsSet[$ttId])) {
                    continue;
                }
                $price = (float) ($item['price'] ?? $item['unit_price'] ?? 0);
                $qty = (int) ($item['quantity'] ?? $item['tickets'] ?? $item['qty'] ?? 0);
                if ($qty <= 0) continue;
                // Skip zero-priced rows (invitations). Invitations are not a
                // sale — they don't produce revenue, commission, or a tax
                // event, so they don't belong in a decont's 1a/1b lines.
                // Previous cut kept them so 1b's qty total matched the label,
                // but the operator confirmed invitations must not appear at
                // all on the PDF.
                if ($price <= 0) continue;
                $totalTicketsSold += $qty;
                $breakdownParts[] = $formatPrice($price) . 'lei*' . $qty;
                $priceKey = number_format($price, 2, '.', '');
                $priceQtyMap[$priceKey] = ($priceQtyMap[$priceKey] ?? 0) + $qty;
            }

            // Wrap every 5 parts with <br> so multi-type deconts don't blow
            // the PDF page width. processTemplate substitutes the value as
            // raw HTML (preg_replace, no escaping), so <br> renders as a
            // real line break in DomPDF.
            if (empty($breakdownParts)) {
                $variables['tickets_breakdown_label'] = '';
            } else {
                $chunks = array_chunk($breakdownParts, 5);
                $joined = implode('<br>+ ', array_map(fn ($chunk) => implode('+', $chunk), $chunks));
                $variables['tickets_breakdown_label'] = ' (' . $joined . ')';
            }
            // On a decont the count comes only from its breakdown, even when it
            // is 0 — never the lifetime event total set earlier (a POS-only
            // society's zero decont printed 46327 on payout 3564).
            $variables['total_tickets_sold'] = $totalTicketsSold;
            // Refunded tickets aggregate for the decont template (filling
            // section 2 — "Taxe pentru bilete returnate"). Sourced from
            // MarketplaceRefundItem rows attached to refund_requests that
            // are EXPLICITLY LINKED to this payout via
            // marketplace_refund_requests.marketplace_payout_id. Previously
            // every event refund leaked into every payout's PDF — now each
            // refund appears on AT MOST one decont (the one the operator
            // assigned it to in the manual modal / edit-tickets action).
            $refundCount = 0;
            $refundFaceTotal = 0.0;
            $refundCommissionReturned = 0.0;
            $refundedBreakdownParts = [];
            if ($payout->event_id) {
                $refundItems = \App\Models\MarketplaceRefundItem::query()
                    ->whereHas('refundRequest', function ($q) use ($payout) {
                        $q->whereIn('status', ['refunded', 'partially_refunded'])
                          ->where('marketplace_payout_id', $payout->id);
                    })
                    ->where('status', 'refunded')
                    ->forEvent($payout->event_id)
                    ->get();

                // Legacy fallback: refund_requests may not be linked to the
                // payout via marketplace_payout_id (older workflow or manual
                // decont creation). When the primary scoped query is empty
                // but payout.refund_amount is populated, iterate refund_items
                // by ticket.event_id + payout period bounds. Mirrors the
                // escape hatch in MarketplacePayout::getInformationalRefund
                // AmountAttribute so page and PDF surface the same number.
                if ($refundItems->isEmpty() && (float) ($payout->refund_amount ?? 0) > 0.01) {
                    $refundItems = self::fetchLegacyPeriodRefundItems($payout);
                }

                $refundCount = $refundItems->count();
                $refundFaceTotal = (float) $refundItems->sum('face_value');
                $refundCommissionReturned = (float) $refundItems
                    ->where('commission_refunded', true)
                    ->sum('commission_amount');

                // Build "(120lei*1)" style label same as tickets_breakdown_label.
                // Group by exact face_value (rounded to cents) so 59.50 stays
                // visible — the rounding-to-int in the previous cut conflated
                // distinct prices and lost decimals in the label.
                $byPrice = $refundItems->groupBy(fn ($it) => number_format((float) $it->face_value, 2, '.', ''));
                foreach ($byPrice as $price => $set) {
                    $priceFloat = (float) $price;
                    $refundedBreakdownParts[] = $formatPrice($priceFloat) . 'lei*' . $set->count();
                }
            }
            $variables['total_tickets_refunded'] = $refundCount;
            $variables['total_refunded_amount'] = number_format($refundFaceTotal, 2);
            $variables['total_refunded_commission'] = number_format($refundCommissionReturned, 2);
            $variables['refunded_tickets_breakdown_label'] = !empty($refundedBreakdownParts)
                ? ' (' . implode('+', $refundedBreakdownParts) . ')'
                : '';

            // Discount aggregate for the decont template (section 1c).
            // Try the snapshot first (new SalesBreakdownService stores
            // discount per row), fall back to summing order.discount_amount
            // for legacy payouts whose snapshot pre-dates that field. The
            // promo codes themselves always come from the underlying orders
            // — source can sit in three places depending on legacy/origin:
            // order.promo_code string, order.promo_code_id → promo_codes
            // table, or meta.promo_code.code (older WP imports). Orders
            // with a discount but no code surface as "reducere manuală".
            // Snapshots built by SalesBreakdownService write a 'discount'
            // key on every row (zero when no discount). Older snapshots
            // simply omit the key. Distinguish those two cases via
            // array_key_exists — without it, payouts whose new-style
            // snapshot legitimately has zero discount triggered the
            // order-level fallback and reported false discount values
            // (e.g. payout 2921 showed 24 RON discount even though the
            // breakdown was all 0).
            $hasPerRowDiscount = !empty($ticketBreakdown)
                && array_key_exists('discount', $ticketBreakdown[0] ?? []);
            $totalDiscountAmount = 0.0;
            if ($hasPerRowDiscount) {
                foreach ($ticketBreakdown as $item) {
                    $totalDiscountAmount += (float) ($item['discount'] ?? 0);
                }
            }
            $promoCodes = [];
            $orderHasNonCodeDiscount = false;
            $fallbackDiscountFromOrders = 0.0;
            if ($payout->event_id) {
                $ordersQ = \App\Models\Order::query()
                    ->where(fn ($q) => $q->where('event_id', $payout->event_id)
                                          ->orWhere('marketplace_event_id', $payout->event_id))
                    ->whereIn('status', ['paid', 'confirmed', 'completed'])
                    ->tap(fn ($q) => \App\Support\TestPos::excludeOrders($q))
                    ->where(function ($q) {
                        $q->where('discount_amount', '>', 0)
                          ->orWhere('promo_discount', '>', 0);
                    });
                if ($payout->period_start) {
                    $ordersQ->where('created_at', '>=', $payout->period_start->copy()->startOfDay());
                }
                if ($payout->period_end) {
                    $ordersQ->where('created_at', '<=', $payout->period_end->copy()->endOfDay());
                }
                $orders = $ordersQ->get(['id', 'promo_code', 'promo_code_id', 'meta', 'discount_amount']);

                foreach ($orders as $o) {
                    $fallbackDiscountFromOrders += (float) ($o->discount_amount ?? 0);

                    $code = trim((string) ($o->promo_code ?? ''));
                    if ($code === '' && $o->promo_code_id) {
                        // No Eloquent model for plain promo_codes table — go via DB.
                        $code = trim((string) (\Illuminate\Support\Facades\DB::table('promo_codes')
                            ->where('id', $o->promo_code_id)
                            ->value('code') ?: ''));
                    }
                    if ($code === '' && is_array($o->meta ?? null)) {
                        $code = trim((string) ($o->meta['promo_code']['code'] ?? ''));
                    }
                    if ($code !== '') {
                        $promoCodes[$code] = ($promoCodes[$code] ?? 0) + 1;
                    } else {
                        $orderHasNonCodeDiscount = true;
                    }
                }
            }
            // Only fall back to the order-level sum for legacy snapshots
            // that don't carry the 'discount' key at all. New-style
            // snapshots with explicit zero discount stay at zero — we
            // trust the breakdown over orphan totals on the model
            // (payout->discount_amount stays for legacy bookkeeping but
            // doesn't override what the breakdown encodes).
            if (!$hasPerRowDiscount && $fallbackDiscountFromOrders > 0) {
                $totalDiscountAmount = $fallbackDiscountFromOrders;
            }
            $variables['total_discount_amount'] = number_format($totalDiscountAmount, 2);

            // Row 1a (payout_net_amount) is the GROSS-sold-including-refunds
            // value the operator expects in A=1a+3a. It equals the active
            // ticket net (post-discount, refunded tickets already excluded
            // by the ticket-status filter in computeOrganizerNetFromTickets)
            // PLUS the refund nominal added back. That way the template's
            // formula E = A − B − C − D resolves to organizer_net (active
            // post-discount) when B=2a is the same refund nominal.
            //
            // Row E (payout_amount) is computed directly from
            // computeOrganizerNetFromTickets minus advance — refund is NOT
            // subtracted here because the underlying query already excludes
            // refunded tickets. The previous code subtracted refund a
            // SECOND time here, which gave payout 3052 an `amount` of 2,920
            // instead of 3,200 (and propagated the same double-subtraction
            // to the PDF's "VALOARE TOTALA").
            $refundDeduction = (float) ($payout->refund_amount ?? 0);
            // Rambursări luate automat: în 1a se adaugă doar cele informative
            // (bilete rambursate înainte de decontare); cele ale biletelor
            // plătite anterior nu sunt vânzări ale acestui decont și se scad din E.
            $refundPaidBefore = 0.0;
            if ($payout->usesAutoRefunds() && $payout->net_override === null) {
                $refundPaidBefore = $refundDeduction;
                $refundDeduction = $payout->informativeRefundTotal();
            }
            // Avans (rand C): campul vechi payout_method.advance_amount, iar daca
            // lipseste, avansurile compensate automat pe decont (FIFO). Avansul
            // compensat nu e scazut din amount, deci E = A - B - C iese exact
            // suma de transferat (cashAmount).
            $legacyAdvance = (float) ($payout->payout_method['advance_amount'] ?? 0);
            $allocatedAdvance = $legacyAdvance > 0.004 ? 0.0 : $payout->advanceCoveredAmount();
            $advanceDeduction = $legacyAdvance + $allocatedAdvance;

            // Read from the frozen ticket_breakdown snapshot (getBreakdownNetTotal)
            // instead of the live ticket recompute. Rationale: the live path uses
            // Ticket::getEffectivePrice() which returns the full customer price
            // for commission_mode=included, so E ended up equal to gross (13,550
            // for a 12,737-net payout). The snapshot has the correct per-row net
            // baked in when the payout was frozen. See MarketplacePayout::
            // getBreakdownNetTotal + audit AUDIT_DECONTURI_2026-07-29.md.
            $organizerNetFromTickets = method_exists($payout, 'getBreakdownNetTotal')
                ? $payout->getBreakdownNetTotal()
                : (method_exists($payout, 'computeOrganizerNetFromTickets')
                    ? $payout->computeOrganizerNetFromTickets()
                    : max(0.0, $payoutAmount - $totalDiscountAmount));

            // Targeted reconciliation (payout 3208, 2026-07-29): when an
            // operator has set an explicit net_override on this payout, THAT is
            // the authoritative final net (E). The live computeOrganizerNetFromTickets
            // recompute can drift a few lei from the saved ticket_breakdown net
            // (getEffectivePrice picks the latest-N tickets per type, which no
            // longer matches the frozen breakdown after tickets were cancelled/
            // regenerated) — which made the PDF's A/E totals (29,253) contradict
            // the 1a row rendered from the breakdown (29,175). Reverse the
            // downstream formulas so E resolves to net_override exactly:
            //   payout_amount     (E)      = organizerNet − advance  = net_override
            //   payout_net_amount (A / 1a) = organizerNet + refund   = net_override + advance + refund
            // Only payouts WITH a net_override are touched; every other payout
            // (net_override IS NULL) keeps the exact prior behaviour — no global
            // impact. Mirrors the same override branch already in
            // MarketplacePayout::getFinalNetAmountAttribute (page display).
            if ($payout->net_override !== null) {
                // net_override e suma dupa avansul vechi; avansul compensat se scade in E.
                $organizerNetFromTickets = (float) $payout->net_override + $legacyAdvance;
            }

            // Row 1a — gross sold incl. refunded tickets nominally added back.
            $variables['payout_net_amount'] = number_format(
                max(0.0, $organizerNetFromTickets + $refundDeduction),
                2
            );

            // Row E — active post-discount, advance subtracted, refund NOT
            // subtracted (already excluded via Ticket status filter).
            $variables['payout_amount'] = number_format(
                max(0.0, $organizerNetFromTickets - $advanceDeduction - $refundPaidBefore),
                2
            );

            // Included-mode override. In this mode the ticket price ALREADY
            // contains the marketplace commission — customer pays 170, of
            // which 10.20 is Ambilet's cut and 159.80 belongs to organizer.
            //
            // Semantic the operator asked for (confirmed on 3125, a fully-
            // refunded decont, and 3254, a partial-refund decont):
            //   A (1a) = total customer money that entered for this decont,
            //            INCLUDING the value of tickets that were later
            //            refunded (so "1a includes refunded" and the
            //            arithmetic on the PDF makes sense at a glance)
            //   B (2a) = refunds returned to customers
            //   C      = advance already paid
            //   D      = 0 (no separate invoice — commission is baked in and
            //            billed to organizer through generate_invoice_organizer)
            //   E      = A − B − C − D = money kept from customers
            //
            // For 3125 (all 3 tickets refunded, snapshot empty):
            //   A = 0 + 357 = 357, B = 357, E = 0 ✓
            //
            // For 3254 (86 valid, 1 refunded, snapshot=14,230):
            //   A = 14,230 + 170 = 14,400, B = 170, E = 14,230 ✓
            //
            // Snapshot gross by design excludes tickets whose status flipped
            // to 'refunded', so we ADD refundDeduction to get the "ever sold"
            // figure the operator wants at 1a. E in turn stops subtracting
            // refund (it's now consumed by 1a inclusion), keeping the label
            // "E = A − B − C − D" arithmetically consistent with the value
            // rendered.
            //
            // On-top payouts and net_override payouts stay on the existing
            // path unchanged.
            $isIncluded = ($payout->commission_mode ?? 'included') !== 'added_on_top';
            if ($isIncluded && $payout->net_override === null) {
                $totals = $payout->getBreakdownTotals();
                $grossAll = ($totals['online']['gross'] ?? 0) + ($totals['pos']['gross'] ?? 0);
                $grossIncludingRefunded = $grossAll + $refundDeduction;

                $variables['payout_gross_amount'] = number_format(
                    max(0.0, $grossIncludingRefunded),
                    2
                );
                $variables['payout_amount'] = number_format(
                    max(0.0, $grossIncludingRefunded - $refundDeduction - $advanceDeduction - $refundPaidBefore),
                    2
                );
                $variables['payout_commission_amount'] = number_format(0, 2);
            }

            // Comision inclus facturat separat: E = netul salvat + comisionul nereținut
            // − avans (= transferul), A reconstruit ca E + B + C, ca formula să se închidă.
            if ($isIncluded && $payout->net_override === null && $payout->invoiced_commission_amount !== null) {
                $eAmount = max(0.0, (float) $payout->amount + $payout->invoicedCommission() - $advanceDeduction);
                $variables['payout_amount'] = number_format($eAmount, 2);
                $variables['payout_gross_amount'] = number_format(
                    $eAmount + $refundDeduction + $advanceDeduction + $refundPaidBefore,
                    2
                );
            }

            // 1b + tuple merge: for BOTH commission modes, fold refunded
            // tickets into total_tickets_sold + tickets_breakdown_label so
            // 1b matches 1a's "sold-including-refunded" total. On on_top
            // payouts 1a is already sold-including-refunded (via
            // payout_net_amount = organizerNetFromTickets + refund at line
            // 2046 above); on included payouts 1a is populated by the Fix-4
            // override above. Either way, 1b needs the same inclusion or
            // "3 sold with tuple (119lei*3)" wouldn't render on a decont
            // whose entire sale volume was later refunded.
            //
            // Skipped when net_override is set — that path has its own
            // reconciled A/E numbers and mixing in raw refund counts would
            // fight the override intent.
            if ($payout->event_id && ($refundCount ?? 0) > 0 && $payout->net_override === null) {
                $refundQ = \App\Models\MarketplaceRefundItem::query()
                    ->whereHas('refundRequest', function ($q) use ($payout) {
                        $q->whereIn('status', ['refunded', 'partially_refunded'])
                          ->where('marketplace_payout_id', $payout->id);
                    })
                    ->where('status', 'refunded')
                    ->forEvent($payout->event_id)
                    // Biletele plătite într-un decont anterior nu sunt vânzări ale acestuia.
                    ->when($payout->usesAutoRefunds() && $payout->deductedRefundItemIds(),
                        fn ($q) => $q->whereNotIn('marketplace_refund_items.id', $payout->deductedRefundItemIds()));
                $refundedTicketsForMerge = $refundQ->get();
                if ($refundedTicketsForMerge->isEmpty() && !$payout->usesAutoRefunds() && (float) ($payout->refund_amount ?? 0) > 0.01) {
                    $refundedTicketsForMerge = self::fetchLegacyPeriodRefundItems($payout);
                }

                if ($refundedTicketsForMerge->isNotEmpty()) {
                    // Merge into the priceQtyMap we tracked in parallel with
                    // breakdownParts. Same price bucket increments its qty,
                    // new prices append.
                    foreach ($refundedTicketsForMerge as $it) {
                        $price = (float) $it->face_value;
                        if ($price <= 0) continue;
                        $priceKey = number_format($price, 2, '.', '');
                        $priceQtyMap[$priceKey] = ($priceQtyMap[$priceKey] ?? 0) + 1;
                    }

                    // Rebuild tuple parts, sorted by price desc for
                    // readability (matches buildPayoutSalesBreakdownRows).
                    krsort($priceQtyMap, SORT_NUMERIC);
                    $mergedParts = [];
                    foreach ($priceQtyMap as $pk => $q) {
                        $mergedParts[] = $formatPrice((float) $pk) . 'lei*' . $q;
                    }
                    if (!empty($mergedParts)) {
                        $chunks = array_chunk($mergedParts, 5);
                        $joined = implode('<br>+ ', array_map(fn ($chunk) => implode('+', $chunk), $chunks));
                        $variables['tickets_breakdown_label'] = ' (' . $joined . ')';
                    }

                    $variables['total_tickets_sold'] = array_sum($priceQtyMap);
                }
            }
            // Sortat după număr de utilizări desc, "COD (xN)" format.
            arsort($promoCodes);
            $codeStrings = [];
            foreach ($promoCodes as $code => $count) {
                $codeStrings[] = $count > 1 ? "{$code} (x{$count})" : $code;
            }
            if ($orderHasNonCodeDiscount) {
                $codeStrings[] = 'reducere manuală';
            }
            $variables['promo_codes_used'] = !empty($codeStrings)
                ? ' — coduri: ' . implode(', ', $codeStrings)
                : '';

            // === Per-commission-rule breakdowns for section 1 + section 2 ===
            // The decont's section 1 / section 2 each render one pair of
            // rows (Xa value + Xb ticket list) per distinct commission rule
            // present in the payout. A single-rule payout outputs just
            // 1a/1b (and 2a/2b for refunds). Mixed payouts (e.g. some
            // tickets percentage-based, some fixed) get additional pairs:
            // 1a/1b + 1c/1d + 1e/1f… Letters wrap a/b → c/d → e/f → …
            //
            // The template author replaces the static 1a/1b rows with the
            // single variable {{sales_breakdown_rows}} and the static
            // 2a/2b rows with {{refund_breakdown_rows}}. Line 1 / line 2
            // become pure section headers ("Bilete vândute online" /
            // "Taxe pentru bilete returnate") — the rate label moves into
            // each Xa row so mixed payouts can show different rates
            // alongside their respective values.
            // getVariablesForContext() is static — helpers must be called
            // via self:: too. The earlier $this-> calls blew up at 1909.
            //
            // Enrich the saved breakdown with per-row discount before render.
            // GenerateAutoDeconts + a couple of legacy save paths save the
            // breakdown without the discount/net columns that
            // buildBreakdownFromSelection populates, so 1a/1c rendered as
            // gross (catalog × qty) and drifted from the payout's actual
            // collected net by exactly the discount sum. Idempotent: when
            // discount is already present (modern saves), the helper exits
            // early so existing PDFs stay bit-identical.
            $ticketBreakdown = self::enrichBreakdownWithLiveDiscount($payout, $ticketBreakdown);

            $variables['sales_breakdown_rows'] = self::buildPayoutSalesBreakdownRows($payout, $ticketBreakdown, $posTypeIdsSet, $vatAmount, $variables['payout_vat_rate'] ?? '0%', $formatPrice);
            $variables['refund_breakdown_rows'] = self::buildPayoutRefundBreakdownRows($payout, $formatPrice);

            // Preprinted tickets (physical tickets sent by courier)
            $preprintedData = $payout->payout_method['preprinted'] ?? [];
            $variables['payout_preprinted_ticket_fee'] = number_format((float) ($preprintedData['fee_per_ticket'] ?? 0), 2);
            $variables['total_preprinted_tickets'] = (int) ($preprintedData['count'] ?? 0);
            $variables['payout_preprinted_amount'] = number_format((float) ($preprintedData['total_amount'] ?? 0), 2);
            $variables['payout_preprinted_shipping_date'] = $preprintedData['shipping_date'] ?? '';
            $variables['payout_shipping_amount'] = number_format((float) ($preprintedData['shipping_cost'] ?? 0), 2);

            // Advance amount (previously settled amount)
            $variables['payout_advance_amount'] = number_format((float) ($advanceDeduction ?? ($payout->payout_method['advance_amount'] ?? 0)), 2);
            // Data si referinta avansurilor compensate pe decont (rand C).
            $advanceRows = $payout->advanceAllocations()->with('advance:id,reference,created_at,completed_at')->get()
                ->filter(fn ($a) => $a->advance !== null)
                ->sortBy(fn ($a) => $a->advance->completed_at ?? $a->advance->created_at)
                ->values();
            $variables['payout_advance_date'] = $advanceRows
                ->map(fn ($a) => \App\Support\MarketplaceTz::fmt($a->advance->completed_at ?? $a->advance->created_at, 'd.m.Y', $marketplace ?? null, fallback: ''))
                ->filter()->unique()->implode(', ');
            $variables['payout_advance_reference'] = $advanceRows->map(fn ($a) => $a->advance->reference)->filter()->implode(', ');
            $variables['payout_advance_details'] = $advanceRows
                ->map(fn ($a) => $a->advance->reference . ' / '
                    . \App\Support\MarketplaceTz::fmt($a->advance->completed_at ?? $a->advance->created_at, 'd.m.Y', $marketplace ?? null, fallback: '')
                    . ': ' . number_format((float) $a->amount, 2) . ' lei')
                ->implode('<br>');

            // Marketplace invoice preparer
            $variables['marketplace_invoice_preparer'] = $marketplace?->settings['invoice_preparer'] ?? $marketplace?->contact_name ?? '';

            // Marketplace logo - convert to base64 data URI for PDF compatibility
            // Build logo as complete <img> tag with base64 (like signature_image)
            $variables['marketplace_logo_url'] = '';
            $logoPath = $marketplace?->logo ?? null;
            $logoUrl = $marketplace?->settings['logo_url'] ?? null;
            $logoB64 = null;

            if ($logoPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($logoPath)) {
                $content = \Illuminate\Support\Facades\Storage::disk('public')->get($logoPath);
                $mime = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($logoPath) ?: 'image/png';
                if (str_contains($mime, 'webp') && function_exists('imagecreatefromwebp')) {
                    $img = @imagecreatefromwebp(\Illuminate\Support\Facades\Storage::disk('public')->path($logoPath));
                    if ($img) { ob_start(); imagepng($img); $content = ob_get_clean(); imagedestroy($img); $mime = 'image/png'; }
                }
                $logoB64 = 'data:' . $mime . ';base64,' . base64_encode($content);
            } elseif ($logoUrl) {
                try {
                    $content = @file_get_contents($logoUrl);
                    if ($content) {
                        $finfo = new \finfo(FILEINFO_MIME_TYPE);
                        $mime = $finfo->buffer($content) ?: 'image/png';
                        if (str_contains($mime, 'webp') && function_exists('imagecreatefromstring')) {
                            $img = @imagecreatefromstring($content);
                            if ($img) { ob_start(); imagepng($img); $content = ob_get_clean(); imagedestroy($img); $mime = 'image/png'; }
                        }
                        $logoB64 = 'data:' . $mime . ';base64,' . base64_encode($content);
                    }
                } catch (\Exception $e) {
                    \Log::warning('Failed to load marketplace logo', ['url' => $logoUrl, 'error' => $e->getMessage()]);
                }
            }
            $variables['marketplace_logo_url'] = $logoB64
                ? '<img src="' . $logoB64 . '" alt="' . htmlspecialchars($marketplace?->name ?? '') . '" style="max-height:44px;max-width:130px;display:block;" />'
                : '';

            // Organizer phone (ensure it's available)
            $variables['organizer_phone'] = $variables['organizer_phone'] ?? $organizer?->phone ?? $organizer?->contact_phone ?? '';
        }

        // Date/Time variables (always available)
        $now = now();
        $variables['current_day'] = $now->format('d');
        $variables['current_month'] = $now->format('m');
        $variables['current_month_name'] = match ((int) $now->format('m')) {
            1 => 'Ianuarie', 2 => 'Februarie', 3 => 'Martie', 4 => 'Aprilie',
            5 => 'Mai', 6 => 'Iunie', 7 => 'Iulie', 8 => 'August',
            9 => 'Septembrie', 10 => 'Octombrie', 11 => 'Noiembrie', 12 => 'Decembrie',
            default => $now->format('F'),
        };
        $variables['current_year'] = $now->format('Y');
        $variables['current_date'] = $now->format('d.m.Y');
        $variables['current_datetime'] = $now->format('d.m.Y H:i');

        // Filled in once the city hall registers the document (see
        // EventDocumentRegistration); a blank line to write on until then.
        $variables['document_registration_number'] = self::REGISTRATION_BLANK;
        $variables['document_registration_date'] = self::REGISTRATION_BLANK;

        return $variables;
    }

    /** What the registration variables print before the document is registered. */
    public const REGISTRATION_BLANK = '…………………';

    /**
     * Group ticket_breakdown rows by their commission rule (type + rate +
     * fixed + mode) and emit a pair of HTML rows for each group: value +
     * ticket list. Letters auto-rotate: a/b for the first group, c/d for
     * the second, e/f for the third. Templates that previously used the
     * static 1a/1b rows now just drop {{sales_breakdown_rows}} and the
     * resolver expands to the right number of rows for the payout's
     * actual mix.
     *
     * @param array<int, array<string, mixed>> $ticketBreakdown
     * @param array<int, mixed> $posTypeIdsSet
     */
    /**
     * Populate the `discount` column on each breakdown row using the live
     * SalesBreakdownService output, indexed by ticket_type_id. Only fires
     * when the saved breakdown is missing the field — when a save path
     * already populated discount/net (the modern buildBreakdownFromSelection
     * shape), the breakdown is returned untouched so existing payouts'
     * PDFs render exactly as before.
     *
     * Safe failure mode: if the Service throws (event deleted, period
     * malformed, etc.), return the breakdown unchanged. The PDF then
     * shows the same row amounts it would have without this enrichment.
     */
    private static function enrichBreakdownWithLiveDiscount(MarketplacePayout $payout, array $breakdown): array
    {
        if (empty($breakdown)) {
            return $breakdown;
        }

        // Modern breakdowns already carry per-row discount — bail.
        $firstRow = $breakdown[0] ?? [];
        if (array_key_exists('discount', $firstRow)) {
            return $breakdown;
        }

        // No event resolvable → nothing to look up against.
        $event = $payout->event;
        if (!$event) {
            return $breakdown;
        }

        try {
            $svc = app(\App\Services\Marketplace\SalesBreakdownService::class);
            $res = $svc->build(
                $event,
                $payout->period_start,
                $payout->period_end,
                excludePos: true,
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning(
                'MarketplaceTaxTemplate: discount enrichment failed; rendering breakdown without it',
                [
                    'payout_id' => $payout->id,
                    'error' => $e->getMessage(),
                ]
            );
            return $breakdown;
        }

        $discountByType = [];
        foreach (($res['per_type'] ?? []) as $row) {
            $ttId = $row['ticket_type_id'] ?? null;
            if ($ttId !== null) {
                $discountByType[(int) $ttId] = (float) ($row['discount'] ?? 0);
            }
        }

        if (empty($discountByType)) {
            return $breakdown;
        }

        foreach ($breakdown as &$row) {
            $ttId = $row['ticket_type_id'] ?? null;
            if ($ttId !== null && isset($discountByType[(int) $ttId])) {
                $row['discount'] = $discountByType[(int) $ttId];
            }
        }
        unset($row);

        return $breakdown;
    }

    private static function buildPayoutSalesBreakdownRows(MarketplacePayout $payout, array $ticketBreakdown, array $posTypeIdsSet, float $vatAmount, string $vatRateLabel, callable $formatPrice): string
    {
        // Expand each saved breakdown row by its `tiers` field when present.
        // buildBreakdownFromSelection writes one tier per distinct paid price
        // (catalog 50 + promo 40 become two tiers totaling the row's qty) so
        // the PDF can render "50lei*2+40lei*2" and the per-tier sum matches
        // the effective organizer net. Rows without tiers (legacy deconturi,
        // manual edits) emit a single tier from price × qty — same as before.
        //
        // Defensive normalize: legacy deconturi saved before the qty/tier
        // invariant was enforced may have Σ tier.qty != row qty (the operator
        // shrank qty manually without re-running the scaler). Re-scale tiers
        // to the row qty here so the rendered PDF total matches the saved
        // selection, not the stale tier sum.
        $tierRows = [];
        foreach ($ticketBreakdown as $item) {
            $tiers = $item['tiers'] ?? null;
            if (is_array($tiers) && !empty($tiers)) {
                $rowQty = (int) ($item['quantity'] ?? $item['qty'] ?? 0);
                $tierSum = 0;
                $tierQty = [];
                foreach ($tiers as $tier) {
                    $priceKey = (string) round((float) ($tier['price'] ?? 0), 2);
                    $tQty = (int) ($tier['qty'] ?? 0);
                    $tierQty[$priceKey] = ($tierQty[$priceKey] ?? 0) + $tQty;
                    $tierSum += $tQty;
                }
                if ($rowQty > 0 && $tierSum > 0 && $tierSum !== $rowQty) {
                    $tiers = \App\Models\MarketplacePayout::scaleTiers($tierQty, $tierSum, $rowQty);
                }
                foreach ($tiers as $tier) {
                    $tierRows[] = array_merge($item, [
                        'price' => (float) ($tier['price'] ?? 0),
                        'unit_price' => (float) ($tier['price'] ?? 0),
                        'qty' => (int) ($tier['qty'] ?? 0),
                        'quantity' => (int) ($tier['qty'] ?? 0),
                    ]);
                }
            } else {
                $tierRows[] = $item;
            }
        }

        // Build qty-per-ticket-type from the saved breakdown so the
        // derivation knows exactly how many tickets belong to THIS payout
        // (the period query alone would catch tickets from prior payouts
        // on the same event when they share period bounds). The derivation
        // returns one tier per distinct effective-paid-price, using only
        // the latest N tickets per type — older ones belong to earlier
        // payouts (which already took them) and are skipped.
        $qtyByType = [];
        foreach ($tierRows as $item) {
            $ttId = (int) ($item['ticket_type_id'] ?? 0);
            $qty = (int) ($item['quantity'] ?? $item['tickets'] ?? $item['qty'] ?? 0);
            if ($ttId > 0 && $qty > 0) {
                $qtyByType[$ttId] = ($qtyByType[$ttId] ?? 0) + $qty;
            }
        }
        $effectiveTiersByTtId = self::deriveEffectiveTiersFromTickets($payout, $posTypeIdsSet, $qtyByType);

        // Refund nominal allocated per commission-rule group. Each
        // refunded ticket maps to a breakdown row (by ticket_type_id),
        // which carries the rule key. The refund nominal is added back
        // into row 1a (operator's accounting convention: 1a = gross
        // sold incl. refunded, then row 2a subtracts it in the
        // template's E = A − B formula).
        // When an admin pinned net_override, the A/E totals are already
        // reconciled to it (payout_net_amount = net_override + refund; row E =
        // net_override). Adding the refund nominal back into row 1a here too
        // double-counts it — 1a rendered 6.964 while A resolved to 6.856 on
        // payout 3442 (a cross-decont refund: the 3 tickets were sold+paid in
        // decont 1, refunded in decont 2's window). Skip the add-back so the 1a
        // rows sum to the frozen breakdown net (matching A), and row 2a alone
        // carries the refund in the template's E = A − B.
        $refundAllocByGroup = $payout->net_override !== null
            ? []
            : self::allocateRefundByCommissionGroup($payout, $ticketBreakdown, $posTypeIdsSet);

        $groups = [];

        // Pass 1: row amount = face × qty − row.discount. Iterates the
        // ORIGINAL breakdown rows (not the expanded tier rows) so the
        // discount column is counted exactly once even when a row was
        // expanded into multiple tiers via the `tiers` field. The
        // previous code summed Σ(tierPrice × tierQty) which gave a
        // per-ticket-meta net that DOESN'T match the payout breakdown's
        // row discount, so 1a value drifted from organizer_net by tens
        // of lei (Cat I: 1904 instead of 1820 on payout 3052).
        foreach ($ticketBreakdown as $row) {
            $ttId = $row['ticket_type_id'] ?? null;
            if ($ttId && isset($posTypeIdsSet[$ttId])) continue;
            $catalogPrice = (float) ($row['price'] ?? $row['unit_price'] ?? 0);
            $qty = (int) ($row['quantity'] ?? $row['tickets'] ?? $row['qty'] ?? 0);
            $discount = (float) ($row['discount'] ?? 0);
            if ($qty <= 0 || $catalogPrice <= 0) continue;

            $key = self::commissionGroupKey($row);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'label' => self::commissionRateLabel($row),
                    'mode' => $row['commission_mode'] ?? null,
                    'qty' => 0,
                    'amount' => 0.0,
                    'tierMap' => [],
                ];
            }
            $groups[$key]['qty'] += $qty;
            $groups[$key]['amount'] += max(0.0, $catalogPrice * $qty - $discount);
        }

        // Pass 2: tierMap for the 1b/1d label ("60lei*87+48lei*11+...").
        // Iterates PARENT $ticketBreakdown rows (one per ticket type), NOT
        // the expanded $tierRows. Reason: when saved tiers are wrong (e.g.
        // payout 3067 Cat III had [40×5, 32×2] when correct was [40×4,
        // 32×3] — scaleTiers's proportional rounding when the operator
        // reduced qty from 10 → 7 dropped 1 discounted ticket), the old
        // tier-row loop never compared against the row's true qty, so it
        // accepted the wrong saved split as-is.
        //
        // The new loop checks derive at PARENT qty: for Cat III qty=7,
        // deriveEffectiveTiersFromTickets returns the latest 7 tickets
        // grouped by effective price → [40×4, 32×3] = 256 (matches net).
        // When derive's total equals the row qty, it wins — the saved
        // tiers (whatever they are) get overridden. When derive doesn't
        // match qty (refunded tickets, period bound edge cases), fall
        // back to the saved tiers as before.
        foreach ($ticketBreakdown as $item) {
            $ttId = $item['ticket_type_id'] ?? null;
            if ($ttId && isset($posTypeIdsSet[$ttId])) continue;
            $catalogPrice = (float) ($item['price'] ?? $item['unit_price'] ?? 0);
            $qty = (int) ($item['quantity'] ?? $item['tickets'] ?? $item['qty'] ?? 0);
            if ($qty <= 0 || $catalogPrice <= 0) continue;
            $key = self::commissionGroupKey($item);
            if (!isset($groups[$key])) continue;

            $rowTierMap = null;

            // 1. Prefer live derivation when its total exactly matches
            //    the row's qty — most accurate, uses real ticket effective
            //    prices for the latest N tickets in this payout's slice.
            if ($ttId !== null && isset($effectiveTiersByTtId[$ttId])) {
                $derivedTotal = array_sum($effectiveTiersByTtId[$ttId]);
                if ($derivedTotal === $qty) {
                    $rowTierMap = $effectiveTiersByTtId[$ttId];
                }
            }

            // 2. Fall back to the saved tiers (the breakdown row's own
            //    tiers field, scaled by Pass 1's invariant enforcement).
            //    Used when derive can't reconstruct the slice — e.g. a
            //    ticket was refunded after save, so the latest N tickets
            //    no longer match the saved qty.
            if ($rowTierMap === null) {
                $tiers = $item['tiers'] ?? null;
                if (is_array($tiers) && !empty($tiers)) {
                    $rowTierMap = [];
                    foreach ($tiers as $tier) {
                        $priceKey = (string) round((float) ($tier['price'] ?? 0), 2);
                        $rowTierMap[$priceKey] = ($rowTierMap[$priceKey] ?? 0) + (int) ($tier['qty'] ?? 0);
                    }
                }
            }

            // 3. Last fallback: single catalog tier.
            if ($rowTierMap === null) {
                $rowTierMap = [(string) round($catalogPrice, 2) => $qty];
            }

            foreach ($rowTierMap as $priceKey => $tierQty) {
                $groups[$key]['tierMap'][$priceKey] = ($groups[$key]['tierMap'][$priceKey] ?? 0) + $tierQty;
            }
        }

        // Pass 3: add refund per group → 1a = gross sold incl. refunded.
        // Template's E = A − B brings it back down to active post-discount
        // net. We also fold the refund's PER-PRICE breakdown into the
        // group's tierMap so a 5 × 56 refund shows up as +5 in the 56-tier
        // bucket (not as a value diff that reconciliation later smears
        // into the lowest-price tier — that's how payout 3055 ended up
        // with "133.33lei*3" on Cat III, which never had any refunds).
        //
        // FALLBACK: on a fully-refunded payout the ticket_breakdown snapshot
        // is empty (Pass 1 above skipped every row), so no groups pre-exist.
        // Synthesize the group from the refund's template_row (populated in
        // allocateRefundByCommissionGroup from the ticket_type meta) so the
        // decont still emits 1a/1b instead of showing an empty section 1 —
        // reported on PAY-DC3HSEDV-3125 where all 3 tickets were refunded
        // and the on_top decont template rendered without any sales row.
        foreach ($refundAllocByGroup as $key => $refundData) {
            if (!isset($groups[$key])) {
                $template = $refundData['template_row'] ?? null;
                if (!$template) continue;
                $groups[$key] = [
                    'label' => self::commissionRateLabel($template),
                    'mode' => $template['commission_mode'] ?? null,
                    'qty' => 0,
                    'amount' => 0.0,
                    'tierMap' => [],
                ];
            }
            $groups[$key]['amount'] += (float) ($refundData['amount'] ?? 0);
            $groups[$key]['qty'] += (int) ($refundData['qty'] ?? 0);
            foreach (($refundData['tiers'] ?? []) as $priceKey => $tierQty) {
                $groups[$key]['tierMap'][$priceKey] = ($groups[$key]['tierMap'][$priceKey] ?? 0) + $tierQty;
            }
        }

        if (empty($groups)) return '';

        // Pass 4: reconcile the tier label sum with the group amount.
        // Saved tiers are rounded to integer lei per ticket (e.g. 48 for
        // a 12-lei-off promo on 60-lei catalog), so the visual sum
        // "60lei*32+48lei*8" = 2304 can drift above the row's actual net
        // (2292 for that row on payout 3068) by the rounded-off lei the
        // tier set discarded. Absorb the difference into the lowest-
        // price tier so the label sums EXACTLY to the rendered 1a/1c
        // value — operator caught the 12-lei mismatch on payout 3068.
        //
        // Adjustment is bounded: only the lowest tier shifts (visually
        // rendered last by krsort below), so the dominant catalog prices
        // stay clean integers. Decimals (e.g. 46.50) only appear when
        // the data actually requires them.
        foreach ($groups as $key => &$group) {
            $tierMap = $group['tierMap'];
            if (empty($tierMap)) continue;

            $tierSum = 0.0;
            foreach ($tierMap as $priceKey => $qty) {
                $tierSum += (float) $priceKey * (int) $qty;
            }
            $diff = round((float) $group['amount'] - $tierSum, 2);
            if (abs($diff) < 0.01) continue;

            // Sort ascending to find the lowest-price tier — the one
            // that renders last after krsort and absorbs the rounding
            // loss in the most discounted bracket.
            $sortedKeys = array_keys($tierMap);
            usort($sortedKeys, fn ($a, $b) => (float) $a <=> (float) $b);
            $lowKey = $sortedKeys[0];
            $lowQty = (int) $tierMap[$lowKey];
            if ($lowQty <= 0) continue;

            $newPrice = max(0.0, (float) $lowKey + ($diff / $lowQty));
            unset($tierMap[$lowKey]);
            $newKey = (string) round($newPrice, 2);
            // Merge if the adjusted price coincides with an existing
            // tier (rare, but covers a saved-tier collision case).
            $tierMap[$newKey] = ($tierMap[$newKey] ?? 0) + $lowQty;

            $group['tierMap'] = $tierMap;
        }
        unset($group);

        // Build the per-group priceParts label from tierMap. Sorted by
        // price descending so the higher catalog tier leads the list —
        // matches the visual ordering operators expect in the PDF.
        foreach ($groups as &$gRef) {
            $gRef['priceParts'] = [];
            $tierMap = $gRef['tierMap'];
            krsort($tierMap, SORT_NUMERIC);
            foreach ($tierMap as $priceKey => $tierQty) {
                $gRef['priceParts'][] = $formatPrice((float) $priceKey) . 'lei*' . $tierQty;
            }
        }
        unset($gRef);

        $letterPairs = [['a','b'], ['c','d'], ['e','f'], ['g','h'], ['i','j']];
        $html = '';
        $idx = 0;
        foreach ($groups as $g) {
            [$valueLetter, $listLetter] = $letterPairs[$idx] ?? ['?', '?'];
            $rateLabel = $g['label'];
            $mode = $g['mode'];
            $taxNote = $rateLabel !== ''
                ? ' (taxa de ticketing ' . (in_array($mode, ['added_on_top', 'on_top'], true)
                    ? 'adăugată la prețul biletului'
                    : 'inclusă în prețul biletului') . '): ' . $rateLabel
                : '';
            $amountStr = number_format($g['amount'], 2);
            $vatStr = number_format($vatAmount, 2);
            $listLabel = !empty($g['priceParts'])
                ? ' (' . implode('+', $g['priceParts']) . ')'
                : '';

            // Pre-rendered tax-note suffix: smaller font, gray prefix,
            // red rate value — keeps the row label hierarchy obvious.
            $taxNoteHtml = self::commissionLabelHtml($rateLabel, $mode, 'sale');

            // Value row (1a / 1c / 1e ...).
            $html .= '<tr style="background:#fafafa;">'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#888; font-size:6.5pt;">1' . $valueLetter . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; padding-left:6px;">Valoare bilete v&#xe2;ndute' . $taxNoteHtml . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#555;">lei</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:right; font-weight:bold;">' . $amountStr . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#555;">' . $vatRateLabel . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:right; color:#888;">' . $vatStr . '</td>'
                . '</tr>';

            // Ticket list row (1b / 1d / 1f ...).
            $html .= '<tr style="background:#fff;">'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#888; font-size:6.5pt;">1' . $listLetter . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; padding-left:6px; font-size:6.5pt; color:#555;">Nr. bilete v&#xe2;ndute' . htmlspecialchars($listLabel, ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#555;">buc</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:right; font-weight:bold;">' . $g['qty'] . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px;"></td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px;"></td>'
                . '</tr>';

            $idx++;
        }

        return $html;
    }

    /**
     * Allocate $payout->refund_amount across the commission-rule groups
     * derived from $ticketBreakdown. Each refund item maps to a ticket
     * → ticket_type_id → breakdown row → commissionGroupKey. Pro-rated
     * per refund item count (refund_amount / count). For single-rule
     * payouts the entire refund_amount lands in one group (the common
     * case on Ambilet). Multi-rule payouts split the refund across
     * groups proportionally to refunded ticket count per group.
     *
     * @return array<string,float>  ['6%' => 280.00, ...]
     */
    private static function allocateRefundByCommissionGroup(
        MarketplacePayout $payout,
        array $ticketBreakdown,
        array $posTypeIdsSet
    ): array {
        // Rambursări automate: în rândurile 1a intră doar cele informative.
        $autoRefunds = $payout->usesAutoRefunds();
        $refundTotal = $autoRefunds ? $payout->informativeRefundTotal() : (float) ($payout->refund_amount ?? 0);
        if ($refundTotal <= 0) return [];

        // Pull `face_value` alongside `ticket_id` so the per-tier rebuild
        // below uses each refund item's REAL collected price (e.g. 56 for
        // a 70-catalog Cat I ticket sold with 20% promo), not an average.
        // Without this, the tier label was synthetic — the bucket landed
        // in whichever group key matched the parent row but with no real
        // price attached, so the reconciliation pass smeared the refund
        // value into the lowest-priced tier and produced absurd entries
        // like "133.33lei*3" (payout 3055 incident, 2026-06-17).
        $refundItems = \App\Models\MarketplaceRefundItem::whereHas(
            'refundRequest',
            fn ($q) => $q->where('marketplace_payout_id', $payout->id)
        )
            ->where('status', 'refunded')
            ->forEvent($payout->event_id)
            ->when($autoRefunds && $payout->deductedRefundItemIds(),
                fn ($q) => $q->whereNotIn('marketplace_refund_items.id', $payout->deductedRefundItemIds()))
            ->get(['id', 'ticket_id', 'face_value']);
        $itemCount = $refundItems->count();
        if ($itemCount === 0) return [];

        $ticketIds = $refundItems->pluck('ticket_id')->filter()->all();
        $ticketTypeByTicket = \App\Models\Ticket::whereIn('id', $ticketIds)
            ->pluck('ticket_type_id', 'id')
            ->toArray();

        $rowByTicketType = [];
        foreach ($ticketBreakdown as $row) {
            $ttId = (int) ($row['ticket_type_id'] ?? 0);
            if ($ttId <= 0 || isset($posTypeIdsSet[$ttId])) continue;
            $rowByTicketType[$ttId] = $row;
        }

        // Returns a per-group descriptor instead of a plain amount so the
        // caller can fold each refunded ticket back into the right tier
        // bucket. Shape: ['amount' => float, 'qty' => int, 'tiers' =>
        // [priceKey => qty], 'template_row' => array|null].
        //
        // `template_row` carries the minimal commission-rule meta needed to
        // synthesize a group when Pass-1 of buildPayoutSalesBreakdownRows
        // did NOT create it (i.e. fully-refunded payouts where the
        // ticket_breakdown snapshot is empty, so no sold-tickets loop ran).
        // Falls back to loading the ticket_type directly.
        $ttCache = [];
        $allocByGroup = [];
        foreach ($refundItems as $ri) {
            $ttId = (int) ($ticketTypeByTicket[$ri->ticket_id] ?? 0);
            if ($ttId <= 0) continue;
            $row = $rowByTicketType[$ttId] ?? null;
            if (!$row) {
                // Empty breakdown fallback: synthesize the commission-rule
                // meta from the ticket_type itself.
                $tt = $ttCache[$ttId] ?? ($ttCache[$ttId] = \App\Models\TicketType::find($ttId));
                if (!$tt) continue;
                $row = [
                    'ticket_type_id' => $ttId,
                    'commission_mode' => $tt->commission_mode,
                    'commission_rate' => $tt->commission_rate,
                    'commission_type' => $tt->commission_type,
                    'commission_fixed' => $tt->commission_fixed,
                ];
            }
            $key = self::commissionGroupKey($row);
            if (!isset($allocByGroup[$key])) {
                $allocByGroup[$key] = [
                    'amount' => 0.0,
                    'qty' => 0,
                    'tiers' => [],
                    'template_row' => $row,
                ];
            }
            $face = (float) ($ri->face_value ?? 0);
            $allocByGroup[$key]['amount'] += $face;
            $allocByGroup[$key]['qty'] += 1;
            $priceKey = (string) round($face, 2);
            $allocByGroup[$key]['tiers'][$priceKey] = ($allocByGroup[$key]['tiers'][$priceKey] ?? 0) + 1;
        }

        return $allocByGroup;
    }

    /**
     * Walk every paid+confirmed+completed ticket for this payout's event
     * (no period bound — period overlap between payouts on the same event
     * can let the same ticket fall into more than one period) and pick
     * exactly $qtyByType[ttId] of the LATEST tickets per type. The older
     * ones belong to earlier payouts on the same event, which already
     * took them.
     *
     * Per ticket effective paid price = Ticket::getEffectivePrice() which
     * reads meta.discount_amount written at checkout by CheckoutController
     * (precise per-ticket value, integer when promo is a percentage of an
     * integer catalog price). Aggregates into one tier per distinct paid
     * price → the PDF row 1b shows "70lei*18+56lei*10" instead of a
     * single averaged "67.78lei*28".
     *
     * Returns [ticket_type_id => [price_string => qty]] keyed by
     * round(price, 2). Empty when no event_id or no matching tickets.
     */
    private static function deriveEffectiveTiersFromTickets(MarketplacePayout $payout, array $posTypeIdsSet, array $qtyByType = []): array
    {
        if (!$payout->event_id || empty($qtyByType)) return [];

        // Cutoff = payout.created_at. Tickets from orders created AFTER
        // this payout can't possibly belong to it — they must go on a
        // later payout. Without this, "latest N" would silently pull in
        // future-dated orders and overstate the discount.
        $cutoff = $payout->created_at;

        $tickets = \App\Models\Ticket::with(['ticketType:id,price_cents,sale_price_cents', 'order:id,discount_amount,subtotal,created_at'])
            ->whereHas('ticketType', fn ($qq) => $qq->where('event_id', $payout->event_id)->whereRaw(\App\Support\TestPos::notTypeSql('ticket_types')))
            ->whereIn('ticket_type_id', array_keys($qtyByType))
            ->whereIn('status', ['valid', 'used'])
            ->whereHas('order', function ($qq) use ($cutoff) {
                $qq->whereIn('status', ['paid', 'confirmed', 'completed'])
                    ->where('source', '!=', 'external_import')
                    ->whereNotIn('source', \App\Services\Marketplace\SalesBreakdownService::POS_SOURCES)
                    ->whereNotIn('source', \App\Support\TestPos::ORDER_SOURCES);
                if ($cutoff) {
                    $qq->where('created_at', '<=', $cutoff);
                }
            })
            ->get(['id', 'ticket_type_id', 'order_id', 'price', 'meta', 'status']);

        if ($tickets->isEmpty()) return [];

        // Sort once globally by order created_at then ticket id (DESC)
        // so taking head N gives the latest tickets — which are this
        // payout's slice when earlier payouts on the same event already
        // took the oldest. orderBy via the JOIN would require a join in
        // the original query; sorting on the collection is cheaper and
        // keeps the query simple.
        $tickets = $tickets->sortByDesc(function ($t) {
            return [$t->order?->created_at?->timestamp ?? 0, $t->id];
        });

        $tiers = [];
        $byType = $tickets->groupBy('ticket_type_id');
        foreach ($byType as $ttId => $typeTickets) {
            $ttId = (int) $ttId;
            if ($ttId <= 0) continue;
            if (isset($posTypeIdsSet[$ttId])) continue;

            $needed = (int) ($qtyByType[$ttId] ?? 0);
            if ($needed <= 0) continue;

            // Take only the latest `needed` tickets — anything earlier
            // belongs to a prior payout on this event.
            $picked = $typeTickets->take($needed);
            foreach ($picked as $t) {
                $effective = $t->getEffectivePrice();
                if ($effective <= 0) continue; // skip invitations / comp tickets
                $priceKey = (string) round($effective, 2);
                $tiers[$ttId][$priceKey] = ($tiers[$ttId][$priceKey] ?? 0) + 1;
            }
        }

        return $tiers;
    }

    /**
     * Render the "(taxa de ticketing …): N%" suffix as inline HTML so
     * the prefix sits in a smaller, gray inline-block and the rate
     * itself is bold + red. Empty when there's no rate.
     */
    /**
     * Loturi de coduri ale evenimentului, indexate după cheia fiscală (LOT-{id})
     * = discount_code al rândului 'coupon_batch' din EventTicketTypePromoSeries.
     */
    private static function couponBatchesByKey(?\App\Models\Event $event): \Illuminate\Support\Collection
    {
        if (!$event || !\App\Models\Coupon\CouponCodeBatch::enabled()) {
            return collect();
        }

        try {
            return \App\Models\Coupon\CouponCodeBatch::query()
                ->whereIn('ticket_type_id', $event->ticketTypes->pluck('id'))
                ->get()
                ->keyBy(fn ($b) => \App\Models\Coupon\CouponCodeBatch::keyFor((int) $b->id));
        } catch (\Throwable $e) {
            return collect();
        }
    }

    public const DECONT_TYPES = ['decont', 'decont_ontop', 'decont_inclus'];

    /**
     * Modul de comision al evenimentului, cum îl alege și decontul din payout
     * (MarketplacePayoutObserver): dacă măcar un tip de bilet are comision
     * peste preț → 'added_on_top', altfel 'included'.
     */
    public static function eventCommissionMode(\App\Models\Event $event): string
    {
        $defaultRate = (float) ($event->commission_rate
            ?? $event->marketplaceOrganizer?->commission_rate
            ?? $event->marketplaceClient?->commission_rate
            ?? 5);
        $defaultMode = $event->commission_mode
            ?? $event->marketplaceOrganizer?->default_commission_mode
            ?? $event->marketplaceClient?->commission_mode
            ?? 'included';

        foreach ($event->ticketTypes as $tt) {
            if ($tt->isTestPos()) {
                continue;
            }
            if (($tt->getEffectiveCommission($defaultRate, $defaultMode)['mode'] ?? null) === 'added_on_top') {
                return 'added_on_top';
            }
        }

        return $defaultMode === 'added_on_top' ? 'added_on_top' : 'included';
    }

    /**
     * Din șabloanele de decont (decont / decont_ontop / decont_inclus) păstrează
     * unul singur, cel potrivit modului de comision al evenimentului, afișat
     * „Decont”. Restul șabloanelor rămân neatinse.
     */
    public static function collapseDecontTemplates(\App\Models\Event $event, \Illuminate\Support\Collection $templates): \Illuminate\Support\Collection
    {
        $deconts = $templates->filter(fn ($t) => in_array($t->type, self::DECONT_TYPES, true));
        if ($deconts->isEmpty()) {
            return $templates;
        }

        $wanted = static::eventCommissionMode($event) === 'added_on_top' ? 'decont_ontop' : 'decont_inclus';
        $chosen = $deconts->firstWhere('type', $wanted)
            ?? $deconts->firstWhere('type', 'decont')
            ?? $deconts->first();
        $chosen->name = 'Decont';

        return $templates
            ->reject(fn ($t) => in_array($t->type, self::DECONT_TYPES, true) && $t->id !== $chosen->id)
            ->values();
    }

    /** @var array<int, float> */
    private static array $fiscalPriceCache = [];

    /**
     * Prețul unitar declarat în cerere / PV distrugere pentru un tip de bilet.
     *
     * display_price nu e de încredere după ce o reducere s-a terminat:
     * ticket-types:expire-sales șterge sale_price_cents, așa că un tip vândut
     * doar la 85 apare apoi la prețul întreg (120). Regula:
     *  - reducere activă acum → prețul redus;
     *  - tipul încă se vinde (status active, fără active_until trecut) → prețul curent;
     *  - tipul nu se mai vinde → prețul cu care s-a vândut ultimul bilet real
     *    (tickets.price, înaintea codurilor de reducere); dacă nu s-a vândut
     *    nimic, ultima reducere păstrată în meta.ended_sales, apoi prețul curent.
     */
    public static function fiscalUnitPrice(TicketType $tt): float
    {
        $id = (int) $tt->id;
        if (isset(self::$fiscalPriceCache[$id])) {
            return self::$fiscalPriceCache[$id];
        }

        $catalog = (float) ($tt->display_price ?? 0);
        $price = $catalog;

        $stillOnSale = $tt->status === 'active'
            && (empty($tt->active_until) || \Carbon\Carbon::parse($tt->active_until)->isFuture());

        if (!$tt->getEffectiveSalePriceCents() && !$stillOnSale && $id > 0) {
            try {
                $lastSold = \App\Models\Ticket::where('ticket_type_id', $id)
                    ->whereIn('status', ['valid', 'used'])
                    ->where('price', '>', 0)
                    ->whereHas('order', fn ($q) => $q
                        ->whereIn('status', \App\Services\Marketplace\SalesBreakdownService::PAID_ORDER_STATUSES)
                        ->whereNotIn('source', array_merge(['external_import', 'pass_redemption', 'test_order'], \App\Support\TestPos::ORDER_SOURCES)))
                    ->orderByDesc('id')
                    ->value('price');
                if ($lastSold !== null && (float) $lastSold > 0) {
                    $price = (float) $lastSold;
                } elseif ($endedSale = $tt->lastEndedSale()) {
                    // Nimic vândut: tipul a fost oferit ultima dată la
                    // prețul redus păstrat de expire-sales.
                    $price = (int) $endedSale['sale_price_cents'] / 100;
                }
            } catch (\Throwable $e) {
                // rămâne prețul curent
            }
        }

        return self::$fiscalPriceCache[$id] = $price;
    }

    /** Prețul redus al unui bilet din lot — toate codurile lotului au aceeași reducere. */
    private static function couponBatchUnitPrice(?\App\Models\Coupon\CouponCodeBatch $batch, float $basePrice): float
    {
        $settings = $batch?->settings ?? [];
        $value = (float) ($settings['discount_value'] ?? 0);
        $price = match ($settings['discount_type'] ?? null) {
            'percentage' => $basePrice - ($basePrice * $value / 100),
            'fixed_amount' => $basePrice - $value,
            default => $basePrice,
        };
        if (($settings['discount_type'] ?? null) === 'percentage' && !empty($settings['max_discount_amount'])) {
            $price = max($price, $basePrice - (float) $settings['max_discount_amount']);
        }

        return max(0.0, $price);
    }

    private static function commissionLabelHtml(string $rateLabel, ?string $mode, string $context = 'sale'): string
    {
        if ($rateLabel === '') return '';
        $modeText = in_array($mode, ['added_on_top', 'on_top'], true)
            ? 'adăugată la prețul biletului'
            : 'inclusă în prețul biletului';
        $prefix = '(taxa de ticketing ' . $modeText . '): ';
        return ' <span style="font-size:6pt; color:#777;">'
            . htmlspecialchars($prefix, ENT_QUOTES, 'UTF-8')
            . '<strong style="color:#c0392b;">' . htmlspecialchars($rateLabel, ENT_QUOTES, 'UTF-8') . '</strong>'
            . '</span>';
    }

    /**
     * Legacy fallback for refund items on a payout where refund_requests
     * were never linked via marketplace_payout_id. Scoped by:
     *   - ticket.event_id = payout.event_id
     *   - ri.status = 'refunded'
     *   - ri.updated_at within [payout.period_start, payout.period_end]
     * Safe from double-counting across payouts because payout periods for
     * the same event are disjoint by design.
     */
    private static function fetchLegacyPeriodRefundItems(MarketplacePayout $payout)
    {
        if (!$payout->event_id) return collect();

        $q = \App\Models\MarketplaceRefundItem::query()
            ->where('status', 'refunded')
            ->whereHas('ticket.ticketType', function ($ttq) use ($payout) {
                $ttq->where('event_id', $payout->event_id);
            });

        if ($payout->period_start) {
            $q->where('updated_at', '>=', $payout->period_start);
        }
        if ($payout->period_end) {
            // period_end is a date; include the whole day.
            $q->where('updated_at', '<=', $payout->period_end->copy()->endOfDay());
        }

        return $q->with('ticketType:id,name,commission_type,commission_rate,commission_fixed,commission_mode')->get();
    }

    /**
     * Same idea as buildPayoutSalesBreakdownRows but for refunded tickets,
     * pulling rules from each refund item's ticket type. Returns 2a/2b
     * (and optional 2c/2d, 2e/2f...) HTML, or empty string when nothing
     * was refunded.
     */
    private static function buildPayoutRefundBreakdownRows(MarketplacePayout $payout, callable $formatPrice): string
    {
        if (!$payout->event_id) return '';

        // Same scoping logic as the aggregate vars (total_tickets_refunded
        // etc.): only refunds explicitly assigned to THIS payout via
        // refund_request.marketplace_payout_id. Without it the same refund
        // showed on every later payout for the same event.
        $items = \App\Models\MarketplaceRefundItem::query()
            ->whereHas('refundRequest', function ($q) use ($payout) {
                $q->whereIn('status', ['refunded', 'partially_refunded'])
                  ->where('marketplace_payout_id', $payout->id);
            })
            ->where('status', 'refunded')
            ->forEvent($payout->event_id)
            ->with('ticketType:id,name,commission_type,commission_rate,commission_fixed,commission_mode')
            ->get();

        // Legacy fallback: when refund_requests aren't linked to this payout
        // via marketplace_payout_id but payout.refund_amount is populated,
        // pull refund_items scoped by event_id + period bounds. Same guard as
        // the aggregate refund vars above so both surfaces stay consistent.
        if ($items->isEmpty() && (float) ($payout->refund_amount ?? 0) > 0.01) {
            $items = self::fetchLegacyPeriodRefundItems($payout);
        }

        if ($items->isEmpty()) return '';

        $groups = [];
        foreach ($items as $it) {
            $tt = $it->ticketType;
            // Build the same shape commissionGroupKey/Label expects.
            $proxy = [
                'commission_type' => $tt?->commission_type,
                'commission_rate' => $tt?->commission_rate !== null ? (float) $tt->commission_rate : null,
                'commission_fixed' => $tt?->commission_fixed !== null ? (float) $tt->commission_fixed : null,
                'commission_mode' => $tt?->commission_mode,
            ];
            $key = self::commissionGroupKey($proxy);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'label' => self::commissionRateLabel($proxy),
                    'mode' => $tt?->commission_mode,
                    'items' => [],
                ];
            }
            $groups[$key]['items'][] = $it;
        }

        $letterPairs = [['a','b'], ['c','d'], ['e','f'], ['g','h'], ['i','j']];
        $html = '';
        $idx = 0;
        foreach ($groups as $g) {
            [$valueLetter, $listLetter] = $letterPairs[$idx] ?? ['?', '?'];
            $rateLabel = $g['label'];
            $mode = $g['mode'];
            $taxNoteHtml = self::commissionLabelHtml($rateLabel, $mode, 'refund');

            $totalFace = 0.0;
            $qty = 0;
            $byPrice = [];
            foreach ($g['items'] as $it) {
                $face = (float) $it->face_value;
                $totalFace += $face;
                $qty++;
                $bucketKey = number_format($face, 2, '.', '');
                $byPrice[$bucketKey] = ($byPrice[$bucketKey] ?? 0) + 1;
            }
            $priceParts = [];
            foreach ($byPrice as $price => $count) {
                $priceParts[] = $formatPrice((float) $price) . 'lei*' . $count;
            }
            $listLabel = !empty($priceParts) ? ' (' . implode('+', $priceParts) . ')' : '';
            $amountStr = number_format($totalFace, 2);

            // 2a mirrors 1a styling (default label font, smaller red rate
            // suffix), 2b mirrors 1b (6.5pt gray label). The previous cut
            // diverged on both rows.
            $html .= '<tr style="background:#fafafa;">'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#888; font-size:6.5pt;">2' . $valueLetter . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; padding-left:6px;">Valoarea total&#x103; a biletelor returnate' . $taxNoteHtml . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#555;">lei</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:right; font-weight:bold;">' . $amountStr . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#555;">0.00</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:right; color:#888;">0.00</td>'
                . '</tr>';

            $html .= '<tr style="background:#fff;">'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#888; font-size:6.5pt;">2' . $listLetter . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; padding-left:6px; font-size:6.5pt; color:#555;">Nr. bilete returnate' . htmlspecialchars($listLabel, ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:center; color:#555;">buc</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px; text-align:right; font-weight:bold;">' . $qty . '</td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px;"></td>'
                . '<td style="border:1px solid #ddd; padding:2px 5px;"></td>'
                . '</tr>';

            $idx++;
        }

        return $html;
    }

    private static function commissionGroupKey(array|object $item): string
    {
        $a = is_object($item) ? (array) $item : $item;
        return implode('|', [
            $a['commission_type'] ?? '',
            $a['commission_rate'] ?? '',
            $a['commission_fixed'] ?? '',
            $a['commission_mode'] ?? '',
        ]);
    }

    private static function commissionRateLabel(array|object $item): string
    {
        $a = is_object($item) ? (array) $item : $item;
        $type = $a['commission_type'] ?? null;
        $rate = $a['commission_rate'] ?? null;
        $fixed = $a['commission_fixed'] ?? null;

        return match (true) {
            $type === 'percentage' && $rate !== null => $rate . '%',
            $type === 'fixed' && $fixed !== null => number_format((float) $fixed, 2) . ' lei',
            $type === 'both' && ($rate !== null || $fixed !== null) => trim(
                ($rate !== null ? $rate . '%' : '')
                . ($rate !== null && $fixed !== null ? ' + ' : '')
                . ($fixed !== null ? number_format((float) $fixed, 2) . ' lei' : '')
            ),
            // Legacy snapshots without commission_type fall back to rate-only.
            $rate !== null => $rate . '%',
            default => '',
        };
    }

    /**
     * Get invoice-specific variables from an Invoice model
     */
    public static function getInvoiceVariables(Invoice $invoice): array
    {
        $meta = $invoice->meta ?? [];
        $issuer = $meta['issuer'] ?? [];
        $client = $meta['client'] ?? [];
        $items = $meta['items'] ?? [];
        $currency = $invoice->currency ?? 'RON';

        // Build items HTML rows
        $itemsRows = '';
        $nr = 0;
        foreach ($items as $item) {
            $nr++;
            $itemsRows .= '<tr>';
            $itemsRows .= '<td style="border:1px solid #000;padding:6px;text-align:center;">' . $nr . '</td>';
            $itemsRows .= '<td style="border:1px solid #000;padding:6px;">' . e($item['description'] ?? '') . '</td>';
            $itemsRows .= '<td style="border:1px solid #000;padding:6px;text-align:center;">buc</td>';
            $itemsRows .= '<td style="border:1px solid #000;padding:6px;text-align:right;">' . ($item['quantity'] ?? 0) . '</td>';
            $itemsRows .= '<td style="border:1px solid #000;padding:6px;text-align:right;">' . number_format($item['price'] ?? 0, 2) . '</td>';
            $itemsRows .= '<td style="border:1px solid #000;padding:6px;text-align:right;">' . number_format($item['total'] ?? 0, 2) . '</td>';
            $itemsRows .= '</tr>';
        }

        $statusLabel = $invoice->status === 'paid' ? 'Achitată' : 'Neachitată';

        // Period
        $period = '';
        if ($invoice->period_start) {
            $period = $invoice->period_start->translatedFormat('F Y');
        }

        return [
            'invoice_number' => $invoice->number ?? '',
            'invoice_issue_date' => $invoice->issue_date?->format('d.m.Y') ?? '',
            'invoice_due_date' => $invoice->due_date?->format('d.m.Y') ?? '',
            'invoice_period' => $period,
            'invoice_currency' => $currency,
            'invoice_subtotal' => number_format($invoice->subtotal ?? 0, 2),
            'invoice_vat_rate' => $invoice->vat_rate ?? 0,
            'invoice_vat_amount' => number_format($invoice->vat_amount ?? 0, 2),
            'invoice_total' => number_format($invoice->amount ?? 0, 2),
            'invoice_status' => $statusLabel,
            'invoice_items_rows' => $itemsRows,
            'invoice_commission_rate' => $meta['commission_rate'] ?? '',
            'invoice_order_count' => $meta['order_count'] ?? 0,
            'invoice_total_sales' => number_format($meta['total_sales'] ?? 0, 2),
            'issuer_name' => $issuer['name'] ?? '',
            'issuer_cui' => $issuer['cui'] ?? '',
            'issuer_reg_com' => $issuer['reg_com'] ?? '',
            'issuer_address' => $issuer['address'] ?? '',
            'issuer_bank_name' => $issuer['bank_name'] ?? '',
            'issuer_iban' => $issuer['iban'] ?? '',
            'issuer_email' => $issuer['email'] ?? '',
            'issuer_phone' => $issuer['phone'] ?? '',
            'issuer_website' => $issuer['website'] ?? '',
            'issuer_vat_payer' => !empty($issuer['vat_payer']) ? 'Plătitor TVA' : 'Neplătitor TVA',
            'client_name' => $client['name'] ?? '',
            'client_cui' => $client['cui'] ?? '',
            'client_reg_com' => $client['reg_com'] ?? '',
            'client_address' => $client['address'] ?? '',
            // Labels for PJ vs PF — snapshot into invoice.meta.client.is_pf
            // by MarketplacePayout::organizerInvoiceParty. Use these in the
            // invoice template instead of hardcoded "C.I.F." / "Reg. Com."
            // so a PF client's invoice renders "CNP" / "Serie & nr buletin".
            'client_tax_id_label' => !empty($client['is_pf']) ? 'CNP' : 'C.I.F.',
            'client_registration_label' => !empty($client['is_pf']) ? 'Serie & nr buletin' : 'Reg. Com. Nr.',
        ];
    }

    /**
     * Get flat list of all available variables
     */
    public static function getAllVariables(): array
    {
        $all = [];
        foreach (self::TEMPLATE_VARIABLES as $section => $variables) {
            foreach ($variables as $key => $label) {
                $all[$key] = $label;
            }
        }
        return $all;
    }
}
