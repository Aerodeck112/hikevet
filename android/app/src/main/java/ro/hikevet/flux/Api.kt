package ro.hikevet.flux

import org.json.JSONObject
import java.io.OutputStreamWriter
import java.net.HttpURLConnection
import java.net.URL

/** Cereri simple catre server, fara biblioteci. Se apeleaza doar din fire de executie de fundal. */
object Api {
    class Error(val status: Int, message: String) : Exception(message)

    fun request(prefs: Prefs, method: String, path: String, body: JSONObject? = null): JSONObject {
        val conn = URL(prefs.server + path).openConnection() as HttpURLConnection
        conn.requestMethod = method
        conn.connectTimeout = 10000
        conn.readTimeout = 15000
        conn.setRequestProperty("Accept", "application/json")
        conn.setRequestProperty("User-Agent", userAgent())
        prefs.token?.let { conn.setRequestProperty("X-Staff-Device", it) }
        if (body != null) {
            conn.doOutput = true
            conn.setRequestProperty("Content-Type", "application/json")
            OutputStreamWriter(conn.outputStream, Charsets.UTF_8).use { it.write(body.toString()) }
        }
        val status = conn.responseCode
        val text = (if (status in 200..299) conn.inputStream else conn.errorStream)?.bufferedReader()?.use { it.readText() } ?: ""
        conn.disconnect()
        val json = try { JSONObject(text) } catch (e: Exception) { JSONObject() }
        if (status !in 200..299) throw Error(status, json.optString("message", "Serverul a răspuns $status."))
        return json
    }

    fun userAgent(): String = "HiKeVetFlux/${BuildConfig.VERSION_NAME} (Android ${android.os.Build.VERSION.RELEASE}; ${android.os.Build.MODEL})"
}
