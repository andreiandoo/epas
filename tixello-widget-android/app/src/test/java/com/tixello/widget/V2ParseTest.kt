package com.tixello.widget

import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Test

/** Contractul blocului `v2` din TixelloWidgetStatsService::v2(). */
class V2ParseTest {

    private fun slice(revenue: Double, tickets: Int) = """
        {"revenue": $revenue, "revenue_tickets": 10, "revenue_services": 2, "revenue_one_time": 0,
         "sales": 900.5, "orders": 12, "tickets": $tickets, "customers": 3, "commissions": 9}
    """

    private val payload = """
        {
          "currency": "EUR",
          "commissions": [{"id": 5, "event": "Concert", "amount": 2.0, "amount_currency": "EUR",
                           "amount_converted": 2.0, "currency": "EUR", "rate": 2, "base": 100, "base_converted": 100}],
          "v2": {
            "periods": {
              "today": {"label": "Azi", "compare_label": "ieri la 21:45", "current": ${slice(120.0, 40)}, "previous": ${slice(100.0, 30)}},
              "month": {"label": "1–2 dec", "compare_label": "1–2 nov", "current": ${slice(800.0, 400)}, "previous": ${slice(750.0, 380)},
                        "previous_month_label": "nov", "previous_month_revenue": 11000},
              "total": {"label": "Total", "compare_label": null, "current": ${slice(99000.0, 397439)}, "previous": null}
            },
            "hourly": {"today": [0,1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,23], "yesterday": [], "current_hour": 21},
            "events": {"active": 1140, "new_today": 3}
          }
        }
    """.trimIndent()

    @Test
    fun `citeste perioadele si comparatiile`() {
        val v2 = Snapshot.parse(JSONObject(payload)).v2
        assertNotNull(v2)
        v2!!

        assertEquals(120.0, v2.today.current.revenue, 0.001)
        assertEquals(100.0, v2.today.previous!!.revenue, 0.001)
        assertEquals("1–2 nov", v2.month.compareLabel)
        assertEquals(11000.0, v2.month.previousMonthRevenue!!, 0.001)
        assertEquals(397439L, v2.total.current.tickets)
        assertNull(v2.total.previous)
        assertNull(v2.total.compareLabel)
        assertEquals(21, v2.hourly!!.currentHour)
        assertEquals(24, v2.hourly!!.yesterday.size)
        assertEquals(1140L, v2.events!!.active)
    }

    @Test
    fun `comisionul are rata si baza`() {
        val c = Snapshot.parse(JSONObject(payload)).commissions.first()
        assertEquals(2.0, c.rate!!, 0.001)
        assertEquals(100.0, c.baseConverted!!, 0.001)
    }

    @Test
    fun `server vechi fara v2 nu strica nimic`() {
        assertNull(Snapshot.parse(JSONObject("""{"currency":"EUR"}""")).v2)
    }

    @Test
    fun `procentele au sageti si semn`() {
        assertEquals("▲ 20%", Format.arrowPct(120.0, 100.0))
        assertEquals("▼ 10%", Format.arrowPct(90.0, 100.0))
        assertEquals("nou", Format.arrowPct(5.0, 0.0))
        assertEquals("−7%", Format.signedPct(93.0, 100.0))
    }
}
