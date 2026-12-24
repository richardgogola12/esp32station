package sk.esp32dth.widget

import android.app.AlarmManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.os.Build
import android.os.SystemClock
import android.util.Log

/** Sťahovanie dát a plánovanie ďalšej obnovy podľa intervalu z webu. */
object Updater {
    private const val TAG = "Esp32Dth"

    /** Synchrónna aktualizácia – volať mimo hlavného vlákna. */
    fun updateNow(ctx: Context, force: Boolean = false): Boolean {
        if (!Prefs.isConfigured(ctx)) {
            WidgetRenderer.renderAll(ctx)
            return false
        }
        if (!force && WidgetRenderer.allWidgetIds(ctx).isEmpty() && !Prefs.alertNotifications(ctx)) {
            // Žiadny widget na ploche – nič nesťahujeme, ale plán ponecháme
            schedule(ctx, Prefs.refreshMs(ctx))
            return true
        }
        return try {
            val json = Api.fetch(Prefs.server(ctx), Prefs.token(ctx))
            val snap = Snapshot.parse(json, System.currentTimeMillis())
            Prefs.saveJson(ctx, json)
            Prefs.setRefreshSeconds(ctx, snap.refreshSeconds)
            WidgetRenderer.renderAll(ctx)
            try { AlertNotifier.notifyNew(ctx, snap) } catch (e: Exception) { Log.w(TAG, "Notifikácia: ${e.message}") }
            schedule(ctx, snap.refreshSeconds * 1000L)
            true
        } catch (e: Exception) {
            Log.w(TAG, "Aktualizácia zlyhala: ${e.message}")
            Prefs.saveError(ctx, e.message ?: "Chyba pripojenia")
            WidgetRenderer.renderAll(ctx)
            // Po štarte telefónu často ešte nebeží sieť – skúsime to skôr znova
            val retry = when (Prefs.fails(ctx)) {
                in 0..3 -> 60_000L
                in 4..8 -> 5 * 60_000L
                else -> Prefs.refreshMs(ctx)
            }
            schedule(ctx, minOf(retry, maxOf(Prefs.refreshMs(ctx), 60_000L)))
            false
        }
    }

    private fun pending(ctx: Context): PendingIntent {
        val i = Intent(ctx, UpdateReceiver::class.java).setAction(UpdateReceiver.ACTION_ALARM)
        return PendingIntent.getBroadcast(ctx, 7001, i, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
    }

    fun schedule(ctx: Context, delayMs: Long) {
        val am = ctx.getSystemService(Context.ALARM_SERVICE) as AlarmManager
        val delay = delayMs.coerceIn(10_000L, 24 * 3600_000L)
        val at = SystemClock.elapsedRealtime() + delay
        val canExact = Build.VERSION.SDK_INT < Build.VERSION_CODES.S || am.canScheduleExactAlarms()
        if (delay < 60_000L && canExact && Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            // Interval v sekundách: presný budík. Keď telefón dlho leží zamknutý (Doze),
            // Android ho aj tak pustí najviac asi raz za 9 minút – to systém nedovolí obísť.
            am.setExactAndAllowWhileIdle(AlarmManager.ELAPSED_REALTIME_WAKEUP, at, pending(ctx))
        } else if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            // Nepresný budík povolený aj v režime Doze – nepotrebuje špeciálne povolenie
            am.setAndAllowWhileIdle(AlarmManager.ELAPSED_REALTIME_WAKEUP, at, pending(ctx))
        } else {
            am.set(AlarmManager.ELAPSED_REALTIME_WAKEUP, at, pending(ctx))
        }
        Prefs.setNextRunAt(ctx, System.currentTimeMillis() + delay)
    }

    /** Ak plán chýba alebo dávno uplynul (napr. po vynútenom zastavení), obnoví ho. */
    fun ensureScheduled(ctx: Context) {
        val next = Prefs.nextRunAt(ctx)
        val now = System.currentTimeMillis()
        if (next == 0L || next < now - 2 * 60_000L) {
            requestUpdate(ctx)
        }
    }

    fun cancel(ctx: Context) {
        (ctx.getSystemService(Context.ALARM_SERVICE) as AlarmManager).cancel(pending(ctx))
        Prefs.setNextRunAt(ctx, 0L)
    }

    /** Asynchrónne vyžiada aktualizáciu cez UpdateReceiver. */
    fun requestUpdate(ctx: Context) {
        ctx.sendBroadcast(Intent(ctx, UpdateReceiver::class.java).setAction(UpdateReceiver.ACTION_REFRESH))
    }
}
