package com.tixello.widget

import android.content.Context
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.RectF
import androidx.core.content.ContextCompat

/**
 * Graficul cu vanzarile pe ore, desenat ca imagine.
 *
 * Un widget nu poate contine un view de grafic, doar imagini, deci barele se
 * deseneaza aici, pe un Bitmap. Orele trecute sunt verzi, ora curenta aurie,
 * cele care urmeaza raman o linie stearsa.
 */
object ChartRenderer {

    fun hourlyBars(
        context: Context,
        hourly: Hourly,
        widthDp: Int,
        heightDp: Int
    ): Bitmap {
        val density = context.resources.displayMetrics.density
        val w = (widthDp * density).toInt().coerceAtLeast(48)
        val h = (heightDp * density).toInt().coerceAtLeast(8)
        val bitmap = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888)
        val canvas = Canvas(bitmap)

        val past = ContextCompat.getColor(context, R.color.widget_accent)
        val now = ContextCompat.getColor(context, R.color.widget_gold)
        val future = ContextCompat.getColor(context, R.color.widget_line)
        val paint = Paint(Paint.ANTI_ALIAS_FLAG)

        val values = hourly.today
        val max = values.maxOrNull()?.takeIf { it > 0.0 } ?: 1.0
        val gap = 3f * density
        val barW = (w - gap * 23) / 24f
        val minH = 2f * density
        val radius = 2f * density

        for (i in 0 until 24) {
            val v = values.getOrElse(i) { 0.0 }
            val barH = if (i > hourly.currentHour) minH else maxOf(minH, (v / max * h).toFloat())
            val left = i * (barW + gap)

            paint.color = when {
                i == hourly.currentHour -> now
                i > hourly.currentHour -> future
                else -> past
            }

            canvas.drawRoundRect(RectF(left, h - barH, left + barW, h.toFloat()), radius, radius, paint)
        }

        return bitmap
    }
}
