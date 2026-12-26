package ro.hikevet.flux

import android.content.Context
import android.media.AudioAttributes
import android.media.AudioManager
import android.media.MediaPlayer
import android.media.RingtoneManager
import android.os.Handler
import android.os.Looper
import android.os.VibrationEffect
import android.os.VibratorManager

/**
 * Sunetul de urgenta: alarma telefonului, la volum maxim pe canalul de alarma (merge si pe silentios), cu vibratie,
 * pana cand cineva preia sarcina. Pagina echipei il porneste si il opreste; notificarea push il porneste pentru 30 s.
 */
object Alarm {
    private var player: MediaPlayer? = null
    private val handler = Handler(Looper.getMainLooper())
    private val autoStop = Runnable { stop(appContext ?: return@Runnable) }
    private var appContext: Context? = null

    @Synchronized
    fun ring(context: Context, autoStopMs: Long = 0) {
        val ctx = context.applicationContext
        appContext = ctx
        handler.removeCallbacks(autoStop)
        if (autoStopMs > 0) handler.postDelayed(autoStop, autoStopMs)
        if (player?.isPlaying == true) return
        val audio = ctx.getSystemService(AudioManager::class.java)
        runCatching { audio.setStreamVolume(AudioManager.STREAM_ALARM, audio.getStreamMaxVolume(AudioManager.STREAM_ALARM), 0) }
        val uri = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_ALARM) ?: RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE)
        player = runCatching {
            MediaPlayer().apply {
                setAudioAttributes(AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ALARM).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build())
                setDataSource(ctx, uri)
                isLooping = true
                prepare()
                start()
            }
        }.getOrNull()
        vibrator(ctx)?.vibrate(VibrationEffect.createWaveform(longArrayOf(0, 700, 300, 700, 300, 700, 1200), 0))
    }

    /** Pagina confirma ca urgenta e inca nepreluata: suna fara oprire automata. */
    fun keep(context: Context) = ring(context, 0)

    @Synchronized
    fun stop(context: Context) {
        handler.removeCallbacks(autoStop)
        runCatching { player?.stop() }
        runCatching { player?.release() }
        player = null
        vibrator(context.applicationContext)?.cancel()
    }

    /** Semnal scurt pentru alertele obisnuite. */
    fun beep(context: Context, urgent: Boolean) {
        val ctx = context.applicationContext
        val uri = RingtoneManager.getDefaultUri(if (urgent) RingtoneManager.TYPE_ALARM else RingtoneManager.TYPE_NOTIFICATION)
        runCatching {
            RingtoneManager.getRingtone(ctx, uri)?.apply {
                audioAttributes = AudioAttributes.Builder().setUsage(if (urgent) AudioAttributes.USAGE_ALARM else AudioAttributes.USAGE_NOTIFICATION_EVENT).build()
                play()
            }
        }
        vibrator(ctx)?.vibrate(VibrationEffect.createWaveform(longArrayOf(0, 300, 150, 300), -1))
    }

    private fun vibrator(ctx: Context) = ctx.getSystemService(VibratorManager::class.java)?.defaultVibrator
}
