package com.tixello.widget

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.view.LayoutInflater
import android.view.View
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

/**
 * Ecranul principal: aceleasi cifre ca widget-urile, pe perioade (Azi, Luna,
 * Total), cu graficul pe ore si ultimele comisioane.
 *
 * Cat e deschis, se sincronizeaza singur la 30 de secunde, fara alerte —
 * te uiti oricum la ecran.
 */
class MainActivity : AppCompatActivity() {

    private var period = PeriodKey.TODAY
    private var showAllCommissions = false
    private var syncing = false

    private val handler = Handler(Looper.getMainLooper())
    private val ticker = object : Runnable {
        override fun run() {
            renderStatus()
            if (System.currentTimeMillis() - syncedAt > AUTO_SYNC_MS) syncNow()
            handler.postDelayed(this, TICK_MS)
        }
    }

    private val notificationPermission = registerForActivityResult(
        ActivityResultContracts.RequestPermission()
    ) { }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        period = PeriodKey.from(savedInstanceState?.getString(STATE_PERIOD))
        showAllCommissions = savedInstanceState?.getBoolean(STATE_ALL) ?: false

        findViewById<View>(R.id.button_settings).setOnClickListener { openSettings() }
        findViewById<View>(R.id.status_chip).setOnClickListener { syncNow() }
        findViewById<View>(R.id.button_all).setOnClickListener {
            showAllCommissions = !showAllCommissions
            render()
        }

        mapOf(
            R.id.seg_today to PeriodKey.TODAY,
            R.id.seg_month to PeriodKey.MONTH,
            R.id.seg_total to PeriodKey.TOTAL
        ).forEach { (id, key) ->
            findViewById<View>(id).setOnClickListener {
                period = key
                render()
            }
        }

        Notifier.ensureChannels(this)

        /* Prima deschidere, fara server si token: direct in setari. */
        if (!isConfigured() && savedInstanceState == null) {
            openSettings()
        } else {
            requestNotificationPermissionIfNeeded()
        }
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        outState.putString(STATE_PERIOD, period.id)
        outState.putBoolean(STATE_ALL, showAllCommissions)
    }

    override fun onResume() {
        super.onResume()
        render()
        handler.post(ticker)
    }

    override fun onPause() {
        handler.removeCallbacks(ticker)
        super.onPause()
    }

    private fun openSettings() {
        startActivity(Intent(this, SetupActivity::class.java))
    }

    private fun syncNow() {
        if (syncing || !isConfigured()) return
        syncing = true

        lifecycleScope.launch {
            withContext(Dispatchers.IO) { SyncEngine.sync(this@MainActivity, allowAlerts = false) }
            syncing = false
            render()
        }
    }

    /* ------------------------------------------------------------------ */

    private fun render() {
        renderStatus()
        renderTabs()

        val snapshot = cachedSnapshot()
        val error = findViewById<TextView>(R.id.text_error)
        val lastError = lastError

        error.visibility = if (lastError != null) View.VISIBLE else View.GONE
        error.text = lastError?.let { getString(R.string.setup_check_failed, it) }

        if (snapshot == null) {
            renderEmpty()
            return
        }

        val v2 = snapshot.v2
        val p = v2?.period(period)
        val currency = snapshot.currency

        renderHero(snapshot, p, v2?.hourly)
        renderCompare(p, currency)
        renderTiles(snapshot, p, v2?.events)
        renderCommissions(snapshot)
    }

    private fun renderStatus() {
        val text = findViewById<TextView>(R.id.status_text)
        val dot = findViewById<ImageView>(R.id.status_dot)

        when {
            !isConfigured() -> {
                text.text = getString(R.string.app_not_configured)
                dot.setImageResource(R.drawable.dot_dim)
            }
            syncing -> {
                text.text = getString(R.string.setup_syncing)
                dot.setImageResource(R.drawable.dot_gold)
            }
            else -> {
                val ago = Format.relativeTime(syncedAt)
                text.text = getString(if (serviceEnabled) R.string.app_tracking_on else R.string.app_tracking_off, ago)
                dot.setImageResource(
                    if (lastError != null || !serviceEnabled) R.drawable.dot_dim else R.drawable.dot_green
                )
            }
        }
    }

    private fun renderTabs() {
        listOf(
            R.id.seg_today to PeriodKey.TODAY,
            R.id.seg_month to PeriodKey.MONTH,
            R.id.seg_total to PeriodKey.TOTAL
        ).forEach { (id, key) ->
            val view = findViewById<TextView>(id)
            val selected = key == period
            view.setBackgroundResource(if (selected) R.drawable.bg_seg_selected else 0)
            view.setTextColor(color(if (selected) R.color.widget_text else R.color.widget_muted))
            view.isSelected = selected
        }
    }

    private fun renderEmpty() {
        setText(R.id.hero_label, getString(R.string.app_revenue_today))
        setText(R.id.hero_value, "—")
        setText(R.id.hero_delta, getString(R.string.widget_not_synced))
        listOf(R.id.br_tickets, R.id.br_services, R.id.br_one_time).forEach { setText(it, "—") }
        findViewById<View>(R.id.chart_box).visibility = View.GONE
        findViewById<View>(R.id.compare_card).visibility = View.GONE
        for (n in 1..4) {
            setText(tileId(n, 0), listOf("Vânzări", "Bilete", "Clienți", "Evenimente active")[n - 1])
            setText(tileId(n, 1), "—")
            setText(tileId(n, 2), "")
        }
        findViewById<LinearLayout>(R.id.comm_list).removeAllViews()
        findViewById<TextView>(R.id.comm_empty).apply {
            visibility = View.VISIBLE
            text = getString(R.string.widget_not_synced)
        }
    }

    private fun renderHero(snapshot: Snapshot, p: Period?, hourly: Hourly?) {
        val currency = snapshot.currency

        setText(
            R.id.hero_label,
            when (period) {
                PeriodKey.TODAY -> getString(R.string.app_revenue_today)
                PeriodKey.MONTH -> getString(R.string.app_revenue_period, p?.label ?: "luna")
                PeriodKey.TOTAL -> getString(R.string.app_revenue_total)
            }
        )

        val revenue = p?.current?.revenue ?: when (period) {
            PeriodKey.TODAY -> snapshot.revenueToday
            PeriodKey.MONTH -> snapshot.monthlyCurrent?.revenue ?: 0.0
            PeriodKey.TOTAL -> snapshot.revenueTotal
        }
        setText(R.id.hero_value, Format.whole(revenue, currency))

        val delta = findViewById<TextView>(R.id.hero_delta)
        val prev = p?.previous
        if (p != null && prev != null) {
            delta.text = "${Format.arrowPct(p.current.revenue, prev.revenue)} față de ${p.compareLabel.orEmpty()}"
            delta.setTextColor(
                color(if (Format.isDrop(p.current.revenue, prev.revenue)) R.color.widget_negative else R.color.widget_accent)
            )
        } else {
            delta.text = if (period == PeriodKey.TOTAL) getString(R.string.widget_since_start_short) else ""
            delta.setTextColor(color(R.color.widget_muted))
        }

        val c = p?.current
        setText(R.id.br_tickets, c?.let { Format.whole(it.revenueTickets, currency) } ?: "—")
        setText(R.id.br_services, c?.let { Format.whole(it.revenueServices, currency) } ?: "—")
        setText(R.id.br_one_time, c?.let { Format.whole(it.revenueOneTime, currency) } ?: "—")

        val chartBox = findViewById<View>(R.id.chart_box)
        if (period == PeriodKey.TODAY && hourly != null) {
            chartBox.visibility = View.VISIBLE
            findViewById<ImageView>(R.id.chart).setImageBitmap(ChartRenderer.hourlyBars(this, hourly, 340, 64))
        } else {
            chartBox.visibility = View.GONE
        }
    }

    /** Tabelul de comparatie, doar la Luna. */
    private fun renderCompare(p: Period?, currency: String) {
        val card = findViewById<View>(R.id.compare_card)
        val prev = p?.previous

        if (period != PeriodKey.MONTH || p == null || prev == null) {
            card.visibility = View.GONE
            return
        }

        card.visibility = View.VISIBLE
        setText(R.id.compare_title, getString(R.string.app_compare_title, p.label, p.compareLabel.orEmpty()))
        setText(R.id.compare_head_cur, p.label.substringAfterLast(' '))
        setText(R.id.compare_head_prev, p.compareLabel.orEmpty().substringAfterLast(' '))

        val c = p.current
        val rows = listOf(
            Triple("Vânzări", c.sales to prev.sales, true),
            Triple("Bilete", c.tickets.toDouble() to prev.tickets.toDouble(), false),
            Triple("Comenzi", c.orders.toDouble() to prev.orders.toDouble(), false),
            Triple("Clienți noi", c.customers.toDouble() to prev.customers.toDouble(), false),
            Triple("Servicii", c.revenueServices to prev.revenueServices, true)
        )

        rows.forEachIndexed { i, (label, values, money) ->
            val (cur, old) = values
            val fmt: (Double) -> String = if (money) { v -> Format.whole(v, currency) } else { v -> Format.count(v.toLong()) }
            val ids = COMPARE_IDS[i]

            setText(ids[0], label)
            setText(ids[1], fmt(cur))
            setText(ids[2], fmt(old))
            findViewById<TextView>(ids[3]).apply {
                text = Format.signedPct(cur, old)
                setTextColor(color(if (Format.isDrop(cur, old)) R.color.widget_negative else R.color.widget_accent))
            }
        }
    }

    private fun renderTiles(snapshot: Snapshot, p: Period?, events: EventsInfo?) {
        val currency = snapshot.currency
        val c = p?.current
        val signed = period != PeriodKey.TOTAL

        setText(tileId(1, 0), getString(R.string.widget_sales))
        setText(tileId(1, 1), c?.let { Format.whole(it.sales, currency) } ?: "—")
        setText(tileId(1, 2), c?.let { getString(R.string.app_orders, Format.count(it.orders)) } ?: "")

        setText(tileId(2, 0), getString(R.string.widget_tickets))
        setText(tileId(2, 1), c?.let { Format.countFor(it.tickets, signed) } ?: "—")
        setText(
            tileId(2, 2),
            if (signed) getString(R.string.app_in_total, Format.count(snapshot.ticketsTotal))
            else getString(R.string.app_tickets_total_hint)
        )

        setText(tileId(3, 0), getString(if (signed) R.string.app_customers_new else R.string.app_customers))
        setText(tileId(3, 1), c?.let { Format.countFor(it.customers, signed) } ?: "—")
        setText(
            tileId(3, 2),
            if (signed) getString(R.string.app_in_total, Format.count(snapshot.customersTotal))
            else getString(R.string.app_customers_total_hint)
        )

        setText(tileId(4, 0), getString(R.string.app_events_active))
        setText(tileId(4, 1), events?.let { Format.count(it.active) } ?: "—")
        setText(tileId(4, 2), events?.let { getString(R.string.app_new_today, Format.count(it.newToday)) } ?: "")
    }

    private fun renderCommissions(snapshot: Snapshot) {
        val list = findViewById<LinearLayout>(R.id.comm_list)
        val empty = findViewById<TextView>(R.id.comm_empty)
        val all = findViewById<TextView>(R.id.button_all)
        val items = snapshot.commissions

        list.removeAllViews()
        empty.visibility = if (items.isEmpty()) View.VISIBLE else View.GONE
        empty.text = getString(R.string.widget_no_commissions)
        all.visibility = if (items.size > COLLAPSED) View.VISIBLE else View.GONE
        all.text = getString(if (showAllCommissions) R.string.app_less else R.string.app_all)

        val inflater = LayoutInflater.from(this)
        items.take(if (showAllCommissions) items.size else COLLAPSED).forEach { commission ->
            val row = inflater.inflate(R.layout.item_commission, list, false)
            row.findViewById<TextView>(R.id.item_event).text = commission.event
            row.findViewById<TextView>(R.id.item_meta).text =
                com.tixello.widget.widget.WidgetRenderer.metaLine(commission, withBase = true)
            row.findViewById<TextView>(R.id.item_amount).text =
                Format.plusCents(commission.displayAmount, commission.displayCurrency)
            list.addView(row)
        }
    }

    /* ------------------------------------------------------------------ */

    private fun tileId(n: Int, part: Int): Int = TILE_IDS[n - 1][part]

    private fun setText(id: Int, text: CharSequence) {
        findViewById<TextView>(id).text = text
    }

    private fun color(id: Int): Int = ContextCompat.getColor(this, id)

    private fun requestNotificationPermissionIfNeeded() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.TIRAMISU) return

        val granted = ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) ==
            PackageManager.PERMISSION_GRANTED

        if (!granted) notificationPermission.launch(Manifest.permission.POST_NOTIFICATIONS)
    }

    companion object {
        private const val STATE_PERIOD = "period"
        private const val STATE_ALL = "all_commissions"
        private const val TICK_MS = 5_000L
        private const val AUTO_SYNC_MS = 30_000L
        private const val COLLAPSED = 3

        private val TILE_IDS = listOf(
            listOf(R.id.t1_label, R.id.t1_value, R.id.t1_sub),
            listOf(R.id.t2_label, R.id.t2_value, R.id.t2_sub),
            listOf(R.id.t3_label, R.id.t3_value, R.id.t3_sub),
            listOf(R.id.t4_label, R.id.t4_value, R.id.t4_sub)
        )

        private val COMPARE_IDS = listOf(
            listOf(R.id.m1_label, R.id.m1_cur, R.id.m1_prev, R.id.m1_delta),
            listOf(R.id.m2_label, R.id.m2_cur, R.id.m2_prev, R.id.m2_delta),
            listOf(R.id.m3_label, R.id.m3_cur, R.id.m3_prev, R.id.m3_delta),
            listOf(R.id.m4_label, R.id.m4_cur, R.id.m4_prev, R.id.m4_delta),
            listOf(R.id.m5_label, R.id.m5_cur, R.id.m5_prev, R.id.m5_delta)
        )
    }
}
