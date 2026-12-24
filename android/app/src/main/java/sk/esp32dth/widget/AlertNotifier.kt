package sk.esp32dth.widget

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build

/** Pošle notifikáciu pre každé nové hlásenie zo servera (každé len raz). */
object AlertNotifier {
    private const val CHANNEL = "alerts"

    fun notifyNew(ctx: Context, snap: Snapshot) {
        val seen = Prefs.seenAlerts(ctx)
        val current = snap.alerts.map { it.id }.toSet()
        val fresh = snap.alerts.filter { it.id !in seen }
        // zapamätáme si len aktuálne (staré, už vyriešené sa zabudnú)
        Prefs.setSeenAlerts(ctx, current)
        if (fresh.isEmpty() || !Prefs.alertNotifications(ctx)) return

        val nm = ctx.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            nm.createNotificationChannel(NotificationChannel(CHANNEL, "Hlásenia zo senzorov", NotificationManager.IMPORTANCE_HIGH).apply {
                description = "Mráz, prehriatie, pleseň, nedostupné zariadenie…"
            })
        }
        val url = (snap.dashboardUrl.ifBlank { Prefs.server(ctx) + "index.php" }).replace("index.php", "alerts.php")
        val open = PendingIntent.getActivity(ctx, 77, Intent(Intent.ACTION_VIEW, Uri.parse(url)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        for (a in fresh.take(5)) {
            val b = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) Notification.Builder(ctx, CHANNEL) else Notification.Builder(ctx)
            val n = b.setSmallIcon(R.drawable.ic_notify)
                .setContentTitle("${a.emoji} ${a.device}: ${a.title}".trim())
                .setContentText(a.message)
                .setStyle(Notification.BigTextStyle().bigText(a.message))
                .setContentIntent(open)
                .setAutoCancel(true)
                .build()
            try { nm.notify(5000 + a.id, n) } catch (e: SecurityException) { /* bez povolenia na notifikácie */ }
        }
    }
}
