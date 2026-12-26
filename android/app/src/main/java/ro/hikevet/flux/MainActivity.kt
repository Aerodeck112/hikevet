package ro.hikevet.flux

import android.annotation.SuppressLint
import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.graphics.Color
import android.graphics.Typeface
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.SystemClock
import android.provider.Settings
import android.text.InputType
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.view.WindowManager
import android.webkit.JavascriptInterface
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Button
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.TextView
import com.google.firebase.messaging.FirebaseMessaging
import org.json.JSONObject
import kotlin.concurrent.thread

/**
 * Ecranul echipei: pagina /flux a platformei, deschisa cu tokenul telefonului. Aplicatia adauga doar ce nu poate
 * face o pagina web: modul kiosk, alarma la volum maxim, notificarile push si actualizarea automata.
 */
class MainActivity : Activity() {
    private lateinit var prefs: Prefs
    private lateinit var root: FrameLayout
    private var web: WebView? = null
    private var maintenanceBar: View? = null
    private var lastConfig = 0L
    private var taps = 0
    private var firstTap = 0L

    private val ink = Color.parseColor("#1F1638")
    private val yellow = Color.parseColor("#FFC21F")

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        prefs = Prefs(this)
        Kiosk.applyPolicies(this)
        root = FrameLayout(this).apply { setBackgroundColor(ink) }
        setContentView(root)
        if (!Kiosk.isOwner(this) && Build.VERSION.SDK_INT >= 33) {
            requestPermissions(arrayOf(android.Manifest.permission.POST_NOTIFICATIONS), 1)
        }
        route()
    }

    override fun onResume() {
        super.onResume()
        Kiosk.enter(this)
        updateMaintenanceBar()
        web?.onResume()
        if (prefs.token != null && SystemClock.elapsedRealtime() - lastConfig > 10 * 60 * 1000) loadConfig()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        // Adus in fata de o notificare: pagina citeste imediat starea (si porneste alarma daca e cazul).
        web?.evaluateJavascript("window.dispatchEvent(new Event('focus')); document.dispatchEvent(new Event('visibilitychange'));", null)
    }

    @Deprecated("Deprecated in Java")
    override fun onBackPressed() {
        web?.takeIf { it.canGoBack() }?.goBack()
    }

    private fun route() {
        root.removeAllViews()
        web = null
        when {
            prefs.token != null -> showWeb()
            prefs.pairingCode != null -> pair(prefs.pairingCode!!, prefs.deviceName ?: "")
            else -> showPairing(null)
        }
    }

    // ---------- activare ----------
    private fun pair(code: String, name: String) {
        showMessage("Se activează telefonul…")
        thread {
            try {
                val res = Api.request(prefs, "POST", "/flux/aplicatie/activare",
                    JSONObject().put("code", code).put("name", name).put("app_version", BuildConfig.VERSION_NAME))
                prefs.token = res.getString("token")
                prefs.pairingCode = null
                prefs.pushSent = false
                runOnUiThread { route(); loadConfig() }
            } catch (e: Exception) {
                prefs.pairingCode = null
                runOnUiThread { showPairing(e.message ?: "Nu s-a putut activa telefonul.") }
            }
        }
    }

    private fun showPairing(error: String?) {
        root.removeAllViews()
        val box = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(dp(24), dp(48), dp(24), dp(24)) }
        box.addView(text("Activează telefonul", 28f, Color.WHITE, true))
        box.addView(text("În admin, la Flux clinic → Telefoane echipă și setări, apăsați „Cod de activare” și scrieți aici cele 6 cifre.", 16f, Color.parseColor("#D9D4E8"), false).apply { setPadding(0, dp(8), 0, dp(16)) })
        val server = edit(prefs.server, InputType.TYPE_TEXT_VARIATION_URI)
        val code = edit("", InputType.TYPE_CLASS_NUMBER).apply { hint = "Cod de activare" }
        val name = edit(prefs.deviceName ?: "", InputType.TYPE_CLASS_TEXT).apply { hint = "Numele telefonului (opțional)" }
        box.addView(text("Adresa clinicii", 14f, Color.WHITE, true)); box.addView(server)
        box.addView(text("Cod de activare", 14f, Color.WHITE, true)); box.addView(code)
        box.addView(text("Numele telefonului", 14f, Color.WHITE, true)); box.addView(name)
        if (error != null) box.addView(text(error, 15f, Color.parseColor("#FFB4C4"), true).apply { setPadding(0, dp(8), 0, 0) })
        box.addView(Button(this).apply {
            this.text = "Activează"
            setBackgroundColor(yellow); setTextColor(ink); textSize = 18f
            setOnClickListener {
                val url = server.text.toString().trim().trimEnd('/')
                if (!url.startsWith("https://")) { showPairing("Adresa trebuie să înceapă cu https://"); return@setOnClickListener }
                prefs.server = url
                pair(code.text.toString().filter { it.isDigit() }, name.text.toString().trim())
            }
        }, LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(56)).apply { topMargin = dp(20) })
        root.addView(box)
        addCornerTarget()
    }

    // ---------- pagina echipei ----------
    @SuppressLint("SetJavaScriptEnabled")
    private fun showWeb() {
        root.removeAllViews()
        val w = WebView(this)
        w.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            mediaPlaybackRequiresUserGesture = false
            userAgentString = "$userAgentString ${Api.userAgent()}"
            setSupportZoom(false)
        }
        w.addJavascriptInterface(Bridge(), "HiKeVetApp")
        w.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
                // Doar paginile clinicii; orice alt link ramane blocat in modul kiosk.
                return Uri.parse(request.url.toString()).host != Uri.parse(prefs.server).host
            }

            override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
                if (request.isForMainFrame) {
                    view.loadDataWithBaseURL(null, offlinePage(), "text/html", "utf-8", null)
                    view.postDelayed({ open(view) }, 8000)
                }
            }
        }
        root.addView(w, FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT))
        web = w
        open(w)
        addCornerTarget()
        updateMaintenanceBar()
    }

    private fun open(w: WebView) {
        w.loadUrl(prefs.server + "/flux/", mapOf("X-Staff-Device" to (prefs.token ?: "")))
    }

    private fun offlinePage() = """<html><body style="background:#1F1638;color:#fff;font-family:sans-serif;padding:48px 24px">
        <h1>Fără conexiune</h1><p>Telefonul nu ajunge la server. Verificați Wi-Fi-ul. Reîncerc singur.</p></body></html>"""

    /** Configurarea de la server: Firebase pentru push si versiunea aplicatiei. */
    private fun loadConfig() {
        lastConfig = SystemClock.elapsedRealtime()
        thread {
            try {
                val c = Api.request(prefs, "GET", "/flux/aplicatie/config?app_version=" + BuildConfig.VERSION_NAME)
                c.optJSONObject("firebase")?.let { fb ->
                    prefs.firebase = fb.toString()
                    runOnUiThread {
                        if ((application as FluxApplication).initFirebase(fb.toString())) {
                            FirebaseMessaging.getInstance().token.addOnSuccessListener { t ->
                                if (t != prefs.pushToken) { prefs.pushToken = t; prefs.pushSent = false }
                                FluxMessagingService.sendToken(prefs)
                            }
                        }
                    }
                }
                c.optJSONObject("app")?.let { a -> Updater.maybeUpdate(this, prefs, a.optInt("version_code"), a.optString("url"), a.optString("sha256")) }
            } catch (e: Api.Error) {
                if (e.status == 401) runOnUiThread { prefs.token = null; route() }
            } catch (e: Exception) {
                lastConfig = 0
            }
        }
    }

    // ---------- mentenanta (7 atingeri in coltul din stanga sus) ----------
    private fun addCornerTarget() {
        val target = View(this).apply {
            setOnClickListener {
                val now = SystemClock.elapsedRealtime()
                if (now - firstTap > 5000) { firstTap = now; taps = 0 }
                if (++taps >= 7) { taps = 0; askMaintenance() }
            }
        }
        root.addView(target, FrameLayout.LayoutParams(dp(64), dp(64), Gravity.TOP or Gravity.START))
    }

    private fun askMaintenance() {
        val input = edit("", InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_VARIATION_PASSWORD).apply { hint = "Cod de mentenanță"; setTextColor(Color.BLACK) }
        AlertDialog.Builder(this).setTitle("Mentenanță").setMessage("Scoate telefonul din modul kiosk pentru 30 de minute.")
            .setView(input).setNegativeButton("Renunță", null)
            .setPositiveButton("Continuă") { _, _ ->
                val code = input.text.toString()
                thread {
                    val result = runCatching { Api.request(prefs, "POST", "/flux/aplicatie/mentenanta", JSONObject().put("code", code)) }
                    runOnUiThread {
                        if (result.isSuccess) {
                            Kiosk.leave(this)
                            updateMaintenanceBar()
                            runCatching { startActivity(Intent(Settings.ACTION_SETTINGS)) }
                        } else {
                            AlertDialog.Builder(this).setMessage(result.exceptionOrNull()?.message ?: "Cod greșit.").setPositiveButton("OK", null).show()
                        }
                    }
                }
            }.show()
    }

    private fun updateMaintenanceBar() {
        maintenanceBar?.let { root.removeView(it) }
        maintenanceBar = null
        if (!prefs.inMaintenance) return
        val bar = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL; setBackgroundColor(yellow); setPadding(dp(12), dp(8), dp(12), dp(8)); gravity = Gravity.CENTER_VERTICAL
            addView(text("Mentenanță (fără kiosk)", 14f, ink, true), LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f))
            addView(Button(context).apply { text = "Setări"; setOnClickListener { runCatching { startActivity(Intent(Settings.ACTION_SETTINGS)) } } })
            addView(Button(context).apply { text = "Revino"; setOnClickListener { Kiosk.endMaintenance(this@MainActivity); updateMaintenanceBar() } })
        }
        root.addView(bar, FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.BOTTOM))
        maintenanceBar = bar
    }

    // ---------- puntea cu pagina ----------
    inner class Bridge {
        @JavascriptInterface fun alarm(urgent: Boolean) = runOnUiThread {
            Alarm.keep(this@MainActivity)
            window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        }

        @JavascriptInterface fun stopAlarm() = runOnUiThread {
            Alarm.stop(this@MainActivity)
            window.clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        }

        @JavascriptInterface fun beep(urgent: Boolean) = runOnUiThread { Alarm.beep(this@MainActivity, urgent) }

        @JavascriptInterface fun setUser(name: String) { /* rezervat: afisaj nativ, rapoarte */ }

        @JavascriptInterface fun version(): String = BuildConfig.VERSION_NAME
    }

    // ---------- ajutoare de interfata ----------
    private fun showMessage(message: String) {
        root.removeAllViews()
        root.addView(text(message, 20f, Color.WHITE, true).apply { gravity = Gravity.CENTER },
            FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT))
    }

    private fun text(s: String, size: Float, color: Int, bold: Boolean) = TextView(this).apply {
        text = s; textSize = size; setTextColor(color); if (bold) setTypeface(typeface, Typeface.BOLD); setPadding(0, dp(6), 0, dp(4))
    }

    private fun edit(value: String, type: Int) = EditText(this).apply {
        setText(value); inputType = type; setTextColor(Color.WHITE); setHintTextColor(Color.parseColor("#9C94B8")); textSize = 18f
    }

    private fun dp(v: Int) = (v * resources.displayMetrics.density).toInt()
}
