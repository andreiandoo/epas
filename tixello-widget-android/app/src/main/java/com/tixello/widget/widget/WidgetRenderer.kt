package com.tixello.widget.widget

import android.app.PendingIntent
import android.appwidget.AppWidgetManager
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.util.SizeF
import android.view.View
import android.widget.RemoteViews
import androidx.core.content.ContextCompat
import com.tixello.widget.ChartRenderer
import com.tixello.widget.Commission
import com.tixello.widget.Format
import com.tixello.widget.MainActivity
import com.tixello.widget.Period
import com.tixello.widget.PeriodKey
import com.tixello.widget.R
import com.tixello.widget.Snapshot
import com.tixello.widget.cachedSnapshot
import com.tixello.widget.isConfigured
import com.tixello.widget.lastError
import com.tixello.widget.syncedAt
import com.tixello.widget.widgetPeriod

/**
 * Deseneaza toate widget-urile din ultimul snapshot salvat.
 *
 * Widget-ul nu face niciodata retea: citeste ce a lasat ultima sincronizare.
 * Asa ramane instantaneu la redesenare (rotire, schimbare de tema) si nu
 * consuma baterie cand sistemul il reimprospateaza de capul lui.
 *
 * Cand serverul inca nu trimite blocul `v2`, widget-urile cad pe cifrele
 * vechi acolo unde exista si lasa „—" in rest.
 */
object WidgetRenderer {

    const val ACTION_REFRESH = "com.tixello.widget.ACTION_REFRESH"
    const val ACTION_SET_PERIOD = "com.tixello.widget.ACTION_SET_PERIOD"
    const val EXTRA_PERIOD = "period"

    private val PROVIDERS = listOf(
        StatsWidgetProvider::class.java,
        TodayWidgetProvider::class.java,
        CommissionsWidgetProvider::class.java,
        MonthWidgetProvider::class.java,
        TicketsWidgetProvider::class.java
    )

    /** Reimprospateaza toate widget-urile, oriunde ar fi puse. */
    fun refreshAll(context: Context) {
        val manager = AppWidgetManager.getInstance(context)

        PROVIDERS.forEach { provider ->
            manager.getAppWidgetIds(ComponentName(context, provider))
                .forEach { update(context, manager, provider, it) }
        }
    }

    fun update(context: Context, manager: AppWidgetManager, provider: Class<*>, id: Int) {
        val views = when (provider) {
            StatsWidgetProvider::class.java -> cifre(context, manager, id)
            TodayWidgetProvider::class.java -> today(context)
            CommissionsWidgetProvider::class.java -> commissions(context, manager, id)
            MonthWidgetProvider::class.java -> month(context)
            TicketsWidgetProvider::class.java -> tickets(context)
            else -> return
        }

        manager.updateAppWidget(id, views)
    }

    /* ------------------------------------------------------------------ */
    /*  Azi                                                                */
    /* ------------------------------------------------------------------ */

    private fun today(context: Context): RemoteViews {
        val views = RemoteViews(context.packageName, R.layout.widget_today)
        val snapshot = context.cachedSnapshot()
        val v2 = snapshot?.v2

        applyStatus(context, views)
        views.setOnClickPendingIntent(R.id.widget_root, openApp(context))
        views.setOnClickPendingIntent(R.id.widget_refresh, refreshIntent(context))

        if (snapshot == null) {
            listOf(R.id.today_revenue, R.id.today_sales, R.id.today_tickets).forEach { views.setTextViewText(it, "—") }
            views.setTextViewText(R.id.today_delta, context.getString(R.string.widget_not_synced))
            views.setViewVisibility(R.id.today_chart, View.INVISIBLE)
            return views
        }

        val currency = snapshot.currency
        val current = v2?.today?.current
        val previous = v2?.today?.previous

        views.setTextViewText(R.id.today_revenue, Format.whole(current?.revenue ?: snapshot.revenueToday, currency))
        views.setTextViewText(R.id.today_sales, Format.whole(current?.sales ?: snapshot.salesToday, currency))
        views.setTextViewText(R.id.today_tickets, Format.count(current?.tickets ?: snapshot.ticketsToday))

        if (current != null && previous != null) {
            setDelta(
                context, views, R.id.today_delta, current.revenue, previous.revenue,
                context.getString(R.string.widget_vs_yesterday_now)
            )
        } else {
            views.setTextViewText(R.id.today_delta, "")
        }

        val hourly = v2?.hourly
        if (hourly != null) {
            views.setViewVisibility(R.id.today_chart, View.VISIBLE)
            views.setImageViewBitmap(R.id.today_chart, ChartRenderer.hourlyBars(context, hourly, 320, 40))
        } else {
            views.setViewVisibility(R.id.today_chart, View.INVISIBLE)
        }

        return views
    }

    /* ------------------------------------------------------------------ */
    /*  Comisioane                                                         */
    /* ------------------------------------------------------------------ */

    private fun commissions(context: Context, manager: AppWidgetManager, id: Int): RemoteViews {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            /* Inalt cat 4 randuri de celule: 5 comisioane; altfel 3, ca sa
               nu se taie un rand la jumatate. */
            return RemoteViews(
                mapOf(
                    SizeF(200f, 100f) to commissionsViews(context, 3),
                    SizeF(200f, 260f) to commissionsViews(context, 5)
                )
            )
        }

        val maxHeight = manager.getAppWidgetOptions(id).getInt(AppWidgetManager.OPTION_APPWIDGET_MAX_HEIGHT, 0)
        return commissionsViews(context, if (maxHeight >= 260) 5 else 3)
    }

    private fun commissionsViews(context: Context, rows: Int): RemoteViews {
        val views = RemoteViews(context.packageName, R.layout.widget_commissions)
        val snapshot = context.cachedSnapshot()

        applyStatus(context, views)
        views.setOnClickPendingIntent(R.id.widget_root, openApp(context))
        views.setOnClickPendingIntent(R.id.widget_title, openApp(context))
        views.setOnClickPendingIntent(R.id.widget_refresh, refreshIntent(context))

        val list = snapshot?.commissions.orEmpty()

        views.setViewVisibility(R.id.commissions_empty, if (list.isEmpty()) View.VISIBLE else View.GONE)
        views.setTextViewText(
            R.id.commissions_empty,
            if (snapshot == null) context.getString(R.string.widget_not_synced)
            else context.getString(R.string.widget_no_commissions)
        )

        views.setTextViewText(
            R.id.commissions_today,
            snapshot?.let { Format.whole(it.v2?.today?.current?.revenue ?: it.revenueToday, it.currency) } ?: "—"
        )

        ROW_IDS.forEachIndexed { index, ids ->
            val commission = list.getOrNull(index)

            if (commission == null || index >= rows) {
                views.setViewVisibility(ids.row, View.GONE)
                return@forEachIndexed
            }

            views.setViewVisibility(ids.row, View.VISIBLE)
            views.setImageViewResource(ids.dot, if (index == 0) R.drawable.dot_gold else R.drawable.dot_dim)
            views.setTextViewText(ids.event, commission.event)
            views.setTextViewText(ids.meta, metaLine(commission, withBase = false))
            views.setTextViewText(ids.amount, Format.plusCents(commission.displayAmount, commission.displayCurrency))
        }

        return views
    }

    /** `21:42 · AmBilet · 2%`, iar in aplicatie si `din 620 €`. */
    fun metaLine(commission: Commission, withBase: Boolean): String {
        val rate = commission.rate?.takeIf { it > 0 }?.let { r ->
            val base = if (withBase) {
                val value = commission.baseConverted ?: commission.base
                val currency = if (commission.baseConverted != null) commission.currency else commission.amountCurrency
                value?.let { " din ${Format.whole(it, currency)}" }.orEmpty()
            } else {
                ""
            }
            Format.rate(r) + base
        }

        return listOfNotNull(Format.isoToLocalTime(commission.at), commission.source, rate)
            .joinToString(" · ")
    }

    /* ------------------------------------------------------------------ */
    /*  Luna                                                               */
    /* ------------------------------------------------------------------ */

    private fun month(context: Context): RemoteViews {
        val views = RemoteViews(context.packageName, R.layout.widget_month)
        val snapshot = context.cachedSnapshot()
        val month = snapshot?.v2?.month

        views.setOnClickPendingIntent(R.id.widget_root, openApp(context))
        views.setTextViewText(R.id.month_label, context.getString(R.string.widget_month_so_far, Format.currentMonthName()))

        if (snapshot == null) {
            views.setTextViewText(R.id.month_revenue, "—")
            views.setTextViewText(R.id.month_delta, "")
            views.setTextViewText(R.id.month_previous, context.getString(R.string.widget_not_synced))
            views.setProgressBar(R.id.month_progress, 1000, 0, false)
            return views
        }

        val currency = snapshot.currency
        val revenue = month?.current?.revenue ?: snapshot.monthlyCurrent?.revenue ?: 0.0
        views.setTextViewText(R.id.month_revenue, Format.whole(revenue, currency))

        val previous = month?.previous
        if (month != null && previous != null) {
            setDelta(context, views, R.id.month_delta, month.current.revenue, previous.revenue, "vs ${month.compareLabel.orEmpty()}")
        } else {
            views.setTextViewText(R.id.month_delta, "")
        }

        val fullPrevious = month?.previousMonthRevenue ?: snapshot.monthlyPrevious?.revenue
        if (fullPrevious != null && fullPrevious > 0) {
            val progress = (revenue / fullPrevious * 1000).toInt().coerceIn(0, 1000)
            views.setProgressBar(R.id.month_progress, 1000, progress, false)
            views.setTextViewText(
                R.id.month_previous,
                context.getString(
                    R.string.widget_month_previous_full,
                    month?.previousMonthLabel ?: snapshot.monthlyPrevious?.label.orEmpty(),
                    Format.whole(fullPrevious, currency)
                )
            )
        } else {
            views.setProgressBar(R.id.month_progress, 1000, 0, false)
            views.setTextViewText(R.id.month_previous, "")
        }

        return views
    }

    /* ------------------------------------------------------------------ */
    /*  Bilete                                                             */
    /* ------------------------------------------------------------------ */

    private fun tickets(context: Context): RemoteViews {
        val views = RemoteViews(context.packageName, R.layout.widget_tickets)
        val snapshot = context.cachedSnapshot()

        views.setOnClickPendingIntent(R.id.widget_root, openApp(context))

        if (snapshot == null) {
            views.setTextViewText(R.id.tickets_total, "—")
            views.setTextViewText(R.id.tickets_today, "")
            views.setTextViewText(R.id.customers_total, context.getString(R.string.widget_not_synced))
            views.setTextViewText(R.id.customers_today, "")
            return views
        }

        val today = snapshot.v2?.today?.current

        views.setTextViewText(R.id.tickets_total, Format.count(snapshot.ticketsTotal))
        views.setTextViewText(
            R.id.tickets_today,
            context.getString(R.string.widget_plus_today, Format.delta(today?.tickets ?: snapshot.ticketsToday))
        )
        views.setTextViewText(
            R.id.customers_total,
            context.getString(R.string.widget_customers_total, Format.count(snapshot.customersTotal))
        )
        views.setTextViewText(
            R.id.customers_today,
            context.getString(R.string.widget_plus_today, Format.delta(today?.customers ?: snapshot.customersToday))
        )

        return views
    }

    /* ------------------------------------------------------------------ */
    /*  Cifre — se adapteaza la marime                                     */
    /* ------------------------------------------------------------------ */

    private fun cifre(context: Context, manager: AppWidgetManager, id: Int): RemoteViews {
        val period = context.widgetPeriod(id)

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            /* Sistemul alege singur layout-ul care incape la fiecare
               redimensionare, fara sa ne mai cheme. */
            return RemoteViews(
                mapOf(
                    SizeF(100f, 100f) to cifreSmall(context, id, period),
                    SizeF(220f, 100f) to cifreMedium(context, id, period),
                    SizeF(220f, 230f) to cifreLarge(context, id, period)
                )
            )
        }

        val options = manager.getAppWidgetOptions(id)
        val minWidth = options.getInt(AppWidgetManager.OPTION_APPWIDGET_MIN_WIDTH, 250)
        val maxHeight = options.getInt(AppWidgetManager.OPTION_APPWIDGET_MAX_HEIGHT, 110)

        return when {
            minWidth < 220 -> cifreSmall(context, id, period)
            maxHeight >= 230 -> cifreLarge(context, id, period)
            else -> cifreMedium(context, id, period)
        }
    }

    private fun periodName(key: PeriodKey): String = when (key) {
        PeriodKey.TODAY -> "Azi"
        PeriodKey.MONTH -> "Luna"
        PeriodKey.TOTAL -> "Total"
    }

    private fun cifreSmall(context: Context, id: Int, key: PeriodKey): RemoteViews {
        val views = RemoteViews(context.packageName, R.layout.widget_cifre_small)
        val snapshot = context.cachedSnapshot()
        val period = snapshot?.v2?.period(key)

        views.setOnClickPendingIntent(R.id.widget_root, openApp(context))
        views.setTextViewText(R.id.cifre_period, "${periodName(key)} ▾")
        views.setOnClickPendingIntent(R.id.cifre_period, periodIntent(context, id, key.next()))

        views.setTextViewText(R.id.cifre_revenue, revenueText(snapshot, period, key))
        setPeriodDelta(context, views, R.id.cifre_delta, period, short = true)

        return views
    }

    private fun cifreMedium(context: Context, id: Int, key: PeriodKey): RemoteViews {
        val views = RemoteViews(context.packageName, R.layout.widget_cifre_medium)
        val snapshot = context.cachedSnapshot()
        val period = snapshot?.v2?.period(key)
        val signed = key != PeriodKey.TOTAL

        applyStatus(context, views)
        views.setOnClickPendingIntent(R.id.widget_root, openApp(context))
        views.setTextViewText(R.id.cifre_period, "${periodName(key)} ▾")
        views.setOnClickPendingIntent(R.id.cifre_period, periodIntent(context, id, key.next()))

        views.setTextViewText(R.id.cifre_revenue, revenueText(snapshot, period, key))

        val c = period?.current
        val currency = snapshot?.currency ?: "EUR"
        views.setTextViewText(
            R.id.cifre_sales_label,
            if (c != null) context.getString(R.string.widget_sales_orders, Format.count(c.orders))
            else context.getString(R.string.widget_sales)
        )
        views.setTextViewText(R.id.cifre_sales, c?.let { Format.whole(it.sales, currency) } ?: "—")

        views.setTextViewText(R.id.cifre_count1, c?.let { Format.countFor(it.tickets, signed) } ?: "—")
        views.setTextViewText(R.id.cifre_count2, c?.let { Format.countFor(it.customers, signed) } ?: "—")
        views.setTextViewText(R.id.cifre_count3, c?.let { Format.countFor(it.orders, signed) } ?: "—")
        views.setTextViewText(R.id.cifre_count4, c?.let { Format.countFor(it.commissions, signed) } ?: "—")

        return views
    }

    private fun cifreLarge(context: Context, id: Int, key: PeriodKey): RemoteViews {
        val views = RemoteViews(context.packageName, R.layout.widget_cifre_large)
        val snapshot = context.cachedSnapshot()
        val period = snapshot?.v2?.period(key)
        val currency = snapshot?.currency ?: "EUR"

        applyStatus(context, views)
        views.setOnClickPendingIntent(R.id.widget_root, openApp(context))

        listOf(
            PeriodKey.TODAY to R.id.pill_today,
            PeriodKey.MONTH to R.id.pill_month,
            PeriodKey.TOTAL to R.id.pill_total
        ).forEach { (pillKey, viewId) ->
            val selected = pillKey == key
            views.setInt(viewId, "setBackgroundResource", if (selected) R.drawable.widget_pill_selected else R.drawable.widget_pill)
            views.setTextColor(
                viewId,
                ContextCompat.getColor(context, if (selected) R.color.app_bg else R.color.widget_muted)
            )
            views.setOnClickPendingIntent(viewId, periodIntent(context, id, pillKey))
        }

        views.setTextViewText(R.id.cifre_revenue, revenueText(snapshot, period, key))
        setPeriodDelta(context, views, R.id.cifre_delta, period, short = true, withLabel = false)

        views.setTextViewText(
            R.id.cifre_compare,
            when {
                period == null -> context.getString(R.string.widget_not_synced)
                key == PeriodKey.TOTAL -> context.getString(R.string.widget_since_start)
                key == PeriodKey.TODAY -> context.getString(R.string.widget_today_vs, period.compareLabel.orEmpty())
                else -> context.getString(R.string.widget_period_vs, period.label, period.compareLabel.orEmpty())
            }
        )

        val (headCur, headPrev) = when (key) {
            PeriodKey.TODAY -> "azi" to "ieri"
            PeriodKey.MONTH -> lastWord(period?.label) to lastWord(period?.compareLabel)
            PeriodKey.TOTAL -> "total" to ""
        }
        views.setTextViewText(R.id.head_cur, headCur)
        views.setTextViewText(R.id.head_prev, headPrev)

        val cur = period?.current
        val prev = period?.previous
        val rows = listOf(
            Triple("Vânzări", cur?.sales, prev?.sales) to true,
            Triple("Bilete", cur?.tickets?.toDouble(), prev?.tickets?.toDouble()) to false,
            Triple("Comenzi", cur?.orders?.toDouble(), prev?.orders?.toDouble()) to false,
            Triple(if (key == PeriodKey.TOTAL) "Clienți" else "Clienți noi", cur?.customers?.toDouble(), prev?.customers?.toDouble()) to false,
            Triple("Servicii", cur?.revenueServices, prev?.revenueServices) to true
        )

        rows.forEachIndexed { index, (row, isMoney) ->
            val ids = TABLE_IDS[index]
            val (label, c, p) = row
            val fmt: (Double) -> String = if (isMoney) { v -> Format.whole(v, currency) } else { v -> Format.count(v.toLong()) }

            views.setTextViewText(ids[0], label)
            views.setTextViewText(ids[1], c?.let(fmt) ?: "—")
            views.setTextViewText(ids[2], p?.let(fmt) ?: "—")

            if (c != null && p != null) {
                views.setTextViewText(ids[3], Format.signedPct(c, p))
                views.setTextColor(ids[3], deltaColor(context, c, p))
            } else {
                views.setTextViewText(ids[3], "")
            }
        }

        return views
    }

    private fun lastWord(label: String?): String = label?.trim()?.substringAfterLast(' ').orEmpty()

    private fun revenueText(snapshot: Snapshot?, period: Period?, key: PeriodKey): String {
        if (snapshot == null) return "—"
        val value = period?.current?.revenue ?: when (key) {
            PeriodKey.TODAY -> snapshot.revenueToday
            PeriodKey.MONTH -> snapshot.monthlyCurrent?.revenue ?: return "—"
            PeriodKey.TOTAL -> snapshot.revenueTotal
        }
        return Format.whole(value, snapshot.currency)
    }

    /** `▲ 18% vs ieri`, `▲ 6% vs 1–2 nov`, la total `de la început`. */
    private fun setPeriodDelta(
        context: Context,
        views: RemoteViews,
        viewId: Int,
        period: Period?,
        short: Boolean,
        withLabel: Boolean = true
    ) {
        val prev = period?.previous

        if (period == null) {
            views.setTextViewText(viewId, "")
            return
        }

        if (period.key == PeriodKey.TOTAL || prev == null) {
            views.setTextViewText(viewId, if (withLabel) context.getString(R.string.widget_since_start_short) else "")
            views.setTextColor(viewId, ContextCompat.getColor(context, R.color.widget_muted))
            return
        }

        val label = when {
            !withLabel -> null
            period.key == PeriodKey.TODAY && short -> "vs ieri"
            else -> "vs ${period.compareLabel.orEmpty()}"
        }

        setDelta(context, views, viewId, period.current.revenue, prev.revenue, label)
    }

    private fun setDelta(
        context: Context,
        views: RemoteViews,
        viewId: Int,
        current: Double,
        previous: Double,
        suffix: String?
    ) {
        val text = Format.arrowPct(current, previous) + (suffix?.let { " $it" } ?: "")
        views.setTextViewText(viewId, text)
        views.setTextColor(viewId, deltaColor(context, current, previous))
    }

    private fun deltaColor(context: Context, current: Double, previous: Double): Int =
        ContextCompat.getColor(
            context,
            if (Format.isDrop(current, previous)) R.color.widget_negative else R.color.widget_accent
        )

    /* ------------------------------------------------------------------ */
    /*  Comune                                                             */
    /* ------------------------------------------------------------------ */

    /** Ora ultimei sincronizari + starea (eroare / neconfigurat). */
    private fun applyStatus(context: Context, views: RemoteViews) {
        val error = context.lastError
        val status = when {
            !context.isConfigured() -> context.getString(R.string.widget_setup_needed)
            error != null -> context.getString(R.string.widget_error_short)
            else -> Format.clock(context.syncedAt)
        }

        views.setTextViewText(R.id.widget_updated, status)
    }

    private fun openApp(context: Context): PendingIntent {
        val intent = Intent(context, MainActivity::class.java)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP)

        return PendingIntent.getActivity(
            context,
            0,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
    }

    /**
     * Butonul de refresh al tuturor widget-urilor trece prin
     * StatsWidgetProvider: el cere o sincronizare, iar sincronizarea
     * redeseneaza tot ce e pe ecran.
     */
    private fun refreshIntent(context: Context): PendingIntent {
        val intent = Intent(context, StatsWidgetProvider::class.java).setAction(ACTION_REFRESH)

        return PendingIntent.getBroadcast(
            context,
            1,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
    }

    /** Fiecare widget si fiecare perioada au intentul lor (URI distinct). */
    private fun periodIntent(context: Context, widgetId: Int, period: PeriodKey): PendingIntent {
        val intent = Intent(context, StatsWidgetProvider::class.java)
            .setAction(ACTION_SET_PERIOD)
            .setData(Uri.parse("tixello-widget://period/$widgetId/${period.id}"))
            .putExtra(AppWidgetManager.EXTRA_APPWIDGET_ID, widgetId)
            .putExtra(EXTRA_PERIOD, period.id)

        return PendingIntent.getBroadcast(
            context,
            widgetId,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
    }

    /**
     * RemoteViews nu poate adresa view-uri dintr-un `<include>` repetat (ID-uri
     * duplicate), deci randurile sunt scrise explicit in layout si tinute aici.
     */
    private data class RowIds(val row: Int, val dot: Int, val event: Int, val meta: Int, val amount: Int)

    private val ROW_IDS = listOf(
        RowIds(R.id.c1_row, R.id.c1_dot, R.id.c1_event, R.id.c1_meta, R.id.c1_amount),
        RowIds(R.id.c2_row, R.id.c2_dot, R.id.c2_event, R.id.c2_meta, R.id.c2_amount),
        RowIds(R.id.c3_row, R.id.c3_dot, R.id.c3_event, R.id.c3_meta, R.id.c3_amount),
        RowIds(R.id.c4_row, R.id.c4_dot, R.id.c4_event, R.id.c4_meta, R.id.c4_amount),
        RowIds(R.id.c5_row, R.id.c5_dot, R.id.c5_event, R.id.c5_meta, R.id.c5_amount)
    )

    private val TABLE_IDS = listOf(
        listOf(R.id.row1_label, R.id.row1_cur, R.id.row1_prev, R.id.row1_delta),
        listOf(R.id.row2_label, R.id.row2_cur, R.id.row2_prev, R.id.row2_delta),
        listOf(R.id.row3_label, R.id.row3_cur, R.id.row3_prev, R.id.row3_delta),
        listOf(R.id.row4_label, R.id.row4_cur, R.id.row4_prev, R.id.row4_delta),
        listOf(R.id.row5_label, R.id.row5_cur, R.id.row5_prev, R.id.row5_delta)
    )
}
