package sk.esp32dth.widget

import android.app.PendingIntent
import android.appwidget.AppWidgetManager
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.view.View
import android.widget.RemoteViews
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

/** Vykresľuje 3 widgety: Kompakt, Detail, Všetky senzory. */
object WidgetRenderer {

    val PROVIDERS: List<Pair<Class<*>, Int>> = listOf(
        WCompact::class.java to 1,
        WDetail::class.java to 2,
        WOverview::class.java to 3,
    )

    val NAMES = mapOf(1 to "Kompakt", 2 to "Detail", 3 to "Všetky senzory")

    private val LAYOUTS = mapOf(1 to R.layout.widget_compact, 2 to R.layout.widget_detail, 3 to R.layout.widget_overview)

    private val sk = Locale("sk", "SK")
    private val hhmm = SimpleDateFormat("HH:mm", sk)
    private val dayHhmm = SimpleDateFormat("d. M. HH:mm", sk)

    /**
     * Skutočná veľkosť widgetu v dp pre aktuálnu orientáciu.
     * Android 12+: presné rozmery z OPTION_APPWIDGET_SIZES; staršie: na výšku MIN_WIDTH × MAX_HEIGHT, na šírku MAX_WIDTH × MIN_HEIGHT.
     */
    fun widgetSizeDp(ctx: Context, o: android.os.Bundle): Pair<Int, Int> {
        val portrait = ctx.resources.configuration.orientation != android.content.res.Configuration.ORIENTATION_LANDSCAPE
        if (android.os.Build.VERSION.SDK_INT >= 31) {
            @Suppress("DEPRECATION")
            val sizes = o.getParcelableArrayList<android.util.SizeF>(AppWidgetManager.OPTION_APPWIDGET_SIZES)
            if (!sizes.isNullOrEmpty()) {
                val s = if (portrait) sizes.maxByOrNull { it.height }!! else sizes.maxByOrNull { it.width }!!
                return s.width.toInt().coerceAtLeast(110) to s.height.toInt().coerceAtLeast(80)
            }
        }
        val minW = o.getInt(AppWidgetManager.OPTION_APPWIDGET_MIN_WIDTH)
        val maxW = o.getInt(AppWidgetManager.OPTION_APPWIDGET_MAX_WIDTH)
        val minH = o.getInt(AppWidgetManager.OPTION_APPWIDGET_MIN_HEIGHT)
        val maxH = o.getInt(AppWidgetManager.OPTION_APPWIDGET_MAX_HEIGHT)
        val w = (if (portrait) minW else maxW).takeIf { it > 0 } ?: maxOf(minW, maxW).takeIf { it > 0 } ?: 320
        val h = (if (portrait) maxH else minH).takeIf { it > 0 } ?: maxOf(minH, maxH).takeIf { it > 0 } ?: 220
        return w to h
    }

    fun allWidgetIds(ctx: Context): List<Int> {
        val mgr = AppWidgetManager.getInstance(ctx)
        return PROVIDERS.flatMap { (cls, _) -> mgr.getAppWidgetIds(ComponentName(ctx, cls)).toList() }
    }

    fun kindOf(ctx: Context, id: Int): Int? {
        val provider = AppWidgetManager.getInstance(ctx).getAppWidgetInfo(id)?.provider?.className ?: return null
        return PROVIDERS.firstOrNull { it.first.name == provider }?.second
    }

    fun renderAll(ctx: Context) {
        val mgr = AppWidgetManager.getInstance(ctx)
        val snap = snapshot(ctx)
        for ((cls, kind) in PROVIDERS) {
            for (id in mgr.getAppWidgetIds(ComponentName(ctx, cls))) render(ctx, mgr, id, kind, snap)
        }
    }

    fun snapshot(ctx: Context): Snapshot? {
        val json = Prefs.json(ctx) ?: return null
        return try { Snapshot.parse(json, Prefs.fetchedAt(ctx)) } catch (e: Exception) { null }
    }

    private fun time(t: Long): String {
        if (t <= 0) return "–"
        return if (System.currentTimeMillis() - t < 20 * 3600_000L) hhmm.format(Date(t)) else dayHhmm.format(Date(t))
    }

    private fun place(d: Dev): String {
        val parts = listOf(d.placeName, d.location).filter { it.isNotBlank() }
        return if (parts.isEmpty()) "@" + d.slug else parts.joinToString(" · ")
    }

    private fun title(d: Dev) = (if (d.placeEmoji.isNotBlank()) d.placeEmoji + " " else "") + d.name

    /** Text do riadku s tipom: aktívne hlásenie má prednosť pred tipom. */
    private fun tipLine(snap: Snapshot, d: Dev): String? {
        val a = snap.alertFor(d)
        if (a != null) return (if (a.level == "danger") "⛔ " else "⚠️ ") + a.title + " – " + a.message
        if (d.sunWarning) return "☀️ Senzor je na slnku – ukazuje viac ako vzduch"
        return d.tip
    }

    fun render(ctx: Context, mgr: AppWidgetManager, id: Int, kind: Int, snap: Snapshot? = snapshot(ctx)) {
        val rv = RemoteViews(ctx.packageName, LAYOUTS.getValue(kind))
        val density = ctx.resources.displayMetrics.density
        val o = mgr.getAppWidgetOptions(id)
        val (wDp, hDp) = widgetSizeDp(ctx, o)
        // menšie rozlíšenie bitmáp, aby sa zmestili do limitu pre widgety
        // kreslíme v plnom rozlíšení displeja – graf sa pri roztiahnutí nerozmaže
        val scale = density.coerceIn(1f, 4f)
        val flags = Prefs.widgetOptions(ctx, id, kind)

        bindClicks(ctx, rv, id, snap)
        clock(rv, flags)

        val msg = when {
            !Prefs.isConfigured(ctx) -> "Ťukni a nastav aplikáciu"
            snap == null -> Prefs.error(ctx) ?: "Načítavam…"
            else -> null
        }
        if (msg != null || snap == null) {
            empty(rv, kind, msg ?: "Načítavam…")
            mgr.updateAppWidget(id, rv)
            return
        }

        if (kind == 3) {
            overview(ctx, rv, snap, wDp, scale)
            updated(rv, flags, snap, null, ctx, kind, wDp)
            mgr.updateAppWidget(id, rv)
            return
        }

        val d = snap.device(Prefs.widgetDevice(ctx, id))
        if (d == null) {
            empty(rv, kind, "Žiadne zariadenie")
            mgr.updateAppWidget(id, rv)
            return
        }

        rv.setViewVisibility(R.id.rowPlace, if (flags and Opt.PLACE != 0) View.VISIBLE else View.GONE)
        setFlip(ctx, rv, R.id.tPlaceFlip, place(d), wDp - 28f - 20f, 11f, 0xDDFFFFFF.toInt())
        rv.setTextViewText(R.id.tTemp, Fmt.temp(d.temp, false))
        rv.setTextViewText(R.id.tHum, Fmt.hum(d.hum).replace(" %", "%").let { if (kind == 2) it.removeSuffix("%") else it })

        when (kind) {
            1 -> {
                rv.setTextViewText(R.id.tName, title(d) + if (d.online) "" else " · offline")
                rv.setImageViewResource(R.id.iDot, if (d.online) R.drawable.dot_online else R.drawable.dot_offline)
                val tr = Fmt.trend(d.trendT, "° / h")
                val today = if (d.tMin != null && flags and Opt.EXTRA != 0) "dnes ${Fmt.temp(d.tMin)}–${Fmt.temp(d.tMax)}" else ""
                rv.setTextViewText(R.id.tTrend, listOf(tr, today).filter { it.isNotBlank() }.joinToString("  ·  "))
                val line = tipLine(snap, d)
                val hasAlert = snap.alertFor(d) != null
                val ins = (flags and Opt.INSIGHTS != 0 || hasAlert) && line != null
                rv.setViewVisibility(R.id.tTip, if (ins) View.VISIBLE else View.GONE)
                if (ins) {
                    val vs = if (hasAlert) "" else d.vsYesterdayT?.let { " · oproti včera ${Fmt.delta(it, "°")}" } ?: ""
                    setFlip(ctx, rv, R.id.tTipFlip, line + vs, wDp - 28f - 20f, 11f, 0xF2FFFFFF.toInt())
                    rv.setInt(R.id.tTip, "setBackgroundResource", if (hasAlert) R.drawable.bg_tile_alert else R.drawable.bg_tile)
                }
                val fixed = 150 + (if (ins) 28 else 0) + (if (flags and Opt.PLACE != 0) 18 else 0) + (if (flags and (Opt.TIME or Opt.DATE) != 0) 34 else 0) - 50
                val bw = ((wDp - 28) * scale).toInt()
                val bh = ((hDp - fixed * 0.9f).coerceAtLeast(44f) * scale).toInt()
                rv.setImageViewBitmap(R.id.imgChart, Bitmaps.chart(d.sparkT, d.sparkH, bw, bh, scale))
            }
            2 -> {
                rv.setTextViewText(R.id.tName, title(d))
                rv.setTextViewText(R.id.tStatus, if (d.online) "● online" else "● offline")
                rv.setTextColor(R.id.tStatus, if (d.online) 0xFF22C55E.toInt() else 0xFFEF4444.toInt())
                rv.setInt(R.id.tStatus, "setBackgroundResource", if (d.online) R.drawable.bg_pill_ok else R.drawable.bg_pill_off)
                rv.setTextViewText(R.id.tTrendT, Fmt.trend(d.trendT, "° / h").ifBlank { " " })
                rv.setTextViewText(R.id.tTrendH, Fmt.trend(d.trendH, "% / h").ifBlank { " " })
                val extra = flags and Opt.EXTRA != 0
                rv.setViewVisibility(R.id.rowStats, if (extra) View.VISIBLE else View.GONE)
                rv.setTextViewText(R.id.tMinMax, if (d.tMin != null) "${Fmt.temp(d.tMin)}–${Fmt.temp(d.tMax)}" else "–")
                rv.setTextViewText(R.id.tDew, Fmt.temp(d.dew) + "C")
                rv.setTextViewText(R.id.tComfort, d.comfort ?: "–")
                val ins = flags and Opt.INSIGHTS != 0
                rv.setViewVisibility(R.id.rowStats2, if (ins) View.VISIBLE else View.GONE)
                val line = tipLine(snap, d)
                val hasAlert = snap.alertFor(d) != null
                rv.setViewVisibility(R.id.tTip, if ((ins || hasAlert) && line != null) View.VISIBLE else View.GONE)
                rv.setInt(R.id.tTip, "setBackgroundResource", if (hasAlert) R.drawable.bg_tile_alert else R.drawable.bg_tile)
                rv.setTextViewText(R.id.tVsY, Fmt.delta(d.vsYesterdayT, "°C"))
                rv.setTextViewText(R.id.tFeels, Fmt.temp(d.feelsLike) + "C")
                rv.setTextViewText(R.id.tAbs, d.absHumidity?.let { String.format(sk, "%.1f g/m³", it) } ?: "–")
                if (line != null) setFlip(ctx, rv, R.id.tTipFlip, line, wDp - 28f - 20f, 11f, 0xF2FFFFFF.toInt())
                rv.setTextColor(R.id.tComfort, when (d.comfortState) { "bad" -> 0xFFFCA5A5.toInt(); "warn" -> 0xFFFCD34D.toInt(); else -> 0xFFFFFFFF.toInt() })
                val fixed = 205 + (if (extra) 52 else 0) + (if (ins) 80 else 0) + (if (flags and Opt.PLACE != 0) 18 else 0) +
                    (if (flags and (Opt.TIME or Opt.DATE) != 0) 40 else 0) - 40
                val bw = ((wDp - 28) * scale).toInt()
                val bh = ((hDp - fixed * 0.9f).coerceAtLeast(56f) * scale).toInt()
                rv.setImageViewBitmap(R.id.imgChart, Bitmaps.chart(d.sparkT, d.sparkH, bw, bh, scale))
            }
        }
        updated(rv, flags, snap, d, ctx, kind, wDp)
        mgr.updateAppWidget(id, rv)
    }

    /**
     * Text v riadku widgetu (flipId = ViewFlipper vo vnútri orezávacieho rámu).
     * Ak sa zmestí, je to obyčajný statický text. Ak sa naozaj nezmestí, beží ako <marquee>:
     * text sa vykreslí ako nekonečný pás „text • text • …“, ViewFlipper sa roztiahne na 2× šírku riadku
     * a každý jeho úsek (2× šírka) sa jedinou lineárnou animáciou posunie presne o šírku riadku.
     * Nasledujúci úsek začína presne tam, kde predchádzajúci skončil → plynulý pohyb bez skokov a prekrývania.
     * Nepotrebuje animáciu odchádzajúceho úseku (Nova a niektoré launchery ju nespúšťajú).
     */
    private fun setFlip(ctx: Context, rv: RemoteViews, flipId: Int, text: String, availDp: Float, sp: Float, color: Int) {
        rv.removeAllViews(flipId)
        val dm = ctx.resources.displayMetrics
        val paint = android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply {
            textSize = android.util.TypedValue.applyDimension(android.util.TypedValue.COMPLEX_UNIT_SP, sp, dm)
            this.color = color
        }
        val fitPx = (availDp * dm.density).toInt().coerceIn(60, 1400)
        // pás radšej o kúsok širší ako odhad riadku – vtedy nikdy nevznikne prázdne miesto pri pravom okraji
        val widthPx = (fitPx * 1.08f).toInt()
        val textW = paint.measureText(text)

        if (text.isEmpty() || textW <= fitPx || android.os.Build.VERSION.SDK_INT < 31) {
            val item = RemoteViews(ctx.packageName, R.layout.flip_item)
            item.setTextViewText(R.id.flipText, text)
            item.setTextViewTextSize(R.id.flipText, android.util.TypedValue.COMPLEX_UNIT_SP, sp)
            item.setTextColor(R.id.flipText, color)
            rv.addView(flipId, item)
            return
        }

        // Dĺžka pásu musí byť násobkom šírky riadku – zvolíme počet opakovaní textu s najkratšou medzerou.
        val fm = paint.fontMetrics
        val h = kotlin.math.ceil(fm.descent - fm.ascent + 2 * dm.density).toInt()
        val minGap = 32 * dm.density
        var bestReps = 1
        var bestPages = kotlin.math.ceil((textW + minGap) / widthPx).toInt()
        var bestGap = bestPages * widthPx - textW
        for (m in 2..4) {
            val pagesM = kotlin.math.ceil(m * (textW + minGap) / widthPx).toInt()
            if (pagesM > 6) break
            val gapM = pagesM * widthPx / m.toFloat() - textW
            if (gapM < bestGap) { bestReps = m; bestPages = pagesM; bestGap = gapM }
        }
        val period = textW + bestGap
        val baseline = -fm.ascent + dm.density
        val sep = android.graphics.Paint(paint).apply { alpha = (paint.alpha * 0.45f).toInt() }
        val dotW = sep.measureText("•")

        if (android.os.Build.VERSION.SDK_INT >= 31) {
            rv.setViewLayoutWidth(flipId, 2f * widthPx, android.util.TypedValue.COMPLEX_UNIT_PX)
        }
        for (i in 0 until bestPages) {
            // úsek i = pás od i·W po i·W + 2W (cyklicky)
            val bmp = android.graphics.Bitmap.createBitmap(2 * widthPx, h, android.graphics.Bitmap.Config.ARGB_8888)
            val c = android.graphics.Canvas(bmp)
            val start = i * widthPx.toFloat()
            // pás je periodický (perióda = text + medzera) a jeho dĺžka je násobkom periódy,
            // takže stačí kresliť kópie textu na násobkoch periódy – prechod z konca na začiatok je plynulý
            var k = kotlin.math.floor(start / period).toInt() - 1
            while (k * period - start <= 2 * widthPx) {
                val x = k * period - start
                c.drawText(text, x, baseline, paint)
                c.drawText("•", x + textW + (bestGap - dotW) / 2f, baseline, sep)
                k++
            }
            val item = RemoteViews(ctx.packageName, R.layout.flip_image)
            item.setImageViewBitmap(R.id.flipImage, bmp)
            rv.addView(flipId, item)
        }
    }

    private fun clock(rv: RemoteViews, flags: Int) {
        val t = flags and Opt.TIME != 0
        val dt = flags and Opt.DATE != 0
        rv.setViewVisibility(R.id.grpTime, if (t) View.VISIBLE else View.GONE)
        rv.setViewVisibility(R.id.grpDate, if (dt) View.VISIBLE else View.INVISIBLE)
    }

    private fun updated(rv: RemoteViews, flags: Int, snap: Snapshot, d: Dev?, ctx: Context, kind: Int, wDp: Int) {
        val on = flags and Opt.UPDATED != 0
        val text = if (!on) "" else {
            val measured = d?.ageSec?.let { snap.fetchedAt - it * 1000 }
            val err = if (Prefs.fails(ctx) > 0) " · bez spojenia" else ""
            "Aktualizované ${time(snap.fetchedAt)}" + (measured?.let { " · meranie ${time(it)}" } ?: "") + err
        }
        if (kind == 1) {
            // Kompakt: riadok zdieľa miesto s názvom zariadenia – obyčajný text
            rv.setTextViewText(R.id.tUpdatedAt, text)
        } else {
            setFlip(ctx, rv, R.id.tUpdatedAtFlip, text, wDp - 28f - 15f, 10f, 0x99FFFFFF.toInt())
        }
    }

    private fun overview(ctx: Context, rv: RemoteViews, snap: Snapshot, wDp: Int, scale: Float) {
        val rows = listOf(
            arrayOf(R.id.row1, R.id.r1Dot, R.id.r1Name, R.id.r1Place, R.id.r1Spark, R.id.r1Temp, R.id.r1Hum),
            arrayOf(R.id.row2, R.id.r2Dot, R.id.r2Name, R.id.r2Place, R.id.r2Spark, R.id.r2Temp, R.id.r2Hum),
            arrayOf(R.id.row3, R.id.r3Dot, R.id.r3Name, R.id.r3Place, R.id.r3Spark, R.id.r3Temp, R.id.r3Hum),
            arrayOf(R.id.row4, R.id.r4Dot, R.id.r4Name, R.id.r4Place, R.id.r4Spark, R.id.r4Temp, R.id.r4Hum),
        )
        val placeFlips = intArrayOf(R.id.r1PlaceFlip, R.id.r2PlaceFlip, R.id.r3PlaceFlip, R.id.r4PlaceFlip)
        val online = snap.devices.count { it.online }
        val nAlerts = snap.alerts.size
        rv.setTextViewText(R.id.tCount, if (nAlerts > 0) "⚠️ $nAlerts hlásení" else "$online / ${snap.devices.size} online")
        val allOk = online == snap.devices.size && snap.devices.isNotEmpty() && nAlerts == 0
        rv.setTextColor(R.id.tCount, if (allOk) 0xFF22C55E.toInt() else 0xFFF59E0B.toInt())
        rv.setInt(R.id.tCount, "setBackgroundResource", if (allOk) R.drawable.bg_pill_ok else R.drawable.bg_pill_off)
        rv.setViewVisibility(R.id.tEmpty, if (snap.devices.isEmpty()) View.VISIBLE else View.GONE)
        val sw = ((wDp * 0.26f) * scale).toInt()
        val sh = (28 * scale).toInt()
        rows.forEachIndexed { i, ids ->
            val d = snap.devices.getOrNull(i)
            if (d == null) {
                rv.setViewVisibility(ids[0], View.GONE)
            } else {
                rv.setViewVisibility(ids[0], View.VISIBLE)
                rv.setImageViewResource(ids[1], if (d.online) R.drawable.dot_online else R.drawable.dot_offline)
                val alert = snap.alertFor(d)
                rv.setTextViewText(ids[2], title(d) + if (alert != null) " ⚠️" else "")
                setFlip(ctx, rv, placeFlips[i], place(d), (wDp - 28f - 20f - 16f - 56f - 14f) * 1.2f / 2.2f - 13f, 10f, 0xAAFFFFFF.toInt())
                rv.setImageViewBitmap(ids[4], Bitmaps.spark(d.sparkT, Bitmaps.TEMP, sw, sh))
                val arrow = when {
                    d.trendT == null || kotlin.math.abs(d.trendT) < 0.1 -> ""
                    d.trendT > 0 -> " ↗"
                    else -> " ↘"
                }
                rv.setTextViewText(ids[5], Fmt.temp(d.temp) + arrow)
                rv.setTextViewText(ids[6], Fmt.hum(d.hum))
            }
        }
    }

    private fun empty(rv: RemoteViews, kind: Int, msg: String) {
        if (kind == 3) {
            rv.setViewVisibility(R.id.tEmpty, View.VISIBLE)
            rv.setTextViewText(R.id.tEmpty, msg)
        } else {
            rv.setTextViewText(R.id.tName, msg)
            rv.removeAllViews(R.id.tPlaceFlip)
        }
    }

    private fun bindClicks(ctx: Context, rv: RemoteViews, id: Int, snap: Snapshot?) {
        val flags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        val open: PendingIntent = if (Prefs.isConfigured(ctx)) {
            val url = snap?.dashboardUrl?.takeIf { it.isNotBlank() } ?: (Prefs.server(ctx) + "index.php")
            PendingIntent.getActivity(ctx, 1000 + id, Intent(Intent.ACTION_VIEW, Uri.parse(url)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK), flags)
        } else {
            PendingIntent.getActivity(ctx, 1000 + id, Intent(ctx, SettingsActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK), flags)
        }
        rv.setOnClickPendingIntent(R.id.root, open)
        val refresh = Intent(ctx, UpdateReceiver::class.java).setAction(UpdateReceiver.ACTION_REFRESH)
        rv.setOnClickPendingIntent(R.id.btnRefresh, PendingIntent.getBroadcast(ctx, 9001, refresh, flags))
    }
}
