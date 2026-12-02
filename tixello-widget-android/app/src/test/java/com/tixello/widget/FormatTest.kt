package com.tixello.widget

import org.junit.Assert.assertEquals
import org.junit.Test

/** Formatarea cifrelor din widget — separatori romanesti, numere complete. */
class FormatTest {

    @Test
    fun `sumele mici se scriu intregi`() {
        assertEquals("€1.234,50", Format.money(1234.5, "EUR"))
        assertEquals("1.234,50 lei", Format.money(1234.5, "RON"))
    }

    @Test
    fun `sumele mari raman complete, fara prescurtari`() {
        assertEquals("€1.250.000,00", Format.moneyCompact(1_250_000.0, "EUR"))
        assertEquals("1.284 €", Format.whole(1284.4, "EUR"))
        assertEquals("+12,40 €", Format.plusCents(12.4, "EUR"))
    }

    @Test
    fun `numerele intregi primesc separator de mii`() {
        assertEquals("9.312", Format.count(9312))
        assertEquals("397.439", Format.count(397_439))
    }

    @Test
    fun `randul de azi are semn doar cand e pozitiv`() {
        assertEquals("+41", Format.delta(41))
        assertEquals("0", Format.delta(0))
    }

    @Test
    fun `moneda necunoscuta ramane cod`() {
        assertEquals("10,00 HUF", Format.money(10.0, "HUF"))
    }

    @Test
    fun `vechimea sincronizarii e in cuvinte`() {
        val now = 1_000_000_000L

        assertEquals("niciodata", Format.relativeTime(0, now))
        assertEquals("acum", Format.relativeTime(now - 5_000, now))
        assertEquals("acum 4 min", Format.relativeTime(now - 4 * 60_000, now))
        assertEquals("acum 2 h", Format.relativeTime(now - 2 * 3_600_000, now))
    }
}
