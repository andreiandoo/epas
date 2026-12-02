package com.tixello.widget

import org.json.JSONArray
import org.json.JSONObject

/**
 * Blocul `v2` din payload: cele trei perioade (azi, luna, total), fiecare cu
 * comparatia ei, plus vanzarile pe ore si evenimentele.
 *
 * Comparatiile vin gata taiate de server: „azi" fata de ieri pana la aceeasi
 * ora, „luna" fata de aceleasi zile din luna trecuta.
 */
enum class PeriodKey(val id: String) {
    TODAY("today"), MONTH("month"), TOTAL("total");

    fun next(): PeriodKey = values()[(ordinal + 1) % values().size]

    companion object {
        fun from(id: String?): PeriodKey = values().firstOrNull { it.id == id } ?: TODAY
    }
}

/** Cifrele unui interval. */
data class Slice(
    val revenue: Double,
    val revenueTickets: Double,
    val revenueServices: Double,
    val revenueOneTime: Double,
    val sales: Double,
    val orders: Long,
    val tickets: Long,
    val customers: Long,
    val commissions: Long
) {
    companion object {
        fun parse(o: JSONObject): Slice = Slice(
            revenue = o.optDouble("revenue", 0.0).orZero(),
            revenueTickets = o.optDouble("revenue_tickets", 0.0).orZero(),
            revenueServices = o.optDouble("revenue_services", 0.0).orZero(),
            revenueOneTime = o.optDouble("revenue_one_time", 0.0).orZero(),
            sales = o.optDouble("sales", 0.0).orZero(),
            orders = o.optLong("orders", 0L),
            tickets = o.optLong("tickets", 0L),
            customers = o.optLong("customers", 0L),
            commissions = o.optLong("commissions", 0L)
        )
    }
}

data class Period(
    val key: PeriodKey,
    /** „Azi", „1–2 dec", „Total". */
    val label: String,
    /** „ieri la 21:45", „1–2 nov"; null la Total. */
    val compareLabel: String?,
    val current: Slice,
    val previous: Slice?,
    /** Doar la luna: „nov" si venitul lunii trecute intregi. */
    val previousMonthLabel: String? = null,
    val previousMonthRevenue: Double? = null
)

data class Hourly(val today: List<Double>, val yesterday: List<Double>, val currentHour: Int)

data class EventsInfo(val active: Long, val newToday: Long)

data class V2(
    val today: Period,
    val month: Period,
    val total: Period,
    val hourly: Hourly?,
    val events: EventsInfo?
) {
    fun period(key: PeriodKey): Period = when (key) {
        PeriodKey.TODAY -> today
        PeriodKey.MONTH -> month
        PeriodKey.TOTAL -> total
    }

    companion object {
        fun parse(o: JSONObject): V2? {
            val periods = o.optJSONObject("periods") ?: return null

            fun period(key: PeriodKey): Period? {
                val p = periods.optJSONObject(key.id) ?: return null
                val current = p.optJSONObject("current") ?: return null

                return Period(
                    key = key,
                    label = p.optString("label", ""),
                    compareLabel = p.optStringOrNull("compare_label"),
                    current = Slice.parse(current),
                    previous = p.optJSONObject("previous")?.let { Slice.parse(it) },
                    previousMonthLabel = p.optStringOrNull("previous_month_label"),
                    previousMonthRevenue = p.optDoubleOrNull("previous_month_revenue")
                )
            }

            val today = period(PeriodKey.TODAY) ?: return null
            val month = period(PeriodKey.MONTH) ?: return null
            val total = period(PeriodKey.TOTAL) ?: return null

            val hourly = o.optJSONObject("hourly")?.let { h ->
                Hourly(
                    today = h.optJSONArray("today").toDoubles(),
                    yesterday = h.optJSONArray("yesterday").toDoubles(),
                    currentHour = h.optInt("current_hour", 0).coerceIn(0, 23)
                )
            }

            val events = o.optJSONObject("events")?.let {
                EventsInfo(it.optLong("active", 0L), it.optLong("new_today", 0L))
            }

            return V2(today, month, total, hourly, events)
        }

        private fun JSONArray?.toDoubles(): List<Double> {
            if (this == null) return List(24) { 0.0 }
            return List(24) { i -> if (i < length()) optDouble(i, 0.0).orZero() else 0.0 }
        }
    }
}
