package com.tixello.widget.widget

import android.appwidget.AppWidgetManager
import android.appwidget.AppWidgetProvider
import android.content.Context
import android.content.Intent
import android.os.Bundle
import com.tixello.widget.PeriodKey
import com.tixello.widget.PollScheduler
import com.tixello.widget.clearWidgetPeriod
import com.tixello.widget.setWidgetPeriod

/**
 * Comportamentul comun tuturor widget-urilor: deseneaza din snapshot, cere o
 * sincronizare cand e pus pe ecran si porneste urmarirea daca era pornita.
 */
abstract class BaseWidgetProvider : AppWidgetProvider() {

    override fun onUpdate(context: Context, manager: AppWidgetManager, appWidgetIds: IntArray) {
        appWidgetIds.forEach { WidgetRenderer.update(context, manager, javaClass, it) }

        /* Sistemul cheama onUpdate rar (vezi updatePeriodMillis). Cerem si o
           sincronizare, ca widget-ul proaspat pus pe ecran sa nu stea gol. */
        PollScheduler.requestOneOffSync(context)
    }

    /** Redimensionat: pe Android sub 12 alegem noi layout-ul potrivit. */
    override fun onAppWidgetOptionsChanged(
        context: Context,
        manager: AppWidgetManager,
        appWidgetId: Int,
        newOptions: Bundle
    ) {
        WidgetRenderer.update(context, manager, javaClass, appWidgetId)
    }

    override fun onReceive(context: Context, intent: Intent) {
        super.onReceive(context, intent)

        if (intent.action == WidgetRenderer.ACTION_REFRESH) {
            PollScheduler.requestOneOffSync(context)
        }
    }

    override fun onEnabled(context: Context) {
        /* Primul widget pus pe ecran porneste si urmarirea, daca aplicatia e
           deja configurata — altfel ar arata cifre inghetate. */
        PollScheduler.onWidgetPlaced(context)
    }
}

/** „Cifre": se adapteaza la marime; perioada se schimba din widget. */
class StatsWidgetProvider : BaseWidgetProvider() {

    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == WidgetRenderer.ACTION_SET_PERIOD) {
            val id = intent.getIntExtra(AppWidgetManager.EXTRA_APPWIDGET_ID, AppWidgetManager.INVALID_APPWIDGET_ID)
            if (id != AppWidgetManager.INVALID_APPWIDGET_ID) {
                context.setWidgetPeriod(id, PeriodKey.from(intent.getStringExtra(WidgetRenderer.EXTRA_PERIOD)))
                WidgetRenderer.update(context, AppWidgetManager.getInstance(context), javaClass, id)
            }
            return
        }

        super.onReceive(context, intent)
    }

    override fun onDeleted(context: Context, appWidgetIds: IntArray) {
        appWidgetIds.forEach { context.clearWidgetPeriod(it) }
    }
}

/** „Azi": venitul zilei, comparat cu ieri la aceeasi ora, si graficul pe ore. */
class TodayWidgetProvider : BaseWidgetProvider()

/** Ultimele comisioane castigate si evenimentul lor. */
class CommissionsWidgetProvider : BaseWidgetProvider()

/** Luna pana azi, fata de aceleasi zile din luna trecuta. */
class MonthWidgetProvider : BaseWidgetProvider()

/** Biletele valide si clientii, cu ce s-a adaugat azi. */
class TicketsWidgetProvider : BaseWidgetProvider()
